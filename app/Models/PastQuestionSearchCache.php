<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PastQuestionSearchCache extends Model
{
    protected $fillable = [
        'provider_key', 'criteria_hash', 'exam_type', 'subject', 'year', 'country',
        'questions', 'fetched_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'questions' => 'array',
            'year' => 'integer',
            'fetched_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
