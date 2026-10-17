<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentSource extends Model
{
    protected $fillable = [
        'name', 'source_type', 'source_url', 'rights_status', 'rights_holder',
        'license_reference', 'license_start_at', 'license_end_at', 'permitted_uses',
        'reviewed_by', 'reviewed_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'license_start_at' => 'datetime',
            'license_end_at' => 'datetime',
            'permitted_uses' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function questionVersions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class, 'source_id');
    }

    public function allows(string $use): bool
    {
        return in_array($this->rights_status, ['licensed', 'permission_granted', 'public_domain_confirmed'], true)
            && in_array($use, $this->permitted_uses ?? [], true)
            && ($this->license_start_at === null || $this->license_start_at->isPast())
            && ($this->license_end_at === null || $this->license_end_at->isFuture());
    }
}
