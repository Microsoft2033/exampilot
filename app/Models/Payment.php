<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['order_id', 'user_id', 'gateway', 'gateway_reference', 'idempotency_key', 'amount', 'currency', 'status', 'gateway_status', 'verified_at', 'paid_at', 'failure_code', 'metadata', 'refund_status', 'refunded_amount', 'refunded_at', 'refund_reference', 'refund_reason', 'dispute_status', 'disputed_at', 'dispute_reason'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'verified_at' => 'datetime', 'paid_at' => 'datetime', 'refunded_at' => 'datetime', 'disputed_at' => 'datetime', 'metadata' => 'array']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
