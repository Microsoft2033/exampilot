<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StudentQuizQuestion extends Model
{
    protected $fillable = ['student_quiz_id', 'position', 'question', 'options', 'answer', 'explanation', 'turn_expires_at'];
    protected function casts(): array { return ['options' => 'array', 'turn_expires_at' => 'datetime']; }
    public function quiz(): BelongsTo { return $this->belongsTo(StudentQuiz::class, 'student_quiz_id'); }
    public function response(): HasOne { return $this->hasOne(StudentQuizResponse::class, 'student_quiz_question_id'); }
}
