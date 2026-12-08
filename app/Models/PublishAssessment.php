<?php

namespace App\Models;

use App\Models\Concerns\UsesPublicId;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PublishAssessment extends Model
{
    use HasFactory, UsesPublicId;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_CLOSED = 'closed';

    public const DISPLAY_ALL_QUESTIONS = 'all_questions';

    public const DISPLAY_ONE_QUESTION = 'one_question';

    protected $table = 'publish_assessment';

    protected $primaryKey = 'publish_assessment_id';

    protected $fillable = [
        'assessment_id',
        'class_details_id',
        'available_at',
        'due_at',
        'original_due_at',
        'reopened_at',
        'publish_status',
        'score_visibility',
        'answer_visibility',
        'prevent_copy_paste',
        'detect_tab_switch',
        'screenshot_protection',
        'attempt_limit',
        'shuffle_items',
        'shuffle_choices',
        'warning_limit',
        'display_mode',
        'question_time_limit_seconds',
    ];

    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'due_at' => 'datetime',
            'original_due_at' => 'datetime',
            'reopened_at' => 'datetime',
            'score_visibility' => 'boolean',
            'answer_visibility' => 'boolean',
            'prevent_copy_paste' => 'boolean',
            'detect_tab_switch' => 'boolean',
            'screenshot_protection' => 'boolean',
            'shuffle_items' => 'boolean',
            'shuffle_choices' => 'boolean',
            'question_time_limit_seconds' => 'integer',
        ];
    }

    /**
     * Moment the assessment stops accepting attempts. Due times are entered with
     * minute precision, so the whole due minute is still treated as open.
     */
    public function closesAt(): ?CarbonInterface
    {
        return $this->due_at?->copy()->endOfMinute();
    }

    public function isClosedAt(?CarbonInterface $moment = null): bool
    {
        $closesAt = $this->closesAt();

        return $closesAt !== null && $closesAt->lt($moment ?? now());
    }

    /**
     * Attempts that are already in progress stay submittable for a short grace
     * window after closing, so deadline auto-submits are not lost to latency.
     */
    public function acceptsInProgressSubmissionsAt(?CarbonInterface $moment = null): bool
    {
        $closesAt = $this->closesAt();

        if ($closesAt === null) {
            return true;
        }

        return $closesAt->copy()->addSeconds(self::submissionGraceSeconds())->gte($moment ?? now());
    }

    public static function submissionGraceSeconds(): int
    {
        return max((int) config('assessments.submission_grace_seconds', 30), 0);
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id', 'assessment_id');
    }

    public function classDetail(): BelongsTo
    {
        return $this->belongsTo(ClassDetail::class, 'class_details_id', 'class_details_id');
    }

    public function hasStudent(StudentProfile $studentProfile): bool
    {
        return $this->class && $this->class->hasStudent($studentProfile);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class, 'publish_assessment_id', 'publish_assessment_id');
    }

    public function report(): HasOne
    {
        return $this->hasOne(Report::class, 'publish_assessment_id', 'publish_assessment_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'publish_assessment_id', 'publish_assessment_id');
    }

    public function getPublishAssessmentIdAttribute(): ?int
    {
        $id = $this->attributes['publish_assessment_id'] ?? null;

        return $id === null ? null : (int) $id;
    }

    public function getClassIdAttribute(): ?int
    {
        return $this->classDetail?->class_id;
    }

    public function getClassAttribute(): ?AcademicClass
    {
        $classDetail = $this->relationLoaded('classDetail')
            ? $this->getRelation('classDetail')
            : $this->classDetail()->with('class')->first();

        return $classDetail?->class;
    }
}
