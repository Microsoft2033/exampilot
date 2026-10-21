<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContentSource;
use App\Models\ExamSubject;
use App\Models\ExamYear;
use App\Models\Question;
use App\Models\Topic;
use App\Services\Questions\QuestionContentService;
use App\Support\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class QuestionBulkController
{
    private const MAX_IMPORT_ROWS = 100;
    private const MAX_EXPORT_ROWS = 500;
    private const CSV_HEADERS = [
        'exam_subject_id', 'source_id', 'exam_year_id', 'paper_code', 'question_number',
        'question_type', 'difficulty', 'marks', 'instructions', 'stem', 'option_a', 'option_b', 'option_c', 'option_d',
        'option_e', 'option_f', 'option_g', 'option_h', 'correct_option', 'sample_answer', 'accepted_answers', 'marking_notes', 'topic_ids', 'explanation',
    ];

    public function index(): View
    {
        return view('admin.content.questions.bulk', [
            'examSubjects' => ExamSubject::query()->where('status', 'active')
                ->whereHas('exam', fn ($query) => $query->where('status', 'active'))
                ->whereHas('subject', fn ($query) => $query->where('status', 'active'))
                ->with(['exam.examBody', 'subject'])->orderBy('id')->get(),
            'sources' => ContentSource::query()->orderBy('id')->get(),
            'years' => ExamYear::query()->orderByDesc('year')->get(),
        ]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, self::CSV_HEADERS);
            fclose($output);
        }, 'exampilot-question-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request, AccountActivity $activity): View|RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);
        $handle = fopen($validated['file']->getRealPath(), 'rb');
        if ($handle === false) {
            return back()->withErrors(['file' => 'The CSV file could not be read.']);
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '\\');
            if (! is_array($header) || $header === []) {
                return back()->withErrors(['file' => 'The CSV is empty or has no header row.']);
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($column) => Str::lower(trim((string) $column)), $header);
            if (count($header) !== count(array_unique($header)) || array_diff($header, self::CSV_HEADERS) !== []) {
                return back()->withErrors(['file' => 'The header contains duplicate or unsupported columns. Download the template and use its column names.']);
            }
            foreach (['exam_subject_id', 'source_id', 'stem'] as $required) {
                if (! in_array($required, $header, true)) {
                    return back()->withErrors(['file' => "The required column {$required} is missing."]);
                }
            }

            $validRows = [];
            $rowErrors = [];
            $dataRow = 1;
            $nonEmptyRows = 0;
            while (($values = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $dataRow++;
                if ($values === [null] || count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                    continue;
                }
                $nonEmptyRows++;
                if ($nonEmptyRows > self::MAX_IMPORT_ROWS) {
                    return back()->withErrors(['file' => 'A CSV import can contain at most 100 non-empty data rows.']);
                }
                if (count($values) !== count($header)) {
                    $rowErrors[] = ['row' => $dataRow, 'errors' => ['The number of values does not match the header.']];
                    continue;
                }

                $row = array_combine($header, array_map(fn ($value) => is_string($value) ? trim($value) : '', $values));
                $validator = Validator::make($row, [
                    'exam_subject_id' => ['required', 'integer', 'exists:exam_subjects,id'],
                    'source_id' => ['required', 'integer', 'exists:content_sources,id'],
                    'exam_year_id' => ['nullable', 'integer', 'exists:exam_years,id'],
                    'paper_code' => ['nullable', 'string', 'max:80'],
                    'question_number' => ['nullable', 'string', 'max:40'],
                    'question_type' => ['nullable', 'in:single_choice,theory'],
                    'difficulty' => ['nullable', 'in:easy,medium,hard'],
                    'marks' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
                    'instructions' => ['nullable', 'string', 'max:5000'],
                    'stem' => ['required', 'string', 'max:20000'],
                    'option_a' => ['nullable', 'string', 'max:5000'],
                    'option_b' => ['nullable', 'string', 'max:5000'],
                    'option_c' => ['nullable', 'string', 'max:5000'],
                    'option_d' => ['nullable', 'string', 'max:5000'],
                    'option_e' => ['nullable', 'string', 'max:5000'],
                    'option_f' => ['nullable', 'string', 'max:5000'],
                    'option_g' => ['nullable', 'string', 'max:5000'],
                    'option_h' => ['nullable', 'string', 'max:5000'],
                    'correct_option' => ['nullable', 'regex:/^[A-H]$/i'],
                    'sample_answer' => ['nullable', 'string', 'max:20000'],
                    'accepted_answers' => ['nullable', 'string', 'max:10000'],
                    'marking_notes' => ['nullable', 'string', 'max:20000'],
                    'topic_ids' => ['nullable', 'string', 'max:500'],
                    'explanation' => ['nullable', 'string', 'max:10000'],
                ]);

                $questionType = filled($row['question_type'] ?? null) ? $row['question_type'] : 'single_choice';
                $validator->setData([...$row, 'question_type' => $questionType]);
                if ($questionType === 'single_choice') {
                    $validator->sometimes('option_a', ['required'], fn () => true);
                    $validator->sometimes('option_b', ['required'], fn () => true);
                    $validator->sometimes('correct_option', ['required'], fn () => true);
                } else {
                    $validator->sometimes('sample_answer', ['required'], fn () => true);
                    $validator->sometimes('marking_notes', ['required'], fn () => true);
                    $validator->sometimes('marks', ['required', 'numeric', 'min:0.01'], fn () => true);
                }

                $options = [];
                foreach (range('A', 'H') as $key) {
                    $value = trim((string) ($row['option_'.strtolower($key)] ?? ''));
                    if ($value !== '') {
                        $options[$key] = $value;
                    }
                }
                if ($questionType === 'single_choice' && count($options) < 2) {
                    $validator->errors()->add('options', 'At least two non-empty options are required.');
                }
                $correctOption = Str::upper((string) ($row['correct_option'] ?? ''));
                if ($questionType === 'single_choice' && ! isset($options[$correctOption])) {
                    $validator->errors()->add('correct_option', 'The correct option must name a supplied option.');
                }

                $examSubject = isset($row['exam_subject_id']) ? ExamSubject::query()->with('exam.examBody')->find($row['exam_subject_id']) : null;
                if ($examSubject && ($examSubject->status !== 'active' || ! $examSubject->exam || $examSubject->exam->status !== 'active' || $examSubject->subject()->where('status', 'active')->doesntExist())) {
                    $validator->errors()->add('exam_subject_id', 'The examination subject is not active.');
                }
                if ($questionType === 'theory' && strtoupper((string) $examSubject?->exam?->examBody?->code) === 'JAMB') {
                    $validator->errors()->add('question_type', 'JAMB question-bank items must be objective questions.');
                }

                $topicIds = $this->topicIds($row['topic_ids'] ?? '');
                if ($topicIds === null) {
                    $validator->errors()->add('topic_ids', 'Topic IDs must be separated by | and contain positive whole numbers.');
                } elseif ($topicIds !== [] && $examSubject && Topic::query()->whereIn('id', $topicIds)->where('subject_id', $examSubject->subject_id)->where('status', 'active')->count() !== count($topicIds)) {
                    $validator->errors()->add('topic_ids', 'Every topic must be active and belong to the selected subject.');
                }

                if ($validator->fails()) {
                    $rowErrors[] = ['row' => $dataRow, 'errors' => $validator->errors()->all()];
                    continue;
                }

                $validRows[] = [
                    'row' => $dataRow,
                    'attributes' => [
                        'exam_year_id' => filled($row['exam_year_id'] ?? null) ? (int) $row['exam_year_id'] : null,
                        'paper_code' => $row['paper_code'] ?? null,
                        'question_number' => $row['question_number'] ?? null,
                        'difficulty' => $row['difficulty'] ?? null,
                        'marks' => $row['marks'] ?? null,
                        'instructions' => $row['instructions'] ?? null,
                    ],
                    'question_type' => $questionType,
                    'exam_subject_id' => (int) $row['exam_subject_id'],
                    'source_id' => (int) $row['source_id'],
                    'stem' => $row['stem'],
                    'options' => $options,
                    'correct_option' => $questionType === 'single_choice' ? $correctOption : null,
                    'sample_answer' => $row['sample_answer'] ?? null,
                    'accepted_answers' => array_values(array_filter(array_map('trim', explode('|', (string) ($row['accepted_answers'] ?? ''))))),
                    'marking_notes' => $row['marking_notes'] ?? null,
                    'topic_ids' => $topicIds,
                    'explanation' => $row['explanation'] ?? null,
                ];
            }

            $token = Str::random(64);
            if ($validRows !== []) {
                Cache::put($this->cacheKey($request, $token), $validRows, now()->addMinutes(10));
            }
            if ($rowErrors !== []) {
                $activity->audit($request, 'questions.csv_import_rejected', $request->user(), Question::class, null, [
                    'valid_rows' => count($validRows),
                    'invalid_rows' => count($rowErrors),
                ]);
            }

            return view('admin.content.questions.bulk', [
                'examSubjects' => ExamSubject::query()->where('status', 'active')
                    ->whereHas('exam', fn ($query) => $query->where('status', 'active'))
                    ->whereHas('subject', fn ($query) => $query->where('status', 'active'))
                    ->with(['exam.examBody', 'subject'])->orderBy('id')->get(),
                'sources' => ContentSource::query()->orderBy('id')->get(),
                'years' => ExamYear::query()->orderByDesc('year')->get(),
                'preview' => ['valid_rows' => $validRows, 'errors' => $rowErrors, 'token' => $token],
            ]);
        } finally {
            fclose($handle);
        }
    }

    public function commit(Request $request, QuestionContentService $content, AccountActivity $activity): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'reason' => ['required', 'string', 'min:10', 'max:500', 'regex:/\S/'],
        ]);
        $key = $this->cacheKey($request, $data['token']);
        $rows = Cache::pull($key);
        if (! is_array($rows) || $rows === []) {
            return redirect()->route('admin.content.questions.bulk')->withErrors(['file' => 'This import preview has expired or was already used. Upload the CSV again.']);
        }

        $importId = (string) Str::uuid();
        $created = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $examSubject = ExamSubject::query()->whereKey($row['exam_subject_id'])
                ->where('status', 'active')
                ->whereHas('exam', fn ($query) => $query->where('status', 'active'))
                ->whereHas('subject', fn ($query) => $query->where('status', 'active'))->first();
            $source = ContentSource::query()->find($row['source_id']);
            if (! $examSubject || ! $source || ($row['topic_ids'] !== [] && Topic::query()->whereIn('id', $row['topic_ids'])->where('subject_id', $examSubject->subject_id)->where('status', 'active')->count() !== count($row['topic_ids']))) {
                $skipped++;
                continue;
            }
            if ($row['attributes']['exam_year_id'] !== null && ! ExamYear::query()->whereKey($row['attributes']['exam_year_id'])->exists()) {
                $skipped++;
                continue;
            }

            if ($row['question_type'] === 'theory') {
                $content->createTheoryDraft($examSubject, $source, $request->user(), $row['attributes'], $row['stem'], $row['sample_answer'], $row['marking_notes'], $row['accepted_answers'], $row['topic_ids']);
            } else {
                $content->createDraft($examSubject, $source, $request->user(), $row['attributes'], $row['stem'], $row['options'], $row['correct_option'], $row['topic_ids'], $row['explanation']);
            }
            $created++;
        }

        $activity->audit($request, 'questions.csv_imported', $request->user(), Question::class, null, [
            'import_id' => $importId,
            'reason' => trim($data['reason']),
            'created_count' => $created,
            'skipped_count' => $skipped,
        ]);

        return redirect()->route('admin.content.questions.bulk')->with('success', "Import {$importId}: {$created} draft question(s) created; {$skipped} skipped because their catalogue records changed.");
    }

    public function export(Request $request, AccountActivity $activity): StreamedResponse|RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500', 'regex:/\S/']]);
        $questions = Question::query()->where('status', 'published')
            ->whereHas('currentVersion.source', fn ($query) => $query
                ->whereIn('rights_status', ['licensed', 'permission_granted', 'public_domain_confirmed'])
                ->whereJsonContains('permitted_uses', 'redistribute')
                ->whereJsonContains('permitted_uses', 'answer_key')
                ->where(fn ($rights) => $rights->whereNull('license_start_at')->orWhere('license_start_at', '<=', now()))
                ->where(fn ($rights) => $rights->whereNull('license_end_at')->orWhere('license_end_at', '>=', now())))
            ->whereHas('currentVersion.answerKeys', fn ($query) => $query->where('verification_status', 'verified')->where('answer_type', 'option'))
            ->whereHas('currentVersion', fn ($query) => $query->has('options', '>=', 2))
            ->with(['examSubject.exam.examBody', 'examSubject.subject', 'currentVersion.options', 'currentVersion.answerKeys', 'topics'])
            ->orderBy('id')->limit(self::MAX_EXPORT_ROWS)->get();

        $activity->audit($request, 'questions.csv_exported', $request->user(), Question::class, null, [
            'reason' => trim($data['reason']),
            'row_count' => $questions->count(),
            'row_limit' => self::MAX_EXPORT_ROWS,
            'rights_filter' => ['redistribute', 'answer_key'],
        ]);

        return response()->streamDownload(function () use ($questions): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, self::CSV_HEADERS);
            foreach ($questions as $question) {
                $version = $question->currentVersion;
                $answer = $version->answerKeys->first(fn ($key) => $key->verification_status === 'verified' && $key->answer_type === 'option');
                if (! $answer) {
                    continue;
                }
                $row = [
                    $question->exam_subject_id,
                    $version->source_id,
                    $question->exam_year_id,
                    $question->paper_code,
                    $question->question_number,
                    $question->difficulty,
                    $question->marks,
                    $version->stem,
                ];
                $options = $version->options->keyBy('option_key');
                foreach (range('A', 'H') as $optionKey) {
                    $row[] = $options->get($optionKey)?->option_text;
                }
                $row[] = $answer->answer_payload['option'] ?? null;
                $row[] = $question->topics->pluck('id')->implode('|');
                $row[] = null;
                fputcsv($output, array_map(fn ($value) => $this->csvCell($value === null ? null : (string) $value), $row));
            }
            fclose($output);
        }, 'exampilot-question-export.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function topicIds(string $value): ?array
    {
        if (trim($value) === '') {
            return [];
        }
        $parts = array_map('trim', explode('|', $value));
        foreach ($parts as $part) {
            if (! ctype_digit($part) || (int) $part < 1) {
                return null;
            }
        }

        return array_values(array_unique(array_map('intval', $parts)));
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'question-csv-import:'.$request->user()->id.':'.$token;
    }

    private function csvCell(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/u', $value) === 1 ? "'".$value : $value;
    }
}
