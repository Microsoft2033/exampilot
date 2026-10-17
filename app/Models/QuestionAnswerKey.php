<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionAnswerKey extends Model
{
    protected $fillable = [
        'question_version_id', 'answer_type', 'answer_payload', 'accepted_answers',
        'marking_notes', 'marks_available', 'verification_status', 'verified_by',
        'verified_at', 'source_id',
    ];

    protected function casts(): array
    {
        return [
            'answer_payload' => 'array',
            'accepted_answers' => 'array',
            'marks_available' => 'decimal:2',
            'verified_at' => 'datetime',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ContentSource::class, 'source_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
