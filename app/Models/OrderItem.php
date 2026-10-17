<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'price_id', 'product_name_snapshot', 'quantity', 'unit_amount', 'line_total', 'entitlements_snapshot'];
    protected function casts(): array { return ['unit_amount' => 'decimal:2', 'line_total' => 'decimal:2', 'entitlements_snapshot' => 'array']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function price(): BelongsTo { return $this->belongsTo(ProductPrice::class, 'price_id'); }
}
