<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;

class AccountActivity
{
    public function audit(Request $request, string $event, ?User $actor = null, ?string $subjectType = null, ?int $subjectId = null, array $metadata = []): void
    {
        AuditLog::query()->create([
            'actor_user_id' => $actor?->id,
            'event_type' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'ip_hash' => $this->ipHash($request),
            'user_agent' => substr((string) $request->userAgent(), 0, 500) ?: null,
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ]);
    }

    public function security(Request $request, string $event, ?User $user = null, array $metadata = []): void
    {
        SecurityEvent::query()->create([
            'user_id' => $user?->id,
            'event_type' => $event,
            'ip_hash' => $this->ipHash($request),
            'user_agent' => substr((string) $request->userAgent(), 0, 500) ?: null,
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ]);
    }

    private function ipHash(Request $request): ?string
    {
        $ip = $request->ip();

        return $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }
}
