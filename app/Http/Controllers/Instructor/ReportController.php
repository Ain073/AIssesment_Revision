<?php

namespace App\Http\Controllers\Instructor;

use App\Models\Report;
use App\Services\AuditLogger;
use App\Services\ReportAiService;
use App\Services\ReportSheetWriter;
use App\Support\RecordSearch;
use App\Support\ReportPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends BaseController
{
    public function reports(Request $request): View
    {
        $user = $this->currentUser();
        $instructorProfile = $this->instructorProfile($user);
        $completedAssessments = $this->completedReportableAssessments($instructorProfile);
        $classes = $completedAssessments
            ->map(fn ($publishAssessment) => $publishAssessment->class)
            ->filter(fn ($class): bool => (bool) $class?->class_id)
            ->unique('class_id')
            ->sortBy(fn ($class): string => Str::lower(trim(($class->subject?->subject_code ?? '').' '.$class->displayName().' '.($class->school_year ?? ''))))
            ->values();
        $classId = $request->integer('class');
        $selectedClassId = $classes->contains('class_id', $classId) ? $classId : null;

        if ($selectedClassId) {
            $completedAssessments = $completedAssessments
                ->filter(fn ($publishAssessment): bool => (int) $publishAssessment->class?->class_id === $selectedClassId)
                ->values();
        }

        $completedAssessments = RecordSearch::filter($completedAssessments, RecordSearch::PUBLISHED_FIELDS);

        $formativeAssessments = $completedAssessments->where('assessment.report_category', Report::TYPE_FORMATIVE)->values();
        $summativeAssessments = $completedAssessments->where('assessment.report_category', Report::TYPE_SUMMATIVE)->values();

        return view('instructor.reports.index', $this->sharedData($user, 'reports') + [
            'instructorProfile' => $instructorProfile,
            'formativeAssessments' => $formativeAssessments,
            'summativeAssessments' => $summativeAssessments,
            'reportCategories' => $this->reportCategories(),
            'classes' => $classes,
            'selectedClassId' => $selectedClassId,
        ]);
    }

    public function prepareReports(Request $request): RedirectResponse
    {
        $user = $this->currentUser();
        $instructorProfile = $this->instructorProfile($user);

        abort_unless($instructorProfile, 403, 'Instructor profile is required before generating reports.');

        $validated = $request->validate([
            'report_type' => ['required', 'string', Rule::in(array_keys($this->reportCategories()))],
            'publish_assessment_keys' => ['required', 'array', 'min:1'],
            'publish_assessment_keys.*' => ['required', 'uuid'],
        ]);

        $publishAssessmentKeys = $this->selectedPublishAssessmentKeys($validated['publish_assessment_keys']);
        $ownedCompletedAssessments = $this->selectedReportAssessments(
            $instructorProfile,
            $publishAssessmentKeys,
            $validated['report_type'],
        );

        if ($ownedCompletedAssessments->count() !== $publishAssessmentKeys->count()) {
            throw ValidationException::withMessages([
                'publish_assessment_keys' => 'Select completed assessments under your account with the same report type.',
            ]);
        }

        DB::transaction(function () use ($ownedCompletedAssessments, $validated): void {
            foreach ($ownedCompletedAssessments as $publishAssessment) {
                Report::query()->firstOrCreate(
                    [
                        'publish_assessment_id' => $publishAssessment->publish_assessment_id,
                        'report_type' => $validated['report_type'],
                    ],
                    [
                        'report_status' => Report::STATUS_DRAFT,
                    ],
                );
            }
        });

        Log::info('Instructor prepared report drafts.', [
            'actor_id' => $user->id,
            'instructor_profile_id' => $instructorProfile->instructor_profile_id,
            'report_type' => $validated['report_type'],
            'publish_assessment_ids' => $ownedCompletedAssessments->pluck('publish_assessment_id')->all(),
        ]);

        $reportTypeLabel = $this->reportCategories()[$validated['report_type']] ?? ucfirst($validated['report_type']);
        $assessmentTitles = $ownedCompletedAssessments->map(fn ($p) => $p->assessment?->title)->filter()->unique()->join(', ');
        $titleSnippet = $assessmentTitles ? ' for assessment/s: '.Str::limit($assessmentTitles, 80) : '';

        AuditLogger::log(
            'CREATE',
            'Reports',
            "Prepared {$reportTypeLabel} report draft{$titleSnippet}",
            $ownedCompletedAssessments->first()
        );

        return redirect()
            ->route('instructor.reports.build', [
                'type' => $validated['report_type'],
                'publish_assessment_keys' => $publishAssessmentKeys->all(),
            ])
            ->with('status', 'Report is ready for review.');
    }

    public function showReportSheet(Request $request): View
    {
        $user = $this->currentUser();
        $instructorProfile = $this->instructorProfile($user);

        abort_unless($instructorProfile, 403, 'Instructor profile is required before viewing reports.');

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys($this->reportCategories()))],
            'publish_assessment_keys' => ['required', 'array', 'min:1'],
            'publish_assessment_keys.*' => ['required', 'uuid'],
        ]);

        $publishAssessmentKeys = $this->selectedPublishAssessmentKeys($validated['publish_assessment_keys']);
        $publishAssessments = $this->selectedReportAssessments(
            $instructorProfile,
            $publishAssessmentKeys,
            $validated['type'],
        );

        if ($publishAssessments->count() !== $publishAssessmentKeys->count()) {
            throw ValidationException::withMessages([
                'publish_assessment_keys' => 'Select completed assessments under your account with the same report type.',
            ]);
        }

        $rows = $this->reportSheetRows($publishAssessments, $validated['type']);

        $isFinalized = $rows->isNotEmpty() && $rows->every(function ($row): bool {
            return ($row['report']?->report_status ?? null) === Report::STATUS_FINALIZED;
        });

        return view('instructor.reports.sheet', $this->sharedData($user, 'reports') + [
            'reportType' => $validated['type'],
            'reportTypeLabel' => $this->reportCategories()[$validated['type']],
            'publishAssessmentKeys' => $publishAssessmentKeys,
            'rows' => $rows,
            'reportMeta' => $this->reportSheetMeta($publishAssessments, $rows),
            'isFinalized' => $isFinalized,
        ]);
    }

    public function showPdf(Request $request): Response
    {
        $view = $this->showReportSheet($request);
        $paper = $request->query('paper');

        return ReportPdf::stream($view->getData(), is_string($paper) ? $paper : 'long');
    }

    public function autosaveReportSheet(Request $request): JsonResponse
    {
        return $this->saveReportSheet($request, true);
    }

    public function saveReportSheet(Request $request, bool $autosave = false): RedirectResponse|JsonResponse
    {
        $user = $this->currentUser();
        $instructorProfile = $this->instructorProfile($user);

        abort_unless($instructorProfile, 403, 'Instructor profile is required before saving reports.');

        $columnKeys = array_keys(config('reports.columns'));
        $rules = [
            'report_type' => ['required', 'string', Rule::in(array_keys($this->reportCategories()))],
            'save_action' => [$autosave ? 'nullable' : 'required', 'string', Rule::in(['draft', 'finalized'])],
            'paper_size' => ['nullable', 'string', Rule::in(['a4', 'short', 'long'])],
            'course_code_title' => ['nullable', 'string', 'max:65535'],
            'campus' => ['sometimes', 'required', 'string', 'max:120'],
            'document_code' => ['sometimes', 'nullable', 'string', 'max:80'],
            'document_revision' => ['sometimes', 'nullable', 'string', 'max:40'],
            'document_date' => ['sometimes', 'nullable', 'string', 'max:40'],
            'column_headers' => ['sometimes', 'array:'.implode(',', $columnKeys), 'size:'.count($columnKeys)],
            'publish_assessment_keys' => ['required', 'array', 'min:1'],
            'publish_assessment_keys.*' => ['required', 'uuid'],
            'reports' => ['required', 'array'],
            'reports.*' => ['required', 'array'],
            'revisions' => ['required', 'array'],
            'revisions.*' => ['required', 'integer', 'min:0'],
            'reports.*.concept_most_learned_skills' => ['nullable', 'string'],
            'reports.*.concept_least_learned_skills' => ['nullable', 'string'],
            'reports.*.issues_concern' => ['nullable', 'string'],
            'reports.*.interventions_done' => ['nullable', 'string'],
            'reports.*.future_plans_curriculum' => ['nullable', 'string'],
        ];
        foreach ($columnKeys as $key) {
            $rules['column_headers.'.$key] = ['required_with:column_headers', 'string', 'max:120'];
        }
        $validated = $request->validate($rules);

        $publishAssessmentKeys = $this->selectedPublishAssessmentKeys($validated['publish_assessment_keys']);
        $ownedCompletedAssessments = $this->selectedReportAssessments(
            $instructorProfile,
            $publishAssessmentKeys,
            $validated['report_type'],
        );

        if ($ownedCompletedAssessments->count() !== $publishAssessmentKeys->count()) {
            throw ValidationException::withMessages([
                'publish_assessment_keys' => 'Select completed assessments under your account with the same report type.',
            ]);
        }

        $courseCodeTitle = $this->defaultCourseCodeTitle($ownedCompletedAssessments);

        try {
            $revisions = app(ReportSheetWriter::class)->save($ownedCompletedAssessments, $validated, $autosave);
        } catch (ValidationException $exception) {
            if ($autosave && isset($exception->errors()['report_conflict'])) {
                return response()->json([
                    'message' => $exception->errors()['report_conflict'][0],
                    'code' => 'report_conflict',
                ], 409)->header('Cache-Control', 'no-store');
            }
            throw $exception;
        }

        if ($autosave) {
            return response()->json([
                'message' => 'Draft saved.',
                'revisions' => $revisions,
                'saved_at' => now()->toIso8601String(),
            ])->header('Cache-Control', 'no-store');
        }

        Log::info('Instructor saved report details.', [
            'actor_id' => $user->id,
            'instructor_profile_id' => $instructorProfile->instructor_profile_id,
            'report_type' => $validated['report_type'],
            'publish_assessment_ids' => $ownedCompletedAssessments->pluck('publish_assessment_id')->all(),
        ]);

        $reportTypeLabel = $this->reportCategories()[$validated['report_type']] ?? ucfirst($validated['report_type']);
        $assessmentCount = $ownedCompletedAssessments->count();

        if ($validated['save_action'] === 'finalized') {
            AuditLogger::log(
                'FINALIZE',
                'Reports',
                "Finalized {$reportTypeLabel} report for '{$courseCodeTitle}' ({$assessmentCount} assessment/s)",
                $ownedCompletedAssessments->first()
            );
        } else {
            AuditLogger::log(
                'UPDATE',
                'Reports',
                "Saved draft of {$reportTypeLabel} report for '{$courseCodeTitle}' ({$assessmentCount} assessment/s)",
                $ownedCompletedAssessments->first()
            );
        }

        return redirect()
            ->route('instructor.reports.build', [
                'type' => $validated['report_type'],
                'paper' => $validated['paper_size'] ?? 'long',
                'publish_assessment_keys' => $publishAssessmentKeys->all(),
            ])
            ->with('status', $validated['save_action'] === 'finalized'
                ? 'Report finalized successfully.'
                : 'Report draft saved.');
    }

    public function updateReportLogo(Request $request): RedirectResponse
    {
        $instructorProfile = $this->instructorProfile($this->currentUser());
        abort_unless($instructorProfile, 403, 'Instructor profile is required before changing the report logo.');

        $validated = $request->validate([
            'report_type' => ['required', 'string', Rule::in(array_keys($this->reportCategories()))],
            'publish_assessment_keys' => ['required', 'array', 'min:1'],
            'publish_assessment_keys.*' => ['required', 'uuid'],
            'paper_size' => ['nullable', 'string', Rule::in(['a4', 'short', 'long'])],
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $keys = $this->selectedPublishAssessmentKeys($validated['publish_assessment_keys']);
        $assessments = $this->selectedReportAssessments($instructorProfile, $keys, $validated['report_type']);
        if ($assessments->count() !== $keys->count()) {
            throw ValidationException::withMessages([
                'publish_assessment_keys' => 'Select completed assessments under your account with the same report type.',
            ]);
        }

        $disk = config('reports.logo_disk');
        if (! in_array($disk, ['public', 's3'], true)) {
            throw ValidationException::withMessages(['logo' => 'Report logo storage is not configured.']);
        }
        $path = $validated['logo']->store('report-logos', $disk);
        if ($path === false) {
            throw ValidationException::withMessages(['logo' => 'Logo could not be uploaded. Please try again.']);
        }
        $storedPath = $disk === 's3' ? 's3:'.$path : $path;

        try {
            DB::transaction(function () use ($assessments, $validated, $storedPath): void {
                $reports = Report::query()
                    ->whereIn('publish_assessment_id', $assessments->pluck('publish_assessment_id'))
                    ->where('report_type', $validated['report_type'])
                    ->orderBy('report_id')
                    ->lockForUpdate()
                    ->get();
                if ($reports->count() !== $assessments->count()) {
                    throw ValidationException::withMessages(['logo' => 'Reload the report sheet before uploading a logo.']);
                }

                $oldPaths = $reports->pluck('logo_path')->filter()->unique();
                foreach ($reports as $report) {
                    $report->logo_path = $storedPath;
                    $report->revision = (int) $report->revision + 1;
                    $report->save();
                }

                DB::afterCommit(function () use ($oldPaths): void {
                    foreach ($oldPaths as $oldPath) {
                        try {
                            if (Report::query()->where('logo_path', $oldPath)->exists()) {
                                continue;
                            }
                            $isCloud = Str::startsWith($oldPath, 's3:');
                            Storage::disk($isCloud ? 's3' : 'public')->delete($isCloud ? Str::after($oldPath, 's3:') : $oldPath);
                        } catch (\Throwable) {
                            Log::warning('Previous report logo could not be cleaned up.');
                        }
                    }
                });
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }

        AuditLogger::log('UPDATE', 'Reports', 'Updated report logo', $assessments->first());

        return redirect()->route('instructor.reports.build', [
            'type' => $validated['report_type'],
            'paper' => $validated['paper_size'] ?? 'long',
            'publish_assessment_keys' => $keys->all(),
        ])->with('status', 'Report logo updated.');
    }

    public function generateAiDrafts(Request $request, ReportAiService $aiService): JsonResponse
    {
        $user = $this->currentUser();
        $instructorProfile = $this->instructorProfile($user);

        abort_unless($instructorProfile, 403, 'Instructor profile is required before generating AI drafts.');

        $validated = $request->validate([
            'report_type' => ['required', 'string', Rule::in(array_keys($this->reportCategories()))],
            'publish_assessment_keys' => ['required', 'array', 'min:1'],
            'publish_assessment_keys.*' => ['required', 'uuid'],
            'ai_provider' => ['sometimes', 'string', Rule::in(['openai'])],
        ]);
        $provider = 'openai';

        $publishAssessmentKeys = $this->selectedPublishAssessmentKeys($validated['publish_assessment_keys']);
        $ownedCompletedAssessments = $this->selectedReportAssessments(
            $instructorProfile,
            $publishAssessmentKeys,
            $validated['report_type'],
        );

        if ($ownedCompletedAssessments->count() !== $publishAssessmentKeys->count()) {
            throw ValidationException::withMessages([
                'publish_assessment_keys' => 'Select completed assessments under your account with the same report type.',
            ]);
        }

        try {
            $drafts = $ownedCompletedAssessments
                ->mapWithKeys(function ($publishAssessment) use ($aiService, $provider): array {
                    return [
                        $publishAssessment->public_id => $aiService->generate($publishAssessment, $provider),
                    ];
                });
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        Log::info('Instructor generated AI report drafts.', [
            'actor_id' => $user->id,
            'instructor_profile_id' => $instructorProfile->instructor_profile_id,
            'report_type' => $validated['report_type'],
            'publish_assessment_ids' => $ownedCompletedAssessments->pluck('publish_assessment_id')->all(),
            'ai_provider' => $provider,
            'source' => $drafts->pluck('source')->unique()->values()->all(),
        ]);

        $providerName = strtoupper($provider);
        $reportTypeLabel = $this->reportCategories()[$validated['report_type']] ?? ucfirst($validated['report_type']);

        AuditLogger::log(
            'GENERATE',
            'Reports',
            "Generated AI report suggestions using {$providerName} for {$ownedCompletedAssessments->count()} assessment/s ({$reportTypeLabel})",
            $ownedCompletedAssessments->first()
        );

        return response()->json([
            'drafts' => $drafts,
        ]);
    }

    private function selectedPublishAssessmentKeys(array $keys)
    {
        return collect($keys)
            ->map(fn ($key) => trim((string) $key))
            ->filter()
            ->unique()
            ->values();
    }

    private function selectedReportAssessments($instructorProfile, $publishAssessmentKeys, string $reportType)
    {
        return $this->completedReportableAssessments($instructorProfile)
            ->whereIn('public_id', $publishAssessmentKeys)
            ->where('assessment.report_category', $reportType)
            ->values();
    }
}
