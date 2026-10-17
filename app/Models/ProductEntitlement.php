<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductEntitlement extends Model
{
    protected $fillable = ['product_id', 'entitlement_key', 'value'];
    protected function casts(): array { return ['value' => 'array']; }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
