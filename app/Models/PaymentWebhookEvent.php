<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhookEvent extends Model
{
    protected $fillable = ['gateway', 'event_id', 'event_type', 'signature_valid', 'processing_status', 'payload_hash', 'received_at', 'processed_at', 'failure_code'];
    protected function casts(): array { return ['signature_valid' => 'boolean', 'received_at' => 'datetime', 'processed_at' => 'datetime']; }
}
