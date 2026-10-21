<?php

namespace App\Services\Ai;

use App\Models\AiRequest;
use App\Models\CreditAccount;
use App\Models\CreditLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AiCreditLedgerService
{
    public function grant(
        User $user,
        int $credits,
        string $idempotencyKey,
        string $referenceType,
        string $referenceId,
        ?string $description = null,
        ?User $actor = null,
    ): CreditLedgerEntry {
        if ($credits < 1 || $credits > 1_000_000) {
            throw ValidationException::withMessages(['credits' => 'Credit grants must be between 1 and 1,000,000.']);
        }
        if (strlen($idempotencyKey) > 90) {
            throw ValidationException::withMessages(['idempotency_key' => 'The credit operation key is too long.']);
        }

        return DB::transaction(function () use ($user, $credits, $idempotencyKey, $referenceType, $referenceId, $description, $actor): CreditLedgerEntry {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $key = "u{$user->id}:grant:{$idempotencyKey}";
            $existing = CreditLedgerEntry::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $this->assertDuplicateMatches($existing, $user->id, 'grant', $credits, 0);
                return $existing;
            }

            $account = $this->lockedAccount((int) $user->id);
            return $this->append($account, [
                'user_id' => $user->id, 'entry_type' => 'grant', 'available_delta' => $credits,
                'reserved_delta' => 0, 'reference_type' => $referenceType, 'reference_id' => $referenceId,
                'idempotency_key' => $key, 'description' => $description, 'created_by' => $actor?->id,
            ]);
        });
    }

    public function adjust(User $user, int $delta, string $operationId, string $reason, User $actor): CreditLedgerEntry
    {
        if ($delta === 0 || abs($delta) > 1_000_000) {
            throw ValidationException::withMessages(['credits' => 'A manual credit adjustment must be between 1 and 1,000,000 credits in either direction.']);
        }
        if (strlen($operationId) > 80 || trim($reason) === '' || mb_strlen(trim($reason)) > 220) {
            throw ValidationException::withMessages(['reason' => 'The adjustment reason is required and must be no longer than 220 characters.']);
        }

        return DB::transaction(function () use ($user, $delta, $operationId, $reason, $actor): CreditLedgerEntry {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $key = "u{$user->id}:manual_adjustment:{$operationId}";
            $existing = CreditLedgerEntry::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $this->assertDuplicateMatches($existing, $user->id, 'adjustment', $delta, 0);

                return $existing;
            }

            $account = $this->lockedAccount((int) $user->id);

            return $this->append($account, [
                'user_id' => $user->id,
                'entry_type' => 'adjustment',
                'available_delta' => $delta,
                'reserved_delta' => 0,
                'reference_type' => 'admin_adjustment',
                'reference_id' => $operationId,
                'idempotency_key' => $key,
                'description' => 'Manual adjustment: '.trim($reason),
                'created_by' => $actor->id,
            ]);
        });
    }

    public function reserve(AiRequest $request, int $credits): AiRequest
    {
        if ($credits < 0 || $credits > 100_000) {
            throw ValidationException::withMessages(['credits' => 'The request reservation is outside the allowed range.']);
        }

        return DB::transaction(function () use ($request, $credits): AiRequest {
            User::query()->whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            $lockedRequest = AiRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $key = "u{$lockedRequest->user_id}:ai:{$lockedRequest->id}:reserve";
            $existing = CreditLedgerEntry::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $this->assertDuplicateMatches($existing, (int) $lockedRequest->user_id, 'reserve', -$credits, $credits);
                return $lockedRequest;
            }
            if ($lockedRequest->status !== 'queued') {
                throw ValidationException::withMessages(['request' => 'This AI request cannot reserve credits in its current state.']);
            }

            if ($credits === 0) {
                $lockedRequest->forceFill(['status' => 'running', 'credits_reserved' => 0, 'started_at' => now()])->save();
                return $lockedRequest->fresh();
            }

            $account = $this->lockedAccount((int) $lockedRequest->user_id);
            if ($account->available_credits < $credits) {
                throw ValidationException::withMessages(['credits' => 'There are not enough available credits for this request.']);
            }
            $this->append($account, [
                'user_id' => $lockedRequest->user_id, 'ai_request_id' => $lockedRequest->id,
                'entry_type' => 'reserve', 'available_delta' => -$credits, 'reserved_delta' => $credits,
                'idempotency_key' => $key, 'description' => 'Credits reserved for an AI request.',
            ]);
            $lockedRequest->forceFill(['status' => 'running', 'credits_reserved' => $credits, 'started_at' => now()])->save();

            return $lockedRequest->fresh();
        });
    }

    public function settle(AiRequest $request, int $creditsToCharge): AiRequest
    {
        return DB::transaction(function () use ($request, $creditsToCharge): AiRequest {
            User::query()->whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            $lockedRequest = AiRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status === 'succeeded') return $lockedRequest;
            if ($lockedRequest->status !== 'running') {
                throw ValidationException::withMessages(['request' => 'Only a running AI request can be settled.']);
            }
            $reserved = (int) $lockedRequest->credits_reserved;
            if ($creditsToCharge < 0 || $creditsToCharge > $reserved) {
                throw ValidationException::withMessages(['credits' => 'The final charge cannot exceed the amount reserved.']);
            }

            $account = $this->lockedAccount((int) $lockedRequest->user_id);
            if ($creditsToCharge > 0) {
                $this->append($account, [
                    'user_id' => $lockedRequest->user_id, 'ai_request_id' => $lockedRequest->id,
                    'entry_type' => 'charge', 'available_delta' => 0, 'reserved_delta' => -$creditsToCharge,
                    'idempotency_key' => "u{$lockedRequest->user_id}:ai:{$lockedRequest->id}:charge",
                    'description' => 'Credits charged for a completed AI request.',
                ]);
            }
            $released = $reserved - $creditsToCharge;
            if ($released > 0) {
                $this->append($account, [
                    'user_id' => $lockedRequest->user_id, 'ai_request_id' => $lockedRequest->id,
                    'entry_type' => 'release', 'available_delta' => $released, 'reserved_delta' => -$released,
                    'idempotency_key' => "u{$lockedRequest->user_id}:ai:{$lockedRequest->id}:release",
                    'description' => 'Unused reserved credits returned after AI request completion.',
                ]);
            }
            $lockedRequest->forceFill([
                'status' => 'succeeded', 'credits_charged' => $creditsToCharge,
                'credits_refunded' => $released, 'completed_at' => now(), 'error_code' => null,
            ])->save();

            return $lockedRequest->fresh();
        });
    }

    public function release(AiRequest $request, string $errorCode): AiRequest
    {
        return DB::transaction(function () use ($request, $errorCode): AiRequest {
            User::query()->whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            $lockedRequest = AiRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status === 'failed') return $lockedRequest;
            if ($lockedRequest->status !== 'running') {
                throw ValidationException::withMessages(['request' => 'Only a running AI request can release reserved credits.']);
            }

            $reserved = (int) $lockedRequest->credits_reserved;
            if ($reserved > 0) {
                $account = $this->lockedAccount((int) $lockedRequest->user_id);
                $this->append($account, [
                    'user_id' => $lockedRequest->user_id, 'ai_request_id' => $lockedRequest->id,
                    'entry_type' => 'release', 'available_delta' => $reserved, 'reserved_delta' => -$reserved,
                    'idempotency_key' => "u{$lockedRequest->user_id}:ai:{$lockedRequest->id}:release",
                    'description' => 'Reserved credits returned after AI request failure.',
                ]);
            }
            $lockedRequest->forceFill([
                'status' => 'failed', 'credits_refunded' => $reserved,
                'error_code' => preg_match('/^[a-z0-9_]{1,80}$/', $errorCode) ? $errorCode : 'request_failed',
                'completed_at' => now(),
            ])->save();

            return $lockedRequest->fresh();
        });
    }

    /** @return array{available: int, reserved: int, matches: bool} */
    public function reconcile(User $user): array
    {
        $account = CreditAccount::query()->where('user_id', $user->id)->first();
        $ledger = CreditLedgerEntry::query()->where('user_id', $user->id)
            ->selectRaw('COALESCE(SUM(available_delta), 0) as available_total, COALESCE(SUM(reserved_delta), 0) as reserved_total')
            ->first();
        $available = (int) ($ledger->available_total ?? 0);
        $reserved = (int) ($ledger->reserved_total ?? 0);

        return [
            'available' => $available,
            'reserved' => $reserved,
            'matches' => $account === null ? $available === 0 && $reserved === 0
                : (int) $account->available_credits === $available && (int) $account->reserved_credits === $reserved,
        ];
    }

    private function lockedAccount(int $userId): CreditAccount
    {
        CreditAccount::query()->firstOrCreate(['user_id' => $userId]);
        return CreditAccount::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $attributes */
    private function append(CreditAccount $account, array $attributes): CreditLedgerEntry
    {
        $available = (int) $account->available_credits + (int) $attributes['available_delta'];
        $reserved = (int) $account->reserved_credits + (int) ($attributes['reserved_delta'] ?? 0);
        if ($available < 0 || $reserved < 0) {
            throw ValidationException::withMessages(['credits' => 'The credit balance cannot become negative.']);
        }
        $entry = CreditLedgerEntry::query()->create($attributes + ['created_at' => now()]);
        $account->forceFill(['available_credits' => $available, 'reserved_credits' => $reserved])->save();

        return $entry;
    }

    private function assertDuplicateMatches(CreditLedgerEntry $entry, int $userId, string $type, int $available, int $reserved): void
    {
        if ((int) $entry->user_id !== $userId || $entry->entry_type !== $type
            || (int) $entry->available_delta !== $available || (int) $entry->reserved_delta !== $reserved) {
            throw ValidationException::withMessages(['idempotency_key' => 'This credit operation key was already used for a different operation.']);
        }
    }
}
