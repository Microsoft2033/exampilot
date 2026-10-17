<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['code', 'name', 'description', 'product_type', 'status', 'metadata'];
    protected function casts(): array { return ['metadata' => 'array']; }
    public function prices(): HasMany { return $this->hasMany(ProductPrice::class, 'product_id'); }
    public function entitlements(): HasMany { return $this->hasMany(ProductEntitlement::class); }
    public function subscriptions(): HasMany { return $this->hasMany(Subscription::class); }
}
