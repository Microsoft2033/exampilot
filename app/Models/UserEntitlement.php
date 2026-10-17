<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserEntitlement extends Model
{
    protected $fillable = ['user_id', 'entitlement_key', 'value', 'source_type', 'source_id', 'starts_at', 'ends_at', 'status', 'created_by'];
    protected function casts(): array { return ['value' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
