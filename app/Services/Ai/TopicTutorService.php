<?php

namespace App\Services\Ai;

use App\DataTransferObjects\AiGenerationInput;
use App\DataTransferObjects\AiGenerationResult;
use App\Exceptions\AiTutorProviderException;
use App\Models\AiTutorConversation;
use App\Models\Question;
use App\Models\User;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TopicTutorService
{
    private const PLAIN_TEXT_RULES = ' Use plain text only: no Markdown headings (#), bold markers, code fences, or horizontal rules (---). Put each section label and numbered step on its own line, with a blank line between sections. Keep paragraphs short and explain one idea at a time. Start directly with the explanation or solution, except for the requested personalized opening at the start of a new topic lesson. Do not add generic introductions elsewhere, closing offers, feedback requests, or commentary about your answer. Include only relevant teaching content.';
    private const CALCULATION_RULES = ' For calculation questions, give a detailed, teachable working: identify the known values and what must be found; state the formula and briefly explain why it applies; convert units when needed and show the conversion; substitute the values with units; show the arithmetic in clear intermediate steps, placing each step on its own line rather than jumping to the result; then state the final answer with correct units and sensible rounding. Write equations in readable plain text, use × and ÷ when helpful, and use parentheses to make fractions clear. Check that the result is reasonable when possible. Explain any assumptions. Do not force this calculation layout for questions that do not involve calculations.';

    public function __construct(
        private readonly AiRequestService $requests,
        private readonly AiTutorProviderRegistry $providers,
        private readonly AiCreditLedgerService $credits,
    ) {}

    public function teach(User $user, string $topic, ?string $focus, string $idempotencyKey): array
    {
        $topic = trim($topic);
        $focus = trim((string) $focus);
        $creditCost = (int) config('ai.topic_credit_cost', 1);
        $request = $this->requests->start($user, 'topic_tutor', $idempotencyKey, $creditCost, ['content_kind' => 'learner_topic']);

        // Never repeat a completed or in-flight provider request when a browser retries a POST.
        if ($request->status !== 'running') {
            throw ValidationException::withMessages(['topic' => 'This tutor request was already processed. Start a new lesson to continue.']);
        }

        $input = new AiGenerationInput('topic_tutor', [
            ['role' => 'system', 'content' => 'You are ExamPilot, a patient Nigerian secondary-school examination tutor. Teach the learner-provided topic without claiming that your explanation is an official marking scheme. Begin with a brief personalized opening in this format: "Hello! I am ExamPilot, your tutor. We will look at [topic] at the [appropriate curriculum level] level (the foundation needed for [relevant examinations])." For Senior Secondary Physics topics, use "Senior Secondary Physics" and mention SSCE, WAEC, NECO, and UTME. Choose an appropriate level and relevant examinations for other topics. Then use clear language and this structure: Quick idea; Step-by-step lesson; Worked example; Check your understanding (one question); Key takeaway. If the topic is ambiguous, state your assumption.'.self::PLAIN_TEXT_RULES],
            ['role' => 'user', 'content' => "Teach me about: {$topic}".($focus !== '' ? "\nWhat I want to focus on: {$focus}" : '')],
        ]);

        try {
            /** @var AiGenerationResult $result */
            $result = $this->cleanTutorFormatting($this->providers->current()->generate($input));
            $request->forceFill([
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
            ])->save();
            $this->credits->settle($request, $creditCost);

            return ['request' => $request->fresh(), 'result' => $result];
        } catch (AiTutorProviderException $exception) {
            $this->credits->release($request, $exception->category);
            throw $exception;
        } catch (\Throwable $exception) {
            $this->credits->release($request, 'internal_error');
            throw $exception;
        }
    }

    public function continueConversation(User $user, AiTutorConversation $conversation, string $newMessage, string $idempotencyKey): array
    {
        $systemPrompt = $conversation->mode === 'question_solver'
            ? "You are ExamPilot, a patient Nigerian secondary-school examination question tutor. Continue solving the learner's question using the conversation context. Explain reasoning clearly, show steps, and distinguish assumptions from facts. When continuing a calculation, show the full working and explain each step using the calculation instructions. Do not claim your answer is official or verified.".self::CALCULATION_RULES.self::PLAIN_TEXT_RULES
            : "You are ExamPilot, a patient Nigerian secondary-school examination tutor. The conversation topic is: {$conversation->topic}. Answer the learner's latest message using the conversation context. Explain clearly, state assumptions where needed, and do not claim your answer is an official marking scheme.".self::PLAIN_TEXT_RULES;
        $inputLimit = max(1, (int) config('ai.limits.max_input_characters', 8000));
        $remainingCharacters = $inputLimit - mb_strlen($systemPrompt) - mb_strlen($newMessage);
        $history = $conversation->messages()->orderByDesc('id')->limit(20)->get();
        $context = [];
        foreach ($history as $historyMessage) {
            $length = mb_strlen($historyMessage->content);
            if ($length > $remainingCharacters) {
                if ($context === [] && $remainingCharacters > 0 && $historyMessage->role === 'assistant') {
                    array_unshift($context, [
                        'role' => 'assistant',
                        'content' => mb_substr($historyMessage->content, -$remainingCharacters),
                    ]);
                }
                break;
            }
            array_unshift($context, [
                'role' => $historyMessage->role === 'assistant' ? 'assistant' : 'user',
                'content' => $historyMessage->content,
            ]);
            $remainingCharacters -= $length;
        }
        if (($context[0]['role'] ?? null) === 'assistant') array_shift($context);
        $prompt = [['role' => 'system', 'content' => $systemPrompt], ...$context, ['role' => 'user', 'content' => $newMessage]];

        $isQuestionSolver = $conversation->mode === 'question_solver';

        return $this->generate(
            $user,
            $idempotencyKey,
            $prompt,
            $isQuestionSolver ? 'solve_theory' : 'topic_tutor',
            $isQuestionSolver ? 'learner_question' : 'learner_topic',
        );
    }

    public function solveQuestion(User $user, string $question, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, a patient Nigerian secondary-school examination tutor. Solve the learner-provided exam question. Read it carefully, explain the reasoning, and state a clear final answer. For multiple-choice questions, identify the option and explain why it fits. If required information is missing or the question is ambiguous, say so instead of guessing. Do not claim the answer is official or independently verified.'.self::CALCULATION_RULES.self::PLAIN_TEXT_RULES;

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $question],
        ], 'solve_theory', 'learner_question');
    }

    public function giveHint(User $user, string $question, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, a patient Nigerian secondary-school examination tutor. Give exactly one helpful hint for the question. Nudge the learner toward the next useful idea or step without giving the final answer or completing the solution. If they need another hint, they can ask again. Do not claim the hint is official.'.self::PLAIN_TEXT_RULES;

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $question],
        ], 'give_hint', 'learner_question');
    }

    public function explainExistingQuestion(User $user, Question $question, string $idempotencyKey): array
    {
        $version = $question->currentVersion;
        if (! $version) {
            throw ValidationException::withMessages(['question' => 'This question has no current version to explain.']);
        }

        $approvedAnswer = $version->answerKeys->first(function ($key) use ($version): bool {
            $source = $key->source ?? $version->source;
            return $key->verification_status === 'verified'
                && $source?->allows('answer_key')
                && $source?->allows('ai_process');
        });
        $approvedExplanation = $version->explanations->first(function ($explanation) use ($version): bool {
            $source = $explanation->source ?? $version->source;
            return $explanation->verification_status === 'verified'
                && $source?->allows('explanation')
                && $source?->allows('ai_process');
        });

        $options = $version->options->map(fn ($option): string => $option->option_key.'. '.$option->option_text)->implode("\n");
        $reference = [];
        if ($approvedAnswer) {
            $reference[] = 'Verified answer reference (preserve this answer unless the supplied question itself conflicts): '.json_encode($approvedAnswer->answer_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (filled($approvedAnswer->marking_notes)) $reference[] = 'Verified marking notes: '.$approvedAnswer->marking_notes;
        }
        if ($approvedExplanation) $reference[] = 'Reviewed explanation: '.$approvedExplanation->body;
        $referenceText = $reference === []
            ? 'No verified answer or reviewed explanation was available for AI use. Solve independently and clearly label the result as generated, not official.'
            : implode("\n", $reference);

        $content = "Explain this published examination question in learner-friendly steps. If it is multiple choice, explain why the correct option fits and why the other options do not when useful. Do not present generated reasoning as an official marking scheme.\n\nQuestion:\n{$version->stem}";
        if (filled($version->instructions)) $content .= "\nInstructions:\n{$version->instructions}";
        if ($options !== '') $content .= "\nOptions:\n{$options}";
        $content .= "\n\nAuthorized references:\n{$referenceText}";

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => 'You are ExamPilot, a careful examination tutor. Explain the question accurately, use verified references when provided, and distinguish verified answer information from your own explanation. Do not invent official marking guidance.'.self::CALCULATION_RULES.self::PLAIN_TEXT_RULES],
            ['role' => 'user', 'content' => $content],
        ], 'explain_mcq', 'learner_question', ['question_version_id' => $version->id]);
    }

    public function evaluateTheory(User $user, string $question, string $attempt, ?int $maximumMarks, string $idempotencyKey): array
    {
        $markContext = $maximumMarks === null
            ? 'No maximum mark was supplied. Give qualitative feedback and do not invent a numeric score.'
            : "Maximum marks: {$maximumMarks}. Create a transparent AI-estimated rubric whose available marks add up to {$maximumMarks}. Show marks awarded for each criterion and ensure the awarded total does not exceed {$maximumMarks}.";
        $systemPrompt = 'You are ExamPilot, a supportive secondary-school tutor reviewing a learner answer. Assess the response using a clear criterion-based rubric. Your rubric and score are AI estimates, not official marking. If no verified official marking guide is provided, say the criteria were generated for feedback. Identify correct points, missing or inaccurate points, and give a concise improved answer. Be fair when equivalent wording is used. Do not claim certainty beyond the evidence.'.self::PLAIN_TEXT_RULES;
        $content = "Question:\n{$question}\n\nLearner's answer:\n{$attempt}\n\n{$markContext}";

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $content],
        ], 'evaluate_theory', 'learner_question');
    }

    public function generatePractice(User $user, string $topic, int $count, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, a careful Nigerian secondary-school examination question writer. Create original practice questions only; never present them as official past questions. Write in clear, natural, age-appropriate English. Every question must be grammatically complete, specific to the requested topic, self-contained, and solvable from the information given. Avoid awkward phrasing, vague references, unnecessary wording, and ambiguous assumptions. Return only valid JSON with this exact shape: {"questions":[{"question":"...","options":{"A":"...","B":"...","C":"...","D":"..."},"answer":"A","explanation":"..."}]}. Return exactly the requested number of distinct questions. Each must have four plausible options and exactly one correct answer. Write all mathematics as plain text, never LaTeX or dollar-delimited math. In algebraic expressions, show multiplication with *, division with /, subtraction with -, and powers with ^. Use parentheses to make the numerator and denominator explicit; for example write ((a^5 * b^2) / (a^3 * b)), not a^5 b^2/a^3 b. For calculation questions, state all required values with units and make clear what quantity is being asked for. Use consistent units unless unit conversion is being tested. Ensure every option uses a consistent format and unit, and make distractors reflect plausible calculation errors. In each calculation explanation, show the known values, the relevant formula, substitution with units, the key arithmetic steps, and the final value with unit and sensible rounding. Keep non-calculation explanations concise but clear. Before returning, independently solve every question and verify that its answer letter points to the matching option and that the explanation reaches that same answer. Escape JSON strings correctly. Do not include Markdown or text outside the JSON.';
        $content = "Create {$count} original multiple-choice practice questions about this topic: {$topic}. Target Nigerian senior-secondary/UTME level when suitable. Include calculation questions when the topic calls for them; do not force calculations into a non-calculation topic. Vary the question wording and skill tested. Make each question understandable without relying on another question.";
        $validator = fn (string $text): array => $this->validateGeneratedPractice($text, $count);

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $content],
        ], 'generate_practice', 'learner_topic', [], $validator);
    }

    public function generateStudentQuiz(User $user, string $topic, int $count, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, an expert Nigerian secondary-school quiz writer. Create original multiple-choice questions only. Write clear, age-appropriate English. Questions must be self-contained, unambiguous, and specifically about the requested topic. Use plain text mathematics only: *, /, -, +, ^ and parentheses; never LaTeX or dollar-delimited math. Include all values and units required to solve calculations. Return only valid JSON in this exact shape: {"questions":[{"question":"...","options":{"A":"...","B":"...","C":"...","D":"..."},"answer":"A","explanation":"..."}]}. Return exactly the requested number of distinct questions, each with exactly four plausible options and one correct answer. For calculations, make the correct option match the worked explanation, which must show the formula, substitution, arithmetic and final answer. Independently verify every answer before returning. Do not include Markdown or text outside the JSON.';
        $validator = fn (string $text): array => $this->validateGeneratedPractice($text, $count);

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => "Create {$count} original quiz questions on: {$topic}. Mix recall, understanding, and application questions where appropriate."],
        ], 'student_quiz', 'learner_topic', [], $validator, 0, ['maxOutputTokens' => min(16000, max(4096, $count * 550))]);
    }

    public function recommendCourseSubjects(User $user, string $exam, string $course, array $catalogueSubjects, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, a careful study-planning tutor. Suggest subjects that are useful to study for the learner’s chosen course and examination. This is general study guidance, never an admission or official subject requirement. Do not imply that your list guarantees eligibility. Consider the exam level and course, explain each subject in one short learner-friendly sentence, and prioritize the most relevant subjects. Prefer the supplied catalogue subjects when relevant, but include important subjects outside the catalogue if useful. Return only valid JSON in this exact shape: {"subjects":[{"name":"Biology","priority":"main focus","reason":"..."}],"study_note":"..."}. Return 3 to 8 distinct subjects. Each priority must be "main focus" or "supporting". Do not include Markdown or text outside the JSON.';
        $content = "Examination: {$exam}\nCourse the learner wants to study: {$course}\nSubjects currently listed in ExamPilot's catalogue: ".($catalogueSubjects === [] ? 'None listed' : implode(', ', $catalogueSubjects));
        $validator = fn (string $text): array => $this->validateCourseSubjectOutput($text);

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $content],
        ], 'course_subject_planner', 'learner_topic', [], $validator);
    }

    /** @param list<string> $subjects */
    public function generateStudyGuide(User $user, string $exam, array $subjects, string $idempotencyKey): array
    {
        $systemPrompt = 'You are ExamPilot, a careful secondary-school examination study tutor. Create concise, useful revision notes for every requested subject at an appropriate level for the named exam. Do not claim to know or predict the actual questions. Areas of concentration are broad topics students should review, not predictions or official syllabus claims. Return only valid JSON in this exact shape: {"guides":[{"subject":"Biology","summary":"...","key_points":["..."],"areas_of_concentration":["..."]}]}. Return exactly one guide for each supplied subject, preserving its name. Each summary should be 2 to 4 clear sentences. Give 4 to 6 concise key points and 4 to 6 broad areas to review for each subject. Do not include Markdown or text outside the JSON.';
        $content = "Examination: {$exam}\nCreate a guide for each of these selected subjects: ".implode(', ', $subjects);
        $validator = fn (string $text): array => $this->validateStudyGuideOutput($text, $subjects);

        return $this->generate($user, $idempotencyKey, [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $content],
        ], 'generate_study_guide', 'learner_topic', [], $validator);
    }

    /** @param list<string> $expectedSubjects @return array{guides: list<array{subject:string,summary:string,key_points:list<string>,areas_of_concentration:list<string>}>} */
    private function validateStudyGuideOutput(string $text, array $expectedSubjects): array
    {
        try {
            $data = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new AiTutorProviderException('The tutor returned the study guide in an invalid format. Please try again.', 'invalid_response', $exception);
        }
        $rows = is_array($data) ? ($data['guides'] ?? null) : null;
        if (! is_array($rows) || count($rows) !== count($expectedSubjects)) {
            throw new AiTutorProviderException('The tutor returned an incomplete study guide. Please try again.', 'invalid_response');
        }
        $expected = array_fill_keys(array_map(fn ($name) => Str::lower(trim($name)), $expectedSubjects), true);
        $seen = [];
        $guides = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['subject'] ?? null) || ! is_string($row['summary'] ?? null)) {
                throw new AiTutorProviderException('The tutor returned an incomplete subject guide. Please try again.', 'invalid_response');
            }
            $subject = trim($row['subject']);
            $fingerprint = Str::lower($subject);
            $summary = trim($row['summary']);
            if (! isset($expected[$fingerprint]) || isset($seen[$fingerprint]) || $summary === '' || mb_strlen($summary) > 1200) {
                throw new AiTutorProviderException('The tutor returned an invalid subject guide. Please try again.', 'invalid_response');
            }
            $lists = [];
            foreach (['key_points', 'areas_of_concentration'] as $field) {
                $items = $row[$field] ?? null;
                if (! is_array($items) || count($items) < 3 || count($items) > 8) {
                    throw new AiTutorProviderException('The tutor returned incomplete study notes. Please try again.', 'invalid_response');
                }
                foreach ($items as $item) {
                    if (! is_string($item) || trim($item) === '' || mb_strlen(trim($item)) > 280) {
                        throw new AiTutorProviderException('The tutor returned invalid study notes. Please try again.', 'invalid_response');
                    }
                }
                $lists[$field] = array_values(array_map('trim', $items));
            }
            $seen[$fingerprint] = true;
            $guides[] = ['subject' => $subject, 'summary' => $summary, ...$lists];
        }
        return ['guides' => $guides];
    }

    /** @return array{subjects: list<array{name: string, priority: string, reason: string}>, study_note: string} */
    private function validateCourseSubjectOutput(string $text): array
    {
        try {
            $data = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new AiTutorProviderException('The tutor returned subject suggestions in an invalid format. Please try again.', 'invalid_response', $exception);
        }
        $rows = is_array($data) ? ($data['subjects'] ?? null) : null;
        $noteValue = is_array($data) ? ($data['study_note'] ?? null) : null;
        $note = is_string($noteValue) ? trim($noteValue) : '';
        if (! is_array($rows) || count($rows) < 3 || count($rows) > 8 || $note === '' || mb_strlen($note) > 500) {
            throw new AiTutorProviderException('The tutor returned incomplete subject suggestions. Please try again.', 'invalid_response');
        }

        $subjects = [];
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null) || ! is_string($row['priority'] ?? null) || ! is_string($row['reason'] ?? null)) {
                throw new AiTutorProviderException('The tutor returned an incomplete subject suggestion. Please try again.', 'invalid_response');
            }
            $name = trim($row['name']);
            $priority = Str::lower(trim($row['priority']));
            $reason = trim($row['reason']);
            $fingerprint = Str::lower(preg_replace('/\s+/', ' ', $name) ?? $name);
            if ($name === '' || mb_strlen($name) > 80 || $reason === '' || mb_strlen($reason) > 350
                || ! in_array($priority, ['main focus', 'supporting'], true) || isset($seen[$fingerprint])) {
                throw new AiTutorProviderException('The tutor returned invalid subject suggestions. Please try again.', 'invalid_response');
            }
            $seen[$fingerprint] = true;
            $subjects[] = ['name' => $name, 'priority' => $priority, 'reason' => $reason];
        }

        return ['subjects' => $subjects, 'study_note' => $note];
    }

    /** @return list<array{question: string, options: array{A: string, B: string, C: string, D: string}, answer: string, explanation: string}> */
    private function validateGeneratedPractice(string $text, int $expectedCount): array
    {
        try {
            $data = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new AiTutorProviderException('The tutor returned practice questions in an invalid format. Please try again.', 'invalid_response', $exception);
        }
        $rows = is_array($data) ? ($data['questions'] ?? null) : null;
        if (! is_array($rows) || count($rows) !== $expectedCount) {
            throw new AiTutorProviderException('The tutor did not return the requested number of practice questions. Please try again.', 'invalid_response');
        }

        $validated = [];
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row)
                || ! is_string($row['question'] ?? null)
                || ! is_array($row['options'] ?? null)
                || ! is_string($row['answer'] ?? null)
                || ! is_string($row['explanation'] ?? null)) {
                throw new AiTutorProviderException('The tutor returned an incomplete practice question. Please try again.', 'invalid_response');
            }
            $question = $this->plainTextForPractice($row['question']);
            $explanation = $this->plainTextForPractice($row['explanation']);
            $options = [];
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                if (! is_string($row['options'][$letter] ?? null) || trim($row['options'][$letter]) === '') {
                    throw new AiTutorProviderException('The tutor returned incomplete answer choices. Please try again.', 'invalid_response');
                }
                $options[$letter] = $this->plainTextForPractice($row['options'][$letter]);
            }
            $answer = Str::upper(trim($row['answer']));
            $fingerprint = Str::lower(preg_replace('/\s+/', ' ', $question) ?? $question);
            if ($question === '' || mb_strlen($question) > 1500 || mb_strlen($explanation) > 2000
                || ! in_array($answer, ['A', 'B', 'C', 'D'], true) || isset($seen[$fingerprint])) {
                throw new AiTutorProviderException('The tutor returned invalid or duplicate practice questions. Please try again.', 'invalid_response');
            }
            $seen[$fingerprint] = true;
            $validated[] = ['question' => $question, 'options' => $options, 'answer' => $answer, 'explanation' => $explanation];
        }

        return $validated;
    }

    private function plainTextForPractice(string $text): string
    {
        $text = str_replace(['\\(', '\\)', '\\[', '\\]', '$$'], '', $text);
        $text = str_replace(['\\times', '\\cdot', '\\div', '\\minus', '\\le', '\\ge', '\\neq', '\\approx', '\\pi', '\\,', '\\;', '\\ '], ['*', '*', '/', '-', '<=', '>=', '!=', '~=', 'pi', '', '', ''], $text);
        $text = preg_replace_callback('/\\\\frac\{([^{}]+)\}\{([^{}]+)\}/', fn (array $match) => '('.$match[1].' / '.$match[2].')', $text) ?? $text;
        $text = preg_replace_callback('/\\\\sqrt\{([^{}]+)\}/', fn (array $match) => 'square root of '.$match[1], $text) ?? $text;
        $text = str_replace(['\\left', '\\right', '$', '{', '}'], '', $text);

        return trim(preg_replace('/[ \t]+/', ' ', $text) ?? $text);
    }

    /** @param list<array{role: string, content: string}> $messages */
    private function generate(
        User $user,
        string $idempotencyKey,
        array $messages,
        string $task = 'topic_tutor',
        string $contentKind = 'learner_topic',
        array $metadata = [],
        ?Closure $validateOutput = null,
        ?int $creditCostOverride = null,
        array $providerOptions = [],
    ): array
    {
        $creditCost = $creditCostOverride ?? (int) config('ai.topic_credit_cost', 1);
        $request = $this->requests->start($user, $task, $idempotencyKey, $creditCost, ['content_kind' => $contentKind, ...$metadata]);
        if ($request->status !== 'running') {
            throw ValidationException::withMessages(['message' => 'This tutor request was already processed. Send a new message to continue.']);
        }

        try {
            $result = $this->cleanTutorFormatting($this->providers->current()->generate(new AiGenerationInput($task, $messages, $providerOptions)));
            $validatedOutput = $validateOutput ? $validateOutput($result->text) : null;
            $request->forceFill(['input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens])->save();
            $this->credits->settle($request, $creditCost);

            return ['request' => $request->fresh(), 'result' => $result, 'validated_output' => $validatedOutput];
        } catch (AiTutorProviderException $exception) {
            $this->credits->release($request, $exception->category);
            throw $exception;
        } catch (\Throwable $exception) {
            $this->credits->release($request, 'internal_error');
            throw $exception;
        }
    }

    private function cleanTutorFormatting(AiGenerationResult $result): AiGenerationResult
    {
        $text = str_replace(["\r\n", "\r"], "\n", $result->text);
        $text = preg_replace('/^\s{0,3}#{1,6}\s*/m', '', $text) ?? $text;
        $text = preg_replace('/^\s*(?:-{3,}|_{3,}|\*{3,})\s*$/m', '', $text) ?? $text;
        $text = preg_replace('/^\s*```[a-zA-Z0-9_-]*\s*$/m', '', $text) ?? $text;
        $text = str_replace(['**', '__', '~~', '`'], '', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return new AiGenerationResult(
            text: trim($text),
            provider: $result->provider,
            model: $result->model,
            inputTokens: $result->inputTokens,
            outputTokens: $result->outputTokens,
            estimatedCostMicros: $result->estimatedCostMicros,
            usageMetadata: $result->usageMetadata,
        );
    }
}
