<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'question_id', 'version_number', 'stem', 'instructions', 'answer_format',
        'language_code', 'source_id', 'source_page', 'source_reference',
        'content_fingerprint', 'change_summary', 'previous_question_status', 'created_by', 'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ContentSource::class, 'source_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('sort_order');
    }

    public function answerKeys(): HasMany
    {
        return $this->hasMany(QuestionAnswerKey::class);
    }

    public function explanations(): HasMany
    {
        return $this->hasMany(QuestionExplanation::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(QuestionReport::class, 'question_version_id');
    }
}
