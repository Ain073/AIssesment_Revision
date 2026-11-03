<?php

namespace App\Models;

use App\Models\Concerns\UsesPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class College extends Model
{
    use HasFactory, UsesPublicId;

    protected $primaryKey = 'college_id';

    protected $fillable = [
        'college_name',
        'college_acronym',
    ];

    public function shortName(): string
    {
        return filled($this->college_acronym) ? $this->college_acronym : $this->college_name;
    }

    public function displayName(): string
    {
        return filled($this->college_acronym) && $this->college_acronym !== $this->college_name
            ? "{$this->college_name} ({$this->college_acronym})"
            : $this->college_name;
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class, 'college_id', 'college_id');
    }

    public function programs(): HasManyThrough
    {
        return $this->hasManyThrough(
            Program::class,
            Department::class,
            'college_id',
            'department_id',
            'college_id',
            'department_id'
        );
    }

    public function designationDetails(): HasMany
    {
        return $this->hasMany(DesignationDetail::class, 'college_id', 'college_id');
    }

    public function deletionBlockReason(): ?string
    {
        $links = [];
        foreach (['departments' => 'departments', 'designationDetails' => 'designation history'] as $relation => $label) {
            $count = $this->getAttribute(Str::snake($relation).'_count');
            if ($count !== null ? $count > 0 : $this->{$relation}()->lockForUpdate()->exists()) {
                $links[] = $label;
            }
        }

        return $links ? 'This college has linked '.implode(', ', $links).' and cannot be deleted.' : null;
    }
}
