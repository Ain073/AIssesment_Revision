<?php

namespace App\Models;

use App\Models\Concerns\UsesPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Department extends Model
{
    use HasFactory, UsesPublicId;

    protected $primaryKey = 'department_id';

    protected $fillable = [
        'college_id',
        'dept_name',
    ];

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class, 'college_id', 'college_id');
    }

    public function instructorProfiles(): HasMany
    {
        return $this->hasMany(InstructorProfile::class, 'department_id', 'department_id');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class, 'department_id', 'department_id');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'department_id', 'department_id');
    }

    public function designationDetails(): HasMany
    {
        return $this->hasMany(DesignationDetail::class, 'department_id', 'department_id');
    }

    public function deletionBlockReason(): ?string
    {
        $links = [];
        foreach ([
            'instructorProfiles' => 'instructors',
            'programs' => 'programs',
            'subjects' => 'subjects',
            'designationDetails' => 'designation history',
        ] as $relation => $label) {
            // Lists preload counts; delete handlers use a fresh model in a transaction.
            $count = $this->getAttribute(Str::snake($relation).'_count');
            if ($count !== null ? $count > 0 : $this->{$relation}()->lockForUpdate()->exists()) {
                $links[] = $label;
            }
        }

        return $links ? 'This department has linked '.implode(', ', $links).' and cannot be deleted.' : null;
    }
}
