<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PracticeResponse extends Model
{
    protected $fillable = ['practice_session_question_id', 'response_payload', 'is_correct', 'marks_awarded', 'feedback', 'answered_at', 'evaluated_at'];

    protected function casts(): array
    {
        return ['response_payload' => 'array', 'is_correct' => 'boolean', 'answered_at' => 'datetime', 'evaluated_at' => 'datetime'];
    }

    public function sessionQuestion(): BelongsTo
    {
        return $this->belongsTo(PracticeSessionQuestion::class, 'practice_session_question_id');
    }
}
