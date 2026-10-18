<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditAccount extends Model
{
    protected $fillable = ['user_id', 'available_credits', 'reserved_credits'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
