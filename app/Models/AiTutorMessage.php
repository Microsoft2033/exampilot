<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiTutorMessage extends Model
{
    protected $fillable = ['conversation_id', 'ai_request_id', 'role', 'content', 'was_truncated'];
    protected $touches = ['conversation'];

    protected function casts(): array { return ['was_truncated' => 'boolean']; }

    public function conversation(): BelongsTo { return $this->belongsTo(AiTutorConversation::class, 'conversation_id'); }
    public function aiRequest(): BelongsTo { return $this->belongsTo(AiRequest::class); }
}
