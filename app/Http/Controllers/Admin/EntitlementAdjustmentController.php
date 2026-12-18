<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserEntitlement;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EntitlementAdjustmentController extends Controller
{
    public function store(Request $request, AccountActivity $activity): RedirectResponse
    {
        $data = $request->validate([
            'user_email' => ['required', 'email', 'max:180', 'exists:users,email'],
            'entitlement_key' => ['required', 'string', 'max:120'],
            'action' => ['required', 'in:grant,revoke'],
            'value' => ['nullable', 'array'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $user = User::query()->where('email', $data['user_email'])->firstOrFail();

        if ($data['action'] === 'grant') {
            UserEntitlement::query()->firstOrCreate([
                'user_id' => $user->id,
                'entitlement_key' => $data['entitlement_key'],
                'source_type' => 'manual',
                'source_id' => 'admin-'.now()->timestamp,
            ], [
                'value' => $data['value'] ?? ['enabled' => true],
                'starts_at' => now(),
                'ends_at' => null,
                'status' => 'active',
                'created_by' => $request->user()->id,
            ]);
        } else {
            UserEntitlement::query()
                ->where('user_id', $user->id)
                ->where('entitlement_key', $data['entitlement_key'])
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'ends_at' => now()]);
        }

        $activity->audit($request, 'billing.entitlement_'.($data['action'] === 'grant' ? 'granted' : 'revoked'), $request->user(), User::class, $user->id, [
            'entitlement_key' => $data['entitlement_key'],
            'reason' => trim($data['reason']),
        ]);

        return back()->with('success', 'Entitlement adjustment recorded.');
    }
}