<?php

namespace App\Http\Controllers\Admin;

use App\Models\CreditAccount;
use App\Models\CreditLedgerEntry;
use App\Models\User;
use App\Services\Ai\AiCreditLedgerService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class AiCreditAdjustmentController
{
    public function index(Request $request): View
    {
        $search = trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:180']])['search'] ?? ''));
        $entries = CreditLedgerEntry::query()->with(['user', 'actor'])
            ->when($search !== '', fn ($query) => $query->whereHas('user', fn ($users) => $users
                ->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('admin.ai-credits.index', compact('entries', 'search'));
    }

    public function store(Request $request, AiCreditLedgerService $ledger, AccountActivity $activity): RedirectResponse
    {
        $data = $request->validate([
            'user_email' => ['required', 'email', 'max:180', 'exists:users,email'],
            'direction' => ['required', 'in:add,remove'],
            'credits' => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason' => ['required', 'string', 'min:10', 'max:220', 'regex:/\S/'],
        ]);
        $user = User::query()->where('email', $data['user_email'])->firstOrFail();
        $delta = (int) $data['credits'] * ($data['direction'] === 'add' ? 1 : -1);
        $operationId = (string) Str::uuid();

        DB::transaction(function () use ($request, $ledger, $activity, $user, $delta, $operationId, $data): void {
            $entry = $ledger->adjust($user, $delta, $operationId, trim($data['reason']), $request->user());
            $activity->audit($request, 'ai_credits.manual_adjusted', $request->user(), User::class, $user->id, [
                'ledger_entry_id' => $entry->id,
                'operation_id' => $operationId,
                'credit_delta' => $delta,
                'reason' => trim($data['reason']),
            ]);
        });

        $balance = (int) CreditAccount::query()->where('user_id', $user->id)->value('available_credits');

        return redirect()->route('admin.ai-credits.index')->with('success', "Adjusted {$user->email} by {$delta} credits. Available balance: {$balance}.");
    }
}
