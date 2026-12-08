<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Models\PublishAssessment;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AccountFeatureTestCase;

class AssessmentSubmissionDeadlineTest extends AccountFeatureTestCase
{
    private const DUE_AT = '2026-11-23 10:00:00';

    private User $student;

    private PublishAssessment $published;

    private AssessmentItem $item;

    private Submission $attempt;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = [
            'assessments' => 'assessment_id INTEGER PRIMARY KEY, public_id TEXT UNIQUE, instructor_id INTEGER, subject_id INTEGER, title TEXT, status TEXT, created_at DATETIME, updated_at DATETIME',
            'assessment_items' => 'assessment_item_id INTEGER PRIMARY KEY, public_id TEXT UNIQUE, assessment_id INTEGER, question_text TEXT, item_type TEXT, points DECIMAL, sort_order INTEGER, created_at DATETIME, updated_at DATETIME',
            'assessment_item_choices' => 'assessment_item_choice_id INTEGER PRIMARY KEY, assessment_item_id INTEGER, choice_text TEXT, is_correct INTEGER, sort_order INTEGER, created_at DATETIME, updated_at DATETIME',
            'publish_assessment' => 'publish_assessment_id INTEGER PRIMARY KEY, public_id TEXT UNIQUE, assessment_id INTEGER, class_details_id INTEGER, available_at DATETIME, due_at DATETIME, original_due_at DATETIME, reopened_at DATETIME, publish_status TEXT, attempt_limit INTEGER DEFAULT 1, warning_limit INTEGER, created_at DATETIME, updated_at DATETIME',
            'submissions' => 'submission_id INTEGER PRIMARY KEY, public_id TEXT UNIQUE, publish_assessment_id INTEGER, student_profile_id INTEGER, attempt_number INTEGER, status TEXT, completion_reason TEXT, warning_count INTEGER DEFAULT 0, started_at DATETIME, last_activity_at DATETIME, submitted_at DATETIME, created_at DATETIME, updated_at DATETIME',
            'submission_answers' => 'submission_answer_id INTEGER PRIMARY KEY, submission_id INTEGER, assessment_item_id INTEGER, assessment_item_choice_id INTEGER, answer_text TEXT, earned_points DECIMAL, created_at DATETIME, updated_at DATETIME',
        ];
        foreach ($tables as $name => $columns) {
            DB::statement("CREATE TABLE {$name} ({$columns})");
        }

        $teacher = $this->account(['instructor']);
        $subjectId = DB::table('subjects')->insertGetId([
            'department_id' => 1, 'subject_code' => 'IC1', 'subject_name' => 'Sample course', 'is_active' => true,
        ]);
        $class = AcademicClass::findOrFail(DB::table('classes')->insertGetId(['program_id' => 1, 'year_level' => 2, 'section_name' => 'A']));
        $context = $class->syncContext($teacher->instructorProfile, $subjectId);

        $assessment = Assessment::create([
            'instructor_id' => $teacher->instructorProfile->getKey(), 'subject_id' => $subjectId,
            'title' => 'Quiz 1', 'status' => Assessment::STATUS_ARCHIVED,
        ]);
        $this->item = $assessment->items()->create([
            'question_text' => 'Identify the answer.', 'item_type' => 'identification', 'points' => 1, 'sort_order' => 1,
        ]);
        $this->item->choices()->create(['choice_text' => 'Correct answer', 'is_correct' => true, 'sort_order' => 1]);

        $this->published = PublishAssessment::create([
            'assessment_id' => $assessment->getKey(), 'class_details_id' => $context->getKey(),
            'available_at' => '2026-11-23 09:00:00', 'due_at' => self::DUE_AT,
            'publish_status' => PublishAssessment::STATUS_PUBLISHED, 'attempt_limit' => 1, 'warning_limit' => 3,
        ]);

        $this->student = $this->account(['student']);
        $class->enrollStudent($this->student->studentProfile);
        $this->attempt = Submission::create([
            'publish_assessment_id' => $this->published->getKey(),
            'student_profile_id' => $this->student->studentProfile->getKey(),
            'attempt_number' => 1, 'status' => Submission::STATUS_IN_PROGRESS, 'warning_count' => 0,
            'started_at' => '2026-11-23 09:30:00', 'last_activity_at' => '2026-11-23 09:30:00',
        ]);

        $this->signInAccount($this->student);
    }

    public function test_submitting_before_the_deadline_is_recorded_as_manual(): void
    {
        $this->submitAt('2026-11-23 09:59:00')
            ->assertRedirect(route('student.assessments.submitted', $this->published));

        $this->assertSubmittedWith(Submission::COMPLETION_MANUAL);
    }

    public function test_auto_submit_arriving_within_the_grace_window_is_accepted_as_time_expired(): void
    {
        $this->submitAt('2026-11-23 10:01:20')
            ->assertRedirect(route('student.assessments.submitted', $this->published));

        $this->assertSubmittedWith(Submission::COMPLETION_TIME_EXPIRED);
        $this->assertSame('Correct answer', $this->attempt->answers()->value('answer_text'));
    }

    public function test_submission_after_the_grace_window_is_rejected_and_attempt_stays_open(): void
    {
        $this->submitAt('2026-11-23 10:01:31')
            ->assertRedirect(route('student.assessments'))
            ->assertSessionHasErrors('assessment');

        $this->assertSame(Submission::STATUS_IN_PROGRESS, $this->attempt->fresh()->status);
        $this->assertSame(0, $this->attempt->answers()->count());
    }

    public function test_grace_window_is_configurable(): void
    {
        config(['assessments.submission_grace_seconds' => 0]);

        $this->submitAt('2026-11-23 10:01:01')
            ->assertRedirect(route('student.assessments'))
            ->assertSessionHasErrors('assessment');

        $this->assertSame(Submission::STATUS_IN_PROGRESS, $this->attempt->fresh()->status);
    }

    public function test_warning_limit_takes_precedence_over_time_expiry(): void
    {
        $this->attempt->update(['warning_count' => 3]);

        $this->submitAt('2026-11-23 10:01:10');

        $this->assertSubmittedWith(Submission::COMPLETION_WARNING_LIMIT);
    }

    public function test_a_new_attempt_cannot_be_started_during_the_grace_window(): void
    {
        $this->attempt->delete();
        $this->travelTo(Carbon::parse('2026-11-23 10:01:10'));

        $this->get(route('student.assessments.start', $this->published))
            ->assertRedirect(route('student.assessments'))
            ->assertSessionHasErrors('assessment');

        $this->assertSame(0, Submission::count());
    }

    private function submitAt(string $moment)
    {
        $this->travelTo(Carbon::parse($moment));

        return $this->post(route('student.assessments.submit', $this->published), [
            'answers' => [$this->item->getKey() => 'Correct answer'],
        ]);
    }

    private function assertSubmittedWith(string $reason): void
    {
        $submission = $this->attempt->fresh();

        $this->assertSame(Submission::STATUS_SUBMITTED, $submission->status);
        $this->assertSame($reason, $submission->completion_reason);
    }
}
