<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Question extends Model
{
    protected $fillable = [
        'exam_subject_id', 'exam_year_id', 'paper_code', 'question_number',
        'question_type', 'difficulty', 'marks', 'status', 'current_version_id',
        'created_by', 'published_at',
    ];

    protected function casts(): array
    {
        return ['marks' => 'decimal:2', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Question $question): void {
            $question->public_id ??= (string) Str::uuid();
        });
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    public function examYear(): BelongsTo
    {
        return $this->belongsTo(ExamYear::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'current_version_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class);
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'question_topics')->withTimestamps();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(QuestionReview::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(QuestionReport::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
