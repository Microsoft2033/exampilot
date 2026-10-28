<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAttemptResponse extends Model
{
    protected $fillable = ['exam_attempt_question_id', 'response_payload', 'marks_awarded', 'is_correct', 'evaluation_status', 'feedback', 'answered_at', 'evaluated_at', 'flagged_for_review'];
    protected function casts(): array { return ['response_payload' => 'array', 'marks_awarded' => 'decimal:2', 'is_correct' => 'boolean', 'flagged_for_review' => 'boolean', 'answered_at' => 'datetime', 'evaluated_at' => 'datetime']; }
    public function attemptQuestion(): BelongsTo { return $this->belongsTo(ExamAttemptQuestion::class, 'exam_attempt_question_id'); }
}
