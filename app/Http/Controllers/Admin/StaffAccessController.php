<?php

namespace App\Http\Controllers\Admin;

use App\Models\Role;
use App\Models\User;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class StaffAccessController
{
    private const STAFF_ROLES = ['content_editor', 'content_reviewer'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('email', ''));
        $users = User::query()
            ->where(function ($query) use ($search): void {
                $query->whereHas('roles', fn ($roles) => $roles->whereIn('name', self::STAFF_ROLES));
                if ($search !== '') {
                    $query->orWhere('email', 'like', '%'.$search.'%');
                }
            })
            ->with('roles')
            ->orderBy('email')
            ->paginate(25)
            ->withQueryString();

        return view('admin.staff.index', compact('users', 'search'));
    }

    public function update(
        Request $request,
        User $user,
        AccountActivity $activity,
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['content_editor', 'content_reviewer', 'remove', 'suspend'])],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $afterRoleNames = in_array($validated['role'], self::STAFF_ROLES, true)
            ? [$validated['role']]
            : [];
        $changed = DB::transaction(function () use ($user, $validated, $afterRoleNames, $activity, $request): bool {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($lockedUser->id === $request->user('admin')->id || $lockedUser->hasRole('administrator')) {
                throw ValidationException::withMessages([
                    'role' => 'Administrator access cannot be changed through staff-role management.',
                ]);
            }
            if (in_array($validated['role'], self::STAFF_ROLES, true)
                && (! $lockedUser->hasVerifiedEmail() || $lockedUser->status !== 'active')) {
                throw ValidationException::withMessages([
                    'role' => 'Only active accounts with verified email can receive staff access.',
                ]);
            }

            $before = [
                'roles' => $lockedUser->roles()->whereIn('name', self::STAFF_ROLES)->orderBy('name')->pluck('name')->all(),
                'status' => $lockedUser->status,
            ];
            $statusChanged = $validated['role'] === 'suspend' && $lockedUser->status !== 'suspended';
            if ($before['roles'] === $afterRoleNames && ! $statusChanged) {
                return false;
            }

            $staffRoleIds = Role::query()->whereIn('name', self::STAFF_ROLES)->pluck('id');
            $lockedUser->roles()->detach($staffRoleIds);

            if ($afterRoleNames !== []) {
                $role = Role::query()->where('name', $afterRoleNames[0])->firstOrFail();
                $lockedUser->roles()->syncWithoutDetaching([$role->id]);
            }

            if ($validated['role'] === 'suspend') {
                $lockedUser->forceFill(['status' => 'suspended'])->save();
            }

            $lockedUser->increment('admin_session_version');
            $lockedUser->refresh();
            $activity->audit($request, 'admin.staff_access.changed', $request->user('admin'), User::class, $lockedUser->id, [
                'previous_roles' => $before['roles'],
                'new_roles' => $afterRoleNames,
                'previous_status' => $before['status'],
                'new_status' => $lockedUser->status,
                'reason' => $validated['reason'],
            ]);

            return true;
        });

        if (! $changed) {
            return back()->with('status', 'No staff access changes were needed.');
        }

        return back()->with('status', 'Staff access was updated and existing administrator sessions were revoked.');
    }
}
