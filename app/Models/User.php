<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\UsesPublicId;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, UsesPublicId;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'password',
        'must_change_password',
        'status',
        'profile_photo_path',
        'profile_photo_mime',
        'profile_photo_data',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'session_version',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'session_version' => 'integer',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')
            ->withTimestamps();
    }

    public function instructorProfile(): HasOne
    {
        return $this->hasOne(InstructorProfile::class);
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id');
    }

    public function gradedAnswers(): HasMany
    {
        return $this->hasMany(SubmissionAnswer::class, 'checked_by');
    }

    public function madeDesignations(): HasMany
    {
        return $this->hasMany(DesignationDetail::class, 'designated_by');
    }

    public function scopeWithDeletionChecks(Builder $query): void
    {
        $query->withExists(['auditLogs', 'gradedAnswers', 'madeDesignations'])
            ->with([
                'instructorProfile' => fn ($profile) => $profile->withExists(['classDetails', 'assessments', 'designationDetails']),
                'studentProfile' => fn ($profile) => $profile->withExists(['classDetails', 'submissions']),
            ]);
    }

    public function deletionBlockReason(?int $actorId = null): ?string
    {
        if ($this->getKey() === $actorId) {
            return 'You cannot delete your own account.';
        }

        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->lockForUpdate()->get();
        if ($roles->contains('role_name', 'super_admin')) {
            return 'Admin accounts cannot be deleted here.';
        }
        if ($roles->pluck('role_name')->intersect(['admin_dean', 'department_chair'])->isNotEmpty()) {
            return 'This account has an active designation. To deactivate it, open Edit and set Status to Inactive.';
        }

        $instructor = $this->relationLoaded('instructorProfile') ? $this->instructorProfile : $this->instructorProfile()->lockForUpdate()->first();
        $student = $this->relationLoaded('studentProfile') ? $this->studentProfile : $this->studentProfile()->lockForUpdate()->first();
        $links = [];
        foreach ([
            [$instructor, 'classDetails', 'class records'],
            [$instructor, 'assessments', 'assessments'],
            [$instructor, 'designationDetails', 'designation history'],
            [$student, 'classDetails', 'class records'],
            [$student, 'submissions', 'submissions'],
            [$this, 'gradedAnswers', 'grading history'],
            [$this, 'madeDesignations', 'designation history'],
            [$this, 'auditLogs', 'activity history'],
        ] as [$record, $relation, $label]) {
            if (! $record) {
                continue;
            }
            $exists = $record->getAttribute(Str::snake($relation).'_exists');
            if ($exists ?? $record->{$relation}()->lockForUpdate()->exists()) {
                $links[] = $label;
            }
        }

        return $links
            ? 'This account has linked '.implode(', ', array_unique($links)).'. To deactivate it, open Edit and set Status to Inactive.'
            : null;
    }

    public function hasRole(string $roleName): bool
    {
        return $this->roles->contains('role_name', $roleName);
    }

    public function displayName(): string
    {
        $fullName = collect([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ])->filter()->implode(' ');

        return $fullName !== '' ? $fullName : $this->name;
    }

    public function familyNameFirst(): string
    {
        $lastName = trim((string) $this->last_name);
        $givenNames = collect([
            $this->first_name,
            $this->middle_name,
        ])->filter()->implode(' ');

        if ($lastName !== '' && $givenNames !== '') {
            return "{$lastName}, {$givenNames}";
        }

        if ($lastName !== '') {
            return $lastName;
        }

        return $this->displayName();
    }

    public function portalRoleLabel(): string
    {
        if ($this->hasRole('super_admin')) {
            return 'Admin';
        }

        if ($this->hasRole('admin_dean')) {
            return 'Dean';
        }

        if ($this->hasRole('department_chair')) {
            return 'Department Chair';
        }

        if ($this->hasRole('instructor')) {
            return 'Instructor';
        }

        return 'Student';
    }

    public function portalSubtitle(): string
    {
        return $this->hasRole('super_admin') ? 'Admin Portal' : $this->portalRoleLabel();
    }

    public function portalProfileMeta(): string
    {
        return $this->portalRoleLabel().' Account';
    }

    public function profilePhotoUrl(): ?string
    {
        if (! $this->profile_photo_path) {
            return null;
        }

        if (Str::startsWith($this->profile_photo_path, ['http://', 'https://'])) {
            return $this->profile_photo_path;
        }

        if ($this->profile_photo_path === 'database') {
            // Distinct uploads within the same second must not reuse a cached image.
            $version = substr(hash('sha256', (string) $this->profile_photo_data), 0, 16);

            return route('profile.photo.show', ['v' => $version]);
        }

        if (Str::startsWith($this->profile_photo_path, 's3:')) {
            return Storage::disk('s3')->url(Str::after($this->profile_photo_path, 's3:'));
        }

        return asset('storage/'.$this->profile_photo_path);
    }

    public function portalRouteName(): ?string
    {
        $roles = $this->relationLoaded('roles')
            ? $this->roles
            : $this->roles()->get();

        if ($roles->contains('role_name', 'super_admin')) {
            return 'super-admin.dashboard';
        }

        if ($roles->contains('role_name', 'admin_dean')) {
            return 'admin-dean.dashboard';
        }

        if ($roles->pluck('role_name')->intersect(['instructor', 'department_chair'])->isNotEmpty()) {
            return 'instructor.dashboard';
        }

        if ($roles->contains('role_name', 'student')) {
            return 'student.dashboard';
        }

        return null;
    }
}
