<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Exam extends Model
{
    protected $fillable = ['exam_body_id', 'name', 'code', 'level', 'description', 'status'];

    public function examBody(): BelongsTo
    {
        return $this->belongsTo(ExamBody::class);
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'exam_subjects')
            ->withPivot(['status', 'paper_structure', 'default_duration_minutes'])
            ->withTimestamps()
            ->wherePivot('status', 'active')
            ->where('subjects.status', 'active');
    }
}
