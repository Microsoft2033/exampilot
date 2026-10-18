<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class AiRequest extends Model
{
    protected $fillable = [
        'user_id', 'task_type', 'provider', 'model', 'status', 'input_tokens', 'output_tokens',
        'estimated_cost', 'actual_cost', 'credits_reserved', 'credits_charged', 'credits_refunded',
        'idempotency_key', 'error_code', 'safe_metadata', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'estimated_cost' => 'decimal:6', 'actual_cost' => 'decimal:6', 'safe_metadata' => 'array',
            'started_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (AiRequest $request) => $request->public_id ??= (string) Str::uuid());
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function ledgerEntries(): HasMany { return $this->hasMany(CreditLedgerEntry::class); }
    public function feedback(): HasOne { return $this->hasOne(AiFeedbackReport::class, 'ai_request_id'); }
}
