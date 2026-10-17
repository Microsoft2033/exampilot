<?php

namespace App\Http\Controllers\Admin;

use App\Models\Subject;
use App\Models\Topic;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TopicController
{
    public function index(): View
    {
        $subjects = Subject::query()->where('status', 'active')->orderBy('name')->get();
        $topics = Topic::query()->with('subject', 'parent')->latest()->paginate(30);

        return view('admin.content.topics.index', compact('subjects', 'topics'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'parent_id' => ['nullable', 'integer', 'exists:topics,id'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $subject = Subject::query()->whereKey($data['subject_id'])->where('status', 'active')->firstOrFail();
        $parentId = $data['parent_id'] ?? null;
        if ($parentId && ! Topic::query()->whereKey($parentId)->where('subject_id', $subject->id)->exists()) {
            return back()->withErrors(['parent_id' => 'Choose a parent topic from the selected subject.'])->withInput();
        }

        $baseSlug = Str::slug($data['name']) ?: 'topic';
        $slug = $baseSlug;
        $suffix = 2;
        while (Topic::query()->where('subject_id', $subject->id)->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        $topic = Topic::query()->create([
            ...$data,
            'slug' => $slug,
            'status' => 'active',
            'sort_order' => (int) Topic::query()->where('subject_id', $subject->id)->max('sort_order') + 1,
        ]);
        app(AccountActivity::class)->audit($request, 'topic.created', $request->user(), Topic::class, $topic->id, ['subject_id' => $subject->id]);

        return redirect()->route('admin.content.topics.index')->with('success', 'Topic added to the subject catalogue.');
    }
}
