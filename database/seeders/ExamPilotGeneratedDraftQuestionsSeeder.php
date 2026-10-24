<?php

namespace Database\Seeders;

use App\Models\ContentSource;
use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\Question;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionExplanation;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Seed a small, explicitly generated draft batch for editorial review. */
final class ExamPilotGeneratedDraftQuestionsSeeder extends Seeder
{
    public function run(): void
    {
        $exam = ExamBody::query()->where('code', 'JAMB')->firstOrFail()->exams()->where('code', 'UTME')->firstOrFail();
        $subject = $exam->subjects()->where('slug', 'mathematics')->firstOrFail();
        $examSubject = ExamSubject::query()->where('exam_id', $exam->id)->where('subject_id', $subject->id)->firstOrFail();
        $source = ContentSource::query()->updateOrCreate(['name' => 'ExamPilot AI-Generated Original Practice Drafts'], [
            'source_type' => 'original',
            'rights_status' => 'pending_review',
            'rights_holder' => 'ExamPilot',
            'license_reference' => 'Original AI-generated practice drafts; editorial and rights review required.',
            'permitted_uses' => [],
            'reviewed_by' => null,
            'reviewed_at' => null,
            'notes' => 'Generated original practice drafts. Not official past questions. Do not publish until an editor verifies content, answers, explanations, and usage rights.',
        ]);

        $created = 0;
        foreach ($this->questions() as $item) {
            $fingerprint = hash('sha256', mb_strtolower(trim($item['stem'])).'|'.json_encode($item['options']));
            if (QuestionVersion::query()->where('content_fingerprint', $fingerprint)->exists()) {
                continue;
            }

            DB::transaction(function () use ($item, $examSubject, $source, $fingerprint): void {
                $question = Question::query()->create([
                    'exam_subject_id' => $examSubject->id,
                    'question_type' => 'single_choice',
                    'difficulty' => $item['difficulty'],
                    'marks' => 1,
                    'status' => 'draft',
                ]);
                $version = QuestionVersion::query()->create([
                    'question_id' => $question->id,
                    'version_number' => 1,
                    'stem' => $item['stem'],
                    'answer_format' => 'single_choice',
                    'language_code' => 'en',
                    'source_id' => $source->id,
                    'source_reference' => 'ExamPilot AI-generated original practice draft | JAMB UTME Mathematics',
                    'content_fingerprint' => $fingerprint,
                    'change_summary' => 'AI-generated original practice draft; not copied from an official past paper; pending editorial review.',
                ]);

                foreach ($item['options'] as $key => $text) {
                    QuestionOption::query()->create([
                        'question_version_id' => $version->id,
                        'option_key' => $key,
                        'option_text' => $text,
                        'sort_order' => array_search($key, array_keys($item['options']), true) + 1,
                    ]);
                }
                QuestionAnswerKey::query()->create([
                    'question_version_id' => $version->id,
                    'answer_type' => 'option',
                    'answer_payload' => ['option' => $item['answer']],
                    'verification_status' => 'unverified',
                    'source_id' => $source->id,
                ]);
                QuestionExplanation::query()->create([
                    'question_version_id' => $version->id,
                    'body' => $item['explanation'],
                    'explanation_type' => 'editorial',
                    'verification_status' => 'unreviewed',
                    'source_id' => $source->id,
                ]);
                $question->forceFill(['current_version_id' => $version->id])->save();
            });
            $created++;
        }

        $this->command?->info("Added {$created} AI-generated JAMB Mathematics drafts for review. No drafts were published.");
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function questions(): array
    {
        return [
            ['stem'=>'Solve 5x − 7 = 18.', 'options'=>['A'=>'3','B'=>'4','C'=>'5','D'=>'6'], 'answer'=>'C', 'explanation'=>'Add 7 to both sides: 5x = 25. Divide by 5 to get x = 5.', 'difficulty'=>'easy'],
            ['stem'=>'A trader buys an item for ₦8,000 and sells it for ₦9,200. What is the percentage profit on the cost price?', 'options'=>['A'=>'12%','B'=>'15%','C'=>'18%','D'=>'20%'], 'answer'=>'B', 'explanation'=>'Profit = ₦9,200 − ₦8,000 = ₦1,200. Percentage profit = (1,200 ÷ 8,000) × 100 = 15%.', 'difficulty'=>'easy'],
            ['stem'=>'Simplify (3/4) ÷ (9/16).', 'options'=>['A'=>'1/3','B'=>'4/3','C'=>'3/4','D'=>'4/9'], 'answer'=>'B', 'explanation'=>'Divide by a fraction by multiplying by its reciprocal: (3/4) × (16/9) = 48/36 = 4/3.', 'difficulty'=>'medium'],
            ['stem'=>'The angles of a triangle are x°, 2x°, and 3x°. Find the largest angle.', 'options'=>['A'=>'60°','B'=>'75°','C'=>'90°','D'=>'120°'], 'answer'=>'C', 'explanation'=>'The angles sum to 180°, so 6x = 180 and x = 30. The largest angle is 3x = 90°.', 'difficulty'=>'easy'],
            ['stem'=>'Find the gradient of the line through (2, 3) and (6, 11).', 'options'=>['A'=>'1','B'=>'2','C'=>'3','D'=>'4'], 'answer'=>'B', 'explanation'=>'Gradient = (11 − 3) ÷ (6 − 2) = 8 ÷ 4 = 2.', 'difficulty'=>'easy'],
            ['stem'=>'If f(x) = 2x² − 3, find f(−2).', 'options'=>['A'=>'1','B'=>'5','C'=>'8','D'=>'11'], 'answer'=>'B', 'explanation'=>'Substitute x = −2: f(−2) = 2(4) − 3 = 5.', 'difficulty'=>'easy'],
            ['stem'=>'A fair six-sided die is rolled once. What is the probability of obtaining a prime number?', 'options'=>['A'=>'1/3','B'=>'1/2','C'=>'2/3','D'=>'5/6'], 'answer'=>'B', 'explanation'=>'The primes from 1 to 6 are 2, 3, and 5. Thus the probability is 3/6 = 1/2.', 'difficulty'=>'easy'],
            ['stem'=>'Solve simultaneously: x + y = 9 and x − y = 3.', 'options'=>['A'=>'x = 3, y = 6','B'=>'x = 6, y = 3','C'=>'x = 5, y = 4','D'=>'x = 4, y = 5'], 'answer'=>'B', 'explanation'=>'Adding the equations gives 2x = 12, so x = 6. Then y = 9 − 6 = 3.', 'difficulty'=>'medium'],
            ['stem'=>'A circle has radius 7 cm. Using π = 22/7, find its circumference.', 'options'=>['A'=>'22 cm','B'=>'44 cm','C'=>'77 cm','D'=>'154 cm'], 'answer'=>'B', 'explanation'=>'Circumference = 2πr = 2 × 22/7 × 7 = 44 cm.', 'difficulty'=>'easy'],
            ['stem'=>'Express 0.00056 in standard form.', 'options'=>['A'=>'5.6 × 10⁻⁵','B'=>'5.6 × 10⁻⁴','C'=>'56 × 10⁻⁴','D'=>'0.56 × 10⁻³'], 'answer'=>'B', 'explanation'=>'Move the decimal point four places to the right to get 5.6, so the power is 10⁻⁴.', 'difficulty'=>'medium'],
            ['stem'=>'The first term of an arithmetic progression is 4 and the common difference is 3. Find the 10th term.', 'options'=>['A'=>'27','B'=>'30','C'=>'31','D'=>'34'], 'answer'=>'C', 'explanation'=>'The nth term is a + (n − 1)d. Thus T₁₀ = 4 + 9(3) = 31.', 'difficulty'=>'medium'],
            ['stem'=>'A map uses a scale of 1:50,000. What actual distance is represented by 6 cm on the map?', 'options'=>['A'=>'0.3 km','B'=>'3 km','C'=>'30 km','D'=>'300 km'], 'answer'=>'B', 'explanation'=>'Actual distance = 6 × 50,000 cm = 300,000 cm = 3,000 m = 3 km.', 'difficulty'=>'medium'],
            ['stem'=>'Factorise x² − 9.', 'options'=>['A'=>'(x − 9)(x + 1)','B'=>'(x − 3)²','C'=>'(x − 3)(x + 3)','D'=>'(x − 1)(x + 9)'], 'answer'=>'C', 'explanation'=>'This is a difference of two squares: x² − 3² = (x − 3)(x + 3).', 'difficulty'=>'easy'],
            ['stem'=>'If sin θ = 3/5 for an acute angle θ, find cos θ.', 'options'=>['A'=>'2/5','B'=>'3/4','C'=>'4/5','D'=>'5/4'], 'answer'=>'C', 'explanation'=>'In a right triangle, opposite:hypotenuse = 3:5. The adjacent side is 4 by the 3-4-5 triangle, so cos θ = 4/5.', 'difficulty'=>'medium'],
            ['stem'=>'A number is chosen at random from 1 to 20 inclusive. What is the probability that it is a multiple of 4?', 'options'=>['A'=>'1/5','B'=>'1/4','C'=>'2/5','D'=>'1/2'], 'answer'=>'B', 'explanation'=>'The multiples are 4, 8, 12, 16, and 20: 5 outcomes out of 20, giving 5/20 = 1/4.', 'difficulty'=>'easy'],
            ['stem'=>'Find the median of 3, 8, 4, 10, and 5.', 'options'=>['A'=>'4','B'=>'5','C'=>'6','D'=>'8'], 'answer'=>'B', 'explanation'=>'In order the values are 3, 4, 5, 8, 10. The middle value is 5.', 'difficulty'=>'easy'],
        ];
    }
}
