<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Models\UserEntitlement;

final class EntitlementService
{
    public function allows(User $user, string $key): bool
    {
        return $this->activeGrant($user, $key) !== null;
    }

    public function value(User $user, string $key): ?array
    {
        return $this->activeGrant($user, $key)?->value;
    }

    /** @return \Illuminate\Support\Collection<int, UserEntitlement> */
    public function activeFor(User $user)
    {
        return UserEntitlement::query()->where('user_id', $user->id)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('entitlement_key')->get();
    }

    private function activeGrant(User $user, string $key): ?UserEntitlement
    {
        return UserEntitlement::query()->where('user_id', $user->id)->where('entitlement_key', $key)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('id')->first();
    }
}
