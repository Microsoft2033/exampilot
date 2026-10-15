<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    protected $fillable = ['name', 'code', 'slug', 'description', 'status'];

    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_subjects')
            ->withPivot(['status', 'paper_structure', 'default_duration_minutes'])
            ->withTimestamps()
            ->wherePivot('status', 'active')
            ->where('exams.status', 'active');
    }

    public function topics(): HasMany
    {
        return $this->hasMany(Topic::class);
    }
}
