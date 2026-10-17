<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PracticeSession extends Model
{
    protected $fillable = ['user_id', 'exam_subject_id', 'session_type', 'filters', 'question_count', 'status', 'started_at', 'submitted_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'started_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (PracticeSession $session) => $session->public_id ??= (string) Str::uuid());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PracticeSessionQuestion::class)->orderBy('position');
    }
}
