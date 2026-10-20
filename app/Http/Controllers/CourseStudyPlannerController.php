<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Exceptions\AiTutorProviderException;
use App\Services\Ai\TopicTutorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class CourseStudyPlannerController
{
    public function index(): View
    {
        return view('study-planner.index', $this->viewData() + ['idempotencyKey' => (string) Str::uuid()]);
    }

    public function recommend(Request $request, TopicTutorService $tutor): View|RedirectResponse
    {
        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'course' => ['required', 'string', 'min:2', 'max:120'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $exam = Exam::query()->whereKey($validated['exam_id'])
            ->where('status', 'active')
            ->whereHas('examBody', fn ($query) => $query->where('status', 'active'))
            ->with(['examBody', 'subjects' => fn ($query) => $query->where('subjects.status', 'active')])
            ->firstOrFail();
        try {
            $this->extendAiExecutionTime();
            $response = $tutor->recommendCourseSubjects(
                $request->user(),
                $exam->examBody->code.' '.$exam->name,
                trim($validated['course']),
                $exam->subjects->pluck('name')->all(),
                $validated['idempotency_key'],
            );
        } catch (AiTutorProviderException $exception) {
            report($exception);
            return redirect()->route('study-planner.index')->withInput($request->only('exam_id', 'course'))
                ->withErrors(['ai' => 'The AI tutor could not suggest subjects right now. Any reserved credits have been returned. Please try again.']);
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('study-planner.index')->withInput($request->only('exam_id', 'course'))
                ->withErrors(['ai' => 'The AI tutor could not suggest subjects right now. Please try again.']);
        }

        $availableSubjects = $exam->subjects->mapWithKeys(fn ($subject) => [$this->normalize($subject->name) => true]);
        $recommendation = $response['validated_output'];
        $recommendation['course'] = trim($validated['course']);
        $recommendation['subjects'] = array_map(fn (array $subject) => $subject + [
            'available' => $availableSubjects->has($this->normalize($subject['name'])),
        ], $recommendation['subjects']);

        return view('study-planner.index', array_merge($this->viewData(), [
            'selectedExamId' => (int) $exam->id,
            'course' => trim($validated['course']),
            'selectedExam' => $exam,
            'recommendation' => $recommendation,
            'idempotencyKey' => (string) Str::uuid(),
        ]));
    }

    /** @return array<string, mixed> */
    private function viewData(): array
    {
        return [
            'exams' => Exam::query()->where('status', 'active')
                ->whereHas('examBody', fn ($query) => $query->where('status', 'active'))
                ->with('examBody')->orderBy('name')->get(),
            'selectedExamId' => null,
            'course' => null,
            'selectedExam' => null,
            'recommendation' => null,
            'aiEnabled' => (bool) config('ai.enabled', false),
            'creditCost' => (int) config('ai.topic_credit_cost', 1),
        ];
    }

    private function extendAiExecutionTime(): void
    {
        if (! function_exists('set_time_limit')) return;
        $currentLimit = (int) ini_get('max_execution_time');
        if ($currentLimit === 0) return;
        $requestTimeout = (int) (config('ai.provider') === 'groq' ? config('services.groq.timeout', 45) : config('services.gemini.timeout', 30));
        set_time_limit(max($currentLimit, $requestTimeout + 15));
    }

    private function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($value))) ?? '');
    }
}
