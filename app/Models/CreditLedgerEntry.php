<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CreditLedgerEntry extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'ai_request_id', 'entry_type', 'available_delta', 'reserved_delta',
        'reference_type', 'reference_id', 'idempotency_key', 'description', 'created_by', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Credit ledger entries are immutable.'));
        static::deleting(static fn () => throw new LogicException('Credit ledger entries are immutable.'));
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function request(): BelongsTo { return $this->belongsTo(AiRequest::class, 'ai_request_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
