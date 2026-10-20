<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class QuestionOcrTask extends Model
{
    protected $fillable = [
        'public_id', 'user_id', 'idempotency_key', 'image_path', 'mime_type', 'status',
        'recognized_text', 'error_message', 'expires_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
