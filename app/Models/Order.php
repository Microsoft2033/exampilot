<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = ['user_id', 'status', 'currency', 'subtotal', 'discount_total', 'tax_total', 'total', 'idempotency_key', 'paid_at'];
    protected function casts(): array { return ['subtotal' => 'decimal:2', 'discount_total' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2', 'paid_at' => 'datetime']; }
    protected static function booted(): void { static::creating(fn (Order $order) => $order->public_id ??= (string) Str::uuid()); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class); }
}
