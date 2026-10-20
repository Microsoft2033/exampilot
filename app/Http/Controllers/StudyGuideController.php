<?php

namespace App\Http\Controllers;

use App\Exceptions\AiTutorProviderException;
use App\Models\Exam;
use App\Services\Ai\TopicTutorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class StudyGuideController
{
    public function index(): View
    {
        return view('study-guides.index', $this->viewData() + ['selectedExamId' => null, 'selectedSubjects' => [], 'guides' => []]);
    }

    public function generate(Request $request, TopicTutorService $tutor): View|RedirectResponse
    {
        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'subjects' => ['required', 'array', 'min:1', 'max:4'],
            'subjects.*' => ['required', 'string', 'min:2', 'max:80'],
            'additional_subjects' => ['nullable', 'string', 'max:300'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $subjects = array_merge($validated['subjects'], preg_split('/[,\n]+/', $validated['additional_subjects'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $uniqueSubjects = [];
        foreach ($subjects as $subject) {
            $subject = trim($subject);
            if ($subject === '') continue;
            if (mb_strlen($subject) > 80) {
                return back()->withInput()->withErrors(['additional_subjects' => 'Each subject name must be 80 characters or fewer.']);
            }
            $uniqueSubjects[Str::lower($subject)] ??= $subject;
        }
        $subjects = array_values($uniqueSubjects);
        if (count($subjects) > 4) {
            return back()->withInput()->withErrors(['subjects' => 'Choose up to four subjects, including any additional subjects.']);
        }
        if ($subjects === []) {
            return back()->withInput()->withErrors(['subjects' => 'Choose at least one subject.']);
        }

        $exam = Exam::query()->whereKey($validated['exam_id'])
            ->where('status', 'active')->whereHas('examBody', fn ($query) => $query->where('status', 'active'))
            ->with('examBody')->firstOrFail();
        try {
            $this->extendAiExecutionTime();
            $response = $tutor->generateStudyGuide(
                $request->user(), $exam->examBody->code.' '.$exam->name, $subjects, $validated['idempotency_key']
            );
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('study-guides.index')->withInput($request->only('exam_id', 'subjects', 'additional_subjects'))
                ->withErrors(['ai' => 'The AI tutor could not create these study guides right now. Any reserved credits have been returned. Please try again.']);
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('study-guides.index')->withInput($request->only('exam_id', 'subjects', 'additional_subjects'))
                ->withErrors(['ai' => 'The AI tutor could not create these study guides right now. Please try again.']);
        }

        return view('study-guides.index', array_merge($this->viewData(), [
            'selectedExamId' => (int) $exam->id,
            'selectedSubjects' => $subjects,
            'guides' => $response['validated_output']['guides'],
        ]));
    }

    private function viewData(): array
    {
        $catalogue = Exam::query()->where('status', 'active')->whereHas('examBody', fn ($query) => $query->where('status', 'active'))
            ->with(['examBody', 'subjects' => fn ($query) => $query->where('subjects.status', 'active')])->get();
        $choices = collect(config('study_guides.subject_choices', []));
        foreach ($catalogue as $exam) $choices = $choices->merge($exam->subjects->pluck('name'));
        return [
            'exams' => $catalogue->sortBy('name')->values(),
            'subjectChoices' => $choices->filter()->unique(fn ($name) => Str::lower($name))->sort()->values(),
            'aiEnabled' => (bool) config('ai.enabled', false),
            'creditCost' => (int) config('ai.topic_credit_cost', 1),
            'idempotencyKey' => (string) Str::uuid(),
        ];
    }

    private function extendAiExecutionTime(): void
    {
        if (! function_exists('set_time_limit')) return;
        $currentLimit = (int) ini_get('max_execution_time');
        if ($currentLimit === 0) return;
        $timeout = (int) (config('ai.provider') === 'groq' ? config('services.groq.timeout', 45) : config('services.gemini.timeout', 30));
        set_time_limit(max($currentLimit, $timeout + 15));
    }
}
