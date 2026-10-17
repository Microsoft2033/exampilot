<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamAttemptQuestion extends Model
{
    protected $fillable = ['exam_attempt_id', 'question_id', 'question_version_id', 'position', 'marks_available'];
    protected function casts(): array { return ['marks_available' => 'decimal:2']; }
    public function attempt(): BelongsTo { return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id'); }
    public function question(): BelongsTo { return $this->belongsTo(Question::class); }
    public function version(): BelongsTo { return $this->belongsTo(QuestionVersion::class, 'question_version_id'); }
    public function response(): HasOne { return $this->hasOne(ExamAttemptResponse::class); }
}
