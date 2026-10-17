<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPrice extends Model
{
    protected $table = 'prices';
    protected $fillable = ['product_id', 'currency', 'amount', 'billing_interval', 'interval_count', 'is_active', 'effective_from', 'effective_until'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'is_active' => 'boolean', 'effective_from' => 'datetime', 'effective_until' => 'datetime']; }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
