<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentQuizParticipant extends Model
{
    protected $fillable = ['student_quiz_id', 'user_id', 'status', 'answers', 'score', 'current_question_position', 'question_expires_at', 'invited_at', 'joined_at', 'completed_at'];
    protected function casts(): array { return ['answers' => 'array', 'current_question_position' => 'integer', 'question_expires_at' => 'datetime', 'invited_at' => 'datetime', 'joined_at' => 'datetime', 'completed_at' => 'datetime']; }
    public function quiz(): BelongsTo { return $this->belongsTo(StudentQuiz::class, 'student_quiz_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function responses(): HasMany { return $this->hasMany(StudentQuizResponse::class, 'student_quiz_participant_id'); }
}
