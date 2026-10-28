<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MockExamBlueprintSection extends Model
{
    protected $fillable = ['mock_exam_blueprint_id', 'exam_subject_id', 'exam_year_id', 'question_count', 'position'];

    public function blueprint(): BelongsTo
    {
        return $this->belongsTo(MockExamBlueprint::class, 'mock_exam_blueprint_id');
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    public function examYear(): BelongsTo
    {
        return $this->belongsTo(ExamYear::class);
    }
}