@extends('layouts.portal')

@section('title', 'Assessment Submitted | AIssessment Student')
@section('header', 'Assessment Submitted')

@push('styles')
    <x-page-style path="css/pages/student/assessments/submitted.css" />
@endpush

@section('content')
    @php
        $canViewResult = $showScore || $showAnswers;
        $resultBadge = $passed ? 'text-bg-success' : 'text-bg-danger';
    @endphp

    <section class="submitted-panel p-4 p-lg-5 text-center mb-4">
        <div class="submitted-check mb-4">
            <span class="material-symbols-outlined" style="font-size: 3rem;">check</span>
        </div>

        <p class="small fw-bold text-uppercase mb-2" style="color: var(--psu-navy-2);">Submission Complete</p>
        <h1 class="brand-text mb-2" style="color: var(--psu-navy);">Your Assessment is Submitted!</h1>
        <p class="text-secondary mb-1">{{ $assessment?->title ?? 'Assessment' }}</p>
        <p class="small text-secondary mb-4">
            Submitted {{ $submission->submitted_at?->format('M d, Y h:i A') ?? 'recently' }}
            | Attempt {{ $submission->attempt_number }}
        </p>

        @if ($submission->completion_reason === \App\Models\Submission::COMPLETION_WARNING_LIMIT)
            <div class="alert alert-warning text-start mx-auto mb-4" style="max-width: 720px;">
                This assessment was submitted automatically after reaching the warning limit.
            </div>
        @elseif ($submission->completion_reason === \App\Models\Submission::COMPLETION_TIME_EXPIRED)
            <div class="alert alert-info text-start mx-auto mb-4" style="max-width: 720px;">
                This assessment was submitted automatically because the time limit ended.
            </div>
        @endif

        <div class="d-flex flex-wrap justify-content-center gap-2">
            <a class="btn btn-outline-secondary portal-ajax-link px-4" href="{{ route('student.assessments') }}">
                Back to Assessments
            </a>

            @if ($canViewResult)
                <button class="btn btn-psu px-4 d-inline-flex align-items-center gap-2" data-bs-target="#submissionResultModal" data-bs-toggle="modal" type="button">
                    <span class="material-symbols-outlined fs-5">visibility</span>
                    View Results
                </button>
            @else
                <a class="btn btn-outline-primary portal-ajax-link px-4" href="{{ route('student.results') }}">
                    My Results
                </a>
            @endif
        </div>
    </section>

    @if ($canViewResult)
        <div class="modal fade submitted-results-modal" id="submissionResultModal" tabindex="-1" aria-labelledby="submissionResultTitle" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content overflow-hidden">
                    <div class="submitted-results-header">
                        <div class="submitted-results-title">
                            <h2 class="h3 brand-text mb-1" id="submissionResultTitle">Submission Results</h2>
                            <p class="submitted-results-meta text-white-50 mb-0">{{ $class?->class_name ?? 'Class' }} - {{ $assessment?->subject?->subject_code ?? 'No subject' }}</p>
                        </div>
                        <div class="submitted-results-actions d-flex align-items-center gap-2">
                            @if ($showScore)
                                <span class="badge {{ $resultBadge }} rounded-1 px-3 py-2">{{ $passed ? 'Passed' : 'Failed' }}</span>
                            @endif
                            <button class="btn btn-sm btn-light border d-inline-flex align-items-center justify-content-center" data-bs-dismiss="modal" type="button" aria-label="Close results">
                                <span class="material-symbols-outlined fs-6">close</span>
                            </button>
                        </div>
                    </div>

                    <div class="modal-body p-4">
                        @if ($showScore)
                            <div class="submitted-score p-4 mb-4">
                                <div class="row g-3 align-items-center">
                                    <div class="col-md-4">
                                        <p class="small fw-bold text-secondary text-uppercase mb-1">Score</p>
                                        <p class="h2 fw-bold mb-0" style="color: var(--psu-navy);">{{ $scoreText }} / {{ $maxScoreText }}</p>
                                    </div>
                                    <div class="col-md-4">
                                        <p class="small fw-bold text-secondary text-uppercase mb-1">Percentage</p>
                                        <p class="h2 fw-bold mb-0 {{ $passed ? 'text-success' : 'text-danger' }}">{{ $percentage }}%</p>
                                    </div>
                                    <div class="col-md-4">
                                        <p class="small fw-bold text-secondary text-uppercase mb-1">Warnings</p>
                                        <p class="h2 fw-bold mb-0" style="color: var(--psu-navy);">{{ $submission->warning_count }}</p>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if ($showAnswers)
                            <div class="d-grid gap-3">
                                @foreach ($answerRows as $row)
                                    @php
                                        $item = $row['item'];
                                        $answer = $row['answer'];
                                        $isEssay = $item->item_type === 'essay';
                                    @endphp

                                    <article class="answer-review-card p-4">
                                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                                            <div class="d-flex flex-wrap gap-2">
                                                <span class="badge rounded-pill px-3 py-2" style="background: var(--psu-navy);">Question {{ $loop->iteration }}</span>
                                                <span class="badge text-bg-light border rounded-pill px-3 py-2">{{ ucfirst(str_replace('_', ' ', $item->item_type)) }}</span>
                                                @if ($showScore)
                                                    <span class="badge text-bg-light border rounded-pill px-3 py-2">
                                                        {{ number_format((float) $row['earned_points'], 2) }} / {{ number_format((float) $item->points, 2) }} pts
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($isEssay && $answer?->earned_points === null)
                                                <span class="badge text-bg-warning rounded-1 px-3 py-2">Pending check</span>
                                            @elseif ($isEssay)
                                                <span class="badge text-bg-success rounded-1 px-3 py-2">Checked</span>
                                            @elseif ($item->item_type === 'enumeration')
                                                @if ((float) $row['earned_points'] >= (float) $item->points && (float) $item->points > 0)
                                                    <span class="badge text-bg-success rounded-1 px-3 py-2">Correct</span>
                                                @elseif ((float) $row['earned_points'] > 0)
                                                    <span class="badge text-bg-warning rounded-1 px-3 py-2">Partial</span>
                                                @else
                                                    <span class="badge text-bg-danger rounded-1 px-3 py-2">Incorrect</span>
                                                @endif
                                            @else
                                                <span class="badge {{ $row['is_correct'] ? 'text-bg-success' : 'text-bg-danger' }} rounded-1 px-3 py-2">
                                                    {{ $row['is_correct'] ? 'Correct' : 'Incorrect' }}
                                                </span>
                                            @endif
                                        </div>

                                        <h3 class="h5 fw-bold mb-3" style="color: var(--psu-navy);">{{ $item->question_text }}</h3>

                                        @if ($item->item_type === 'enumeration')
                                            @php
                                                $enumCorrectAnswers = $item->choices->where('is_correct', true)->sortBy('sort_order')->values();
                                                $rawStudentAnswers = is_array(json_decode((string) ($answer?->answer_text ?? ''), true))
                                                    ? collect(json_decode($answer->answer_text, true))->map(fn ($s) => trim((string) $s))
                                                    : collect([trim((string) ($answer?->answer_text ?? ''))]);
                                                $remainingPool = $item->order_sensitive
                                                    ? null
                                                    : $enumCorrectAnswers->pluck('choice_text')->map(fn ($c) => trim((string) $c))->values()->toArray();
                                            @endphp

                                            <div class="mb-2">
                                                <p class="small fw-bold text-secondary text-uppercase mb-2">Answer Breakdown (Per Box)</p>
                                                <div class="choice-review-list">
                                                    @foreach ($enumCorrectAnswers as $slot => $correctSlot)
                                                        @php
                                                            $studentSlot = $rawStudentAnswers->get($slot, '');
                                                            if ($item->order_sensitive) {
                                                                $slotCorrect = $studentSlot !== '' && strcasecmp(trim($studentSlot), trim((string) $correctSlot->choice_text)) === 0;
                                                            } else {
                                                                $matchIdx = false;
                                                                if ($studentSlot !== '' && $remainingPool !== null) {
                                                                    foreach ($remainingPool as $rIdx => $rVal) {
                                                                        if (strcasecmp(trim($studentSlot), $rVal) === 0) {
                                                                            $matchIdx = $rIdx;
                                                                            break;
                                                                        }
                                                                    }
                                                                }
                                                                $slotCorrect = $studentSlot !== '' && $matchIdx !== false;
                                                                if ($slotCorrect && $remainingPool !== null) {
                                                                    array_splice($remainingPool, $matchIdx, 1);
                                                                }
                                                            }
                                                            $slotClass = $studentSlot === ''
                                                                ? ''
                                                                : ($slotCorrect ? 'choice-review-correct' : 'choice-review-wrong');
                                                        @endphp
                                                        <div class="choice-review-option {{ $slotClass }}">
                                                            <div class="choice-review-text">
                                                                <span class="text-secondary fw-semibold me-2">Box {{ $slot + 1 }}:</span>
                                                                <span class="{{ $studentSlot !== '' ? 'fw-bold' : 'text-muted fst-italic' }}">
                                                                    {{ $studentSlot !== '' ? $studentSlot : 'No answer' }}
                                                                </span>
                                                            </div>
                                                            <div class="choice-review-badges">
                                                                @if ($slotCorrect)
                                                                    <span class="badge text-bg-success rounded-1">+1.00 pt (Correct)</span>
                                                                @elseif ($studentSlot !== '')
                                                                    <span class="badge text-bg-danger rounded-1">0.00 pt (Wrong)</span>
                                                                @else
                                                                    <span class="badge text-bg-secondary rounded-1">0.00 pt (No answer)</span>
                                                                @endif
                                                                <span class="badge text-bg-light border rounded-1">Expected: {{ $correctSlot->choice_text }}</span>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @else
                                            <div class="row g-3">
                                                <div class="col-lg-6">
                                                    <p class="small fw-bold text-secondary text-uppercase mb-2">Your Answer</p>
                                                    <div class="answer-text-box">{{ $row['student_answer'] }}</div>
                                                </div>
                                                <div class="col-lg-6">
                                                    <p class="small fw-bold text-secondary text-uppercase mb-2">Correct Answer</p>
                                                    <div class="answer-text-box">{{ $row['correct_answer'] }}</div>
                                                </div>
                                            </div>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <p class="text-secondary mb-0">Your teacher allowed score viewing, but correct answers are hidden for this assessment.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @else
        <section class="submitted-panel p-4 text-center">
            <h2 class="h4 brand-text mb-2" style="color: var(--psu-navy);">Results are not available yet</h2>
            <p class="text-secondary mb-0">Your teacher has not allowed immediate score or answer viewing for this assessment.</p>
        </section>
    @endif
@endsection

@if (($showScore || $showAnswers) && request()->boolean('show_results'))
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const modalElement = document.getElementById('submissionResultModal');

                if (! modalElement || ! window.bootstrap?.Modal) {
                    return;
                }

                window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
            });
        </script>
    @endpush
@endif
