<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiFeedbackReport extends Model
{
    protected $fillable = ['ai_request_id', 'user_id', 'rating', 'feedback_type'];

    public function request(): BelongsTo { return $this->belongsTo(AiRequest::class, 'ai_request_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
