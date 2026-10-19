<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AiOcrUsage extends Model
{
    protected $fillable = [
        'user_id', 'provider', 'model', 'status', 'input_tokens', 'output_tokens',
        'input_cost_per_million_usd', 'output_cost_per_million_usd', 'estimated_cost_usd',
        'error_code', 'idempotency_key', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'input_cost_per_million_usd' => 'decimal:6',
            'output_cost_per_million_usd' => 'decimal:6',
            'estimated_cost_usd' => 'decimal:10',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
