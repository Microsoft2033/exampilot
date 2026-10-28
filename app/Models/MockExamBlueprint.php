<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MockExamBlueprint extends Model
{
    protected $fillable = ['name', 'exam_type', 'duration_minutes', 'status', 'description', 'created_by'];

    public function sections(): HasMany
    {
        return $this->hasMany(MockExamBlueprintSection::class)->orderBy('position');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalQuestions(): int
    {
        return (int) $this->sections->sum('question_count');
    }
}