<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentSource;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContentSourceController
{
    public function index(): View
    {
        $sources = ContentSource::query()->with('reviewer')->latest()->paginate(20);

        return view('admin.content.sources.index', compact('sources'));
    }

    public function create(): View
    {
        return view('admin.content.sources.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'source_type' => ['required', Rule::in(['official', 'licensed', 'user_submitted', 'original', 'public_reference', 'other'])],
            'source_url' => ['nullable', 'url', 'max:1000'],
            'rights_holder' => ['nullable', 'string', 'max:200'],
            'license_reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $source = ContentSource::query()->create([
            ...$data,
            'rights_status' => 'pending_review',
            'permitted_uses' => [],
        ]);

        app(AccountActivity::class)->audit($request, 'content_source.created', $request->user(), ContentSource::class, $source->id, [
            'source_type' => $source->source_type,
            'rights_status' => $source->rights_status,
        ]);

        return redirect()->route('admin.content.sources.index')->with('success', 'Source added and queued for rights review.');
    }

    public function review(Request $request, ContentSource $source): RedirectResponse
    {
        $data = $request->validate([
            'rights_status' => ['required', Rule::in(['licensed', 'permission_granted', 'public_domain_confirmed', 'restricted', 'unknown'])],
            'permitted_uses' => ['nullable', 'array'],
            'permitted_uses.*' => [Rule::in(['display', 'practice', 'answer_key', 'explanation', 'offline', 'redistribute', 'ai_process'])],
            'license_reference' => ['nullable', 'string', 'max:255'],
            'rights_holder' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $eligibleRights = in_array($data['rights_status'], ['licensed', 'permission_granted', 'public_domain_confirmed'], true);
        if ($eligibleRights && blank($data['license_reference'] ?? $source->license_reference)) {
            return back()->withErrors(['license_reference' => 'Add the permission, licence, or public-domain evidence reference before granting uses.'])->withInput();
        }

        $uses = $eligibleRights ? array_values(array_unique($data['permitted_uses'] ?? [])) : [];

        DB::transaction(function () use ($source, $request, $data, $eligibleRights, $uses): void {
            $source->forceFill([
                'rights_status' => $data['rights_status'],
                'permitted_uses' => $uses,
                'license_reference' => $data['license_reference'] ?? $source->license_reference,
                'rights_holder' => $data['rights_holder'] ?? $source->rights_holder,
                'notes' => $data['notes'] ?? $source->notes,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();

            app(AccountActivity::class)->audit($request, 'content_source.rights_reviewed', $request->user(), ContentSource::class, $source->id, [
                'rights_status' => $data['rights_status'],
                'permitted_uses' => $eligibleRights ? $uses : [],
            ]);
        });

        return redirect()->route('admin.content.sources.index')->with('success', 'Source rights review saved.');
    }
}
