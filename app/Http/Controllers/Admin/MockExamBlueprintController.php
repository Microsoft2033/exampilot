<?php

namespace App\Http\Controllers\Admin;

use App\Models\ExamSubject;
use App\Models\MockExamBlueprint;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class MockExamBlueprintController
{
    public function index(): View
    {
        $blueprints = MockExamBlueprint::query()->with('sections.examSubject.subject')
            ->orderBy('status')->orderBy('name')->paginate(20);

        return view('admin.mock-exams.index', compact('blueprints'));
    }

    public function create(): View
    {
        $subjects = ExamSubject::query()->with(['exam.examBody', 'subject'])
            ->where('status', 'active')->orderBy('id')->limit(200)->get();

        return view('admin.mock-exams.create', compact('subjects'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'exam_type' => ['required', Rule::in(['jamb', 'waec', 'neco', 'post_utme', 'university'])],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sections' => ['required', 'array', 'min:1', 'max:10'],
            'sections.*.exam_subject_id' => ['required', 'integer', 'exists:exam_subjects,id'],
            'sections.*.exam_year_id' => ['nullable', 'integer', 'exists:exam_years,id'],
            'sections.*.question_count' => ['required', 'integer', 'min:1', 'max:200'],
        ]);

        $blueprint = DB::transaction(function () use ($request, $data): MockExamBlueprint {
            $blueprint = MockExamBlueprint::query()->create([
                'name' => trim($data['name']),
                'exam_type' => $data['exam_type'],
                'duration_minutes' => $data['duration_minutes'],
                'status' => 'draft',
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'created_by' => $request->user()->id,
            ]);
            foreach (array_values($data['sections']) as $position => $section) {
                $blueprint->sections()->create([
                    'exam_subject_id' => $section['exam_subject_id'],
                    'exam_year_id' => $section['exam_year_id'] ?? null,
                    'question_count' => $section['question_count'],
                    'position' => $position + 1,
                ]);
            }
            return $blueprint;
        });

        app(AccountActivity::class)->audit($request, 'mock_blueprint.created', $request->user(), MockExamBlueprint::class, $blueprint->id, ['name' => $blueprint->name]);

        return redirect()->route('admin.mock-exams.show', $blueprint)->with('success', 'Blueprint draft created. Publish it when the sections are final.');
    }

    public function show(MockExamBlueprint $blueprint): View
    {
        $blueprint->load('sections.examSubject.subject', 'sections.examSubject.exam');

        return view('admin.mock-exams.show', compact('blueprint'));
    }

    public function publish(Request $request, MockExamBlueprint $blueprint): RedirectResponse
    {
        if ($blueprint->sections()->count() === 0) {
            return back()->withErrors(['blueprint' => 'Add at least one section before publishing.']);
        }
        $blueprint->forceFill(['status' => 'published'])->save();
        app(AccountActivity::class)->audit($request, 'mock_blueprint.published', $request->user(), MockExamBlueprint::class, $blueprint->id);

        return back()->with('success', 'Blueprint published. Students can now start papers from it.');
    }

    public function pause(Request $request, MockExamBlueprint $blueprint): RedirectResponse
    {
        $blueprint->forceFill(['status' => 'paused'])->save();
        app(AccountActivity::class)->audit($request, 'mock_blueprint.paused', $request->user(), MockExamBlueprint::class, $blueprint->id);

        return back()->with('success', 'Blueprint paused. It no longer appears to students.');
    }
}