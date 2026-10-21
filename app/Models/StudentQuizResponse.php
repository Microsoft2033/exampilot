<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentQuizResponse extends Model
{
    protected $fillable = ['student_quiz_id', 'student_quiz_question_id', 'student_quiz_participant_id', 'selected_option', 'is_correct'];
    protected function casts(): array { return ['selected_option' => 'string', 'is_correct' => 'boolean']; }
    public function quiz(): BelongsTo { return $this->belongsTo(StudentQuiz::class, 'student_quiz_id'); }
    public function question(): BelongsTo { return $this->belongsTo(StudentQuizQuestion::class, 'student_quiz_question_id'); }
    public function participant(): BelongsTo { return $this->belongsTo(StudentQuizParticipant::class, 'student_quiz_participant_id'); }
}
