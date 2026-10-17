<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionReport extends Model
{
    protected $fillable = [
        'question_id', 'question_version_id', 'reported_by', 'report_type', 'details', 'status',
        'triaged_by', 'triaged_at', 'resolved_by', 'resolved_at', 'resolution_notes', 'question_blocked_at', 'question_restored_at',
    ];

    protected function casts(): array
    {
        return ['triaged_at' => 'datetime', 'resolved_at' => 'datetime', 'question_blocked_at' => 'datetime', 'question_restored_at' => 'datetime'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function triager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triaged_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
