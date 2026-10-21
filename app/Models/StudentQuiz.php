<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class StudentQuiz extends Model
{
    protected $fillable = ['created_by', 'topic', 'question_count', 'duration_minutes', 'mode', 'status', 'expires_at', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return ['duration_minutes' => 'integer', 'expires_at' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (StudentQuiz $quiz) => $quiz->public_id ??= (string) Str::uuid());
    }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function questions(): HasMany { return $this->hasMany(StudentQuizQuestion::class)->orderBy('position'); }
    public function participants(): HasMany { return $this->hasMany(StudentQuizParticipant::class); }
    public function responses(): HasMany { return $this->hasMany(StudentQuizResponse::class); }
}
