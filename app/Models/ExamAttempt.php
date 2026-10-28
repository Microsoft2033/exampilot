<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ExamAttempt extends Model
{
    protected $fillable = ['user_id', 'exam_subject_id', 'exam_year_id', 'mode', 'duration_seconds', 'status', 'started_at', 'deadline_at', 'submitted_at', 'score', 'max_score', 'percentage', 'result_summary', 'integrity_signals'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime', 'result_summary' => 'array', 'integrity_signals' => 'array', 'score' => 'decimal:2', 'max_score' => 'decimal:2', 'percentage' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::creating(fn (ExamAttempt $attempt) => $attempt->public_id ??= (string) Str::uuid());
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function examSubject(): BelongsTo { return $this->belongsTo(ExamSubject::class); }
    public function examYear(): BelongsTo { return $this->belongsTo(ExamYear::class); }
    public function questions(): HasMany { return $this->hasMany(ExamAttemptQuestion::class)->orderBy('position'); }
}
