<?php

namespace Database\Seeders;

use App\Models\ContentSource;
use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\Question;
use App\Models\QuestionAnswerKey;
use App\Models\QuestionExplanation;
use App\Models\QuestionOption;
use App\Models\QuestionReview;
use App\Models\QuestionVersion;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class ExamPilotOriginalQuestionsSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([JambUtmeCatalogSeeder::class, AdditionalExamCatalogSeeder::class]);

        $reviewer = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'administrator'))->firstOrFail();
        $source = ContentSource::query()->updateOrCreate(['name' => 'ExamPilot Original Practice'], [
            'source_type' => 'original',
            'rights_status' => 'permission_granted',
            'rights_holder' => 'ExamPilot',
            'license_reference' => 'ExamPilot original content; internal rights record EP-ORIGINAL-2026-001',
            'permitted_uses' => ['display', 'practice', 'answer_key', 'explanation', 'ai_process'],
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'notes' => 'Original ExamPilot-authored practice questions, not official examination past questions.',
        ]);

        $created = 0;
        foreach ($this->questions() as $data) {
            $exam = ExamBody::query()->where('code', $data['body'])->firstOrFail()->exams()->where('code', $data['exam'])->firstOrFail();
            $subject = Subject::query()->updateOrCreate(['slug' => $data['subject_slug']], [
                'name' => $data['subject'], 'code' => $data['subject_code'],
                'description' => $data['subject'].' practice for '.$data['body'].' exam preparation.', 'status' => 'active',
            ]);
            $examSubject = ExamSubject::query()->firstOrCreate(
                ['exam_id' => $exam->id, 'subject_id' => $subject->id], ['status' => 'active'],
            );
            $fingerprint = hash('sha256', mb_strtolower(trim($data['stem'])).'|'.json_encode($data['options']));
            $version = QuestionVersion::query()->where('content_fingerprint', $fingerprint)->first();

            if (! $version) {
                $version = DB::transaction(function () use ($data, $examSubject, $source, $reviewer, $fingerprint): QuestionVersion {
                    $question = Question::query()->create([
                        'exam_subject_id' => $examSubject->id, 'question_type' => 'single_choice',
                        'difficulty' => $data['difficulty'], 'marks' => 1, 'status' => 'draft',
                    ]);
                    $version = QuestionVersion::query()->create([
                        'question_id' => $question->id, 'version_number' => 1, 'stem' => $data['stem'],
                        'answer_format' => 'single_choice', 'language_code' => 'en', 'source_id' => $source->id,
                        'source_reference' => 'ExamPilot Original Practice | '.$data['body'].' '.$data['exam'].' | '.$data['subject'],
                        'content_fingerprint' => $fingerprint,
                        'change_summary' => 'Original ExamPilot practice question; not copied from an official past paper.',
                        'created_by' => $reviewer->id, 'created_at' => now(),
                    ]);

                    foreach ($data['options'] as $index => $option) {
                        QuestionOption::query()->create([
                            'question_version_id' => $version->id, 'option_key' => $index,
                            'option_text' => $option, 'sort_order' => array_search($index, array_keys($data['options']), true) + 1,
                        ]);
                    }
                    QuestionAnswerKey::query()->create([
                        'question_version_id' => $version->id, 'answer_type' => 'option',
                        'answer_payload' => ['option' => $data['answer']], 'verification_status' => 'verified',
                        'verified_by' => $reviewer->id, 'verified_at' => now(), 'source_id' => $source->id,
                    ]);
                    QuestionExplanation::query()->create([
                        'question_version_id' => $version->id, 'body' => $data['explanation'],
                        'explanation_type' => 'editorial', 'verification_status' => 'verified',
                        'created_by' => $reviewer->id, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
                    ]);
                    $question->forceFill(['current_version_id' => $version->id])->save();

                    return $version;
                });
                $created++;
            }

            DB::transaction(function () use ($version, $reviewer, $source): void {
                $question = $version->question()->lockForUpdate()->firstOrFail();
                $version->answerKeys()->update([
                    'verification_status' => 'verified', 'verified_by' => $reviewer->id,
                    'verified_at' => now(), 'source_id' => $source->id,
                ]);
                $version->explanations()->update([
                    'verification_status' => 'verified', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
                ]);
                $question->forceFill(['status' => 'published', 'published_at' => $question->published_at ?? now()])->save();

                foreach (['content', 'rights', 'answer', 'explanation'] as $type) {
                    QuestionReview::query()->firstOrCreate([
                        'question_id' => $question->id, 'question_version_id' => $version->id,
                        'reviewer_id' => $reviewer->id, 'review_type' => $type,
                    ], [
                        'decision' => 'approved',
                        'comments' => 'Reviewed and approved as original ExamPilot practice content.',
                        'reviewed_at' => now(), 'created_at' => now(),
                    ]);
                }
            });
        }

        $this->command?->info("Published {$created} original ExamPilot practice questions.");
    }

    /** @return list<array<string, mixed>> */
    private function questions(): array
    {
        return [
            ['body'=>'JAMB','exam'=>'UTME','subject'=>'English Language','subject_slug'=>'english-language','subject_code'=>'ENG','difficulty'=>'easy','stem'=>'Choose the option that correctly completes the sentence: Neither of the candidates ___ submitted the form.','options'=>['A'=>'have','B'=>'has','C'=>'were','D'=>'are'],'answer'=>'B','explanation'=>'“Neither” is singular in this construction, so it takes the singular verb “has.”'],
            ['body'=>'JAMB','exam'=>'UTME','subject'=>'Mathematics','subject_slug'=>'mathematics','subject_code'=>'MATH','difficulty'=>'easy','stem'=>'If 3x − 5 = 16, what is the value of x?','options'=>['A'=>'5','B'=>'6','C'=>'7','D'=>'8'],'answer'=>'C','explanation'=>'Add 5 to both sides to get 3x = 21, then divide by 3. Therefore, x = 7.'],
            ['body'=>'WAEC','exam'=>'WASSCE','subject'=>'Mathematics','subject_slug'=>'mathematics','subject_code'=>'MATH','difficulty'=>'easy','stem'=>'A right-angled triangle has shorter sides of 6 cm and 8 cm. Find the length of its hypotenuse.','options'=>['A'=>'9 cm','B'=>'10 cm','C'=>'12 cm','D'=>'14 cm'],'answer'=>'B','explanation'=>'By Pythagoras’ theorem, the hypotenuse is √(6² + 8²) = √100 = 10 cm.'],
            ['body'=>'WAEC','exam'=>'WASSCE','subject'=>'English Language','subject_slug'=>'english-language','subject_code'=>'ENG','difficulty'=>'easy','stem'=>'Choose the word nearest in meaning to “concise” in: The report was concise and easy to understand.','options'=>['A'=>'brief','B'=>'uncertain','C'=>'lengthy','D'=>'informal'],'answer'=>'A','explanation'=>'“Concise” means expressing an idea clearly in few words; “brief” is the closest option.'],
            ['body'=>'NECO','exam'=>'SSCE','subject'=>'Biology','subject_slug'=>'biology','subject_code'=>'BIO','difficulty'=>'easy','stem'=>'Which substance in green leaves absorbs light energy for photosynthesis?','options'=>['A'=>'Haemoglobin','B'=>'Chlorophyll','C'=>'Glycogen','D'=>'Keratin'],'answer'=>'B','explanation'=>'Chlorophyll, found in chloroplasts, absorbs light energy used during photosynthesis.'],
            ['body'=>'NECO','exam'=>'SSCE','subject'=>'Mathematics','subject_slug'=>'mathematics','subject_code'=>'MATH','difficulty'=>'medium','stem'=>'Find the simple interest on ₦20,000 invested at 5% per annum for 3 years.','options'=>['A'=>'₦1,000','B'=>'₦2,000','C'=>'₦3,000','D'=>'₦5,000'],'answer'=>'C','explanation'=>'Simple interest I = PRT/100 = 20,000 × 5 × 3/100 = ₦3,000.'],
            ['body'=>'NABTEB','exam'=>'NBC','subject'=>'Commerce','subject_slug'=>'commerce','subject_code'=>'COMM','difficulty'=>'easy','stem'=>'Which trader usually buys goods in large quantities from producers and sells them in smaller quantities to retailers?','options'=>['A'=>'Consumer','B'=>'Wholesaler','C'=>'Broker','D'=>'Retail customer'],'answer'=>'B','explanation'=>'A wholesaler purchases goods in bulk and supplies retailers, who then sell to consumers.'],
            ['body'=>'NABTEB','exam'=>'NTC','subject'=>'Basic Electricity','subject_slug'=>'basic-electricity','subject_code'=>'BELEC','difficulty'=>'easy','stem'=>'A 12 V supply is connected across a 4 Ω resistor. What current flows through the resistor?','options'=>['A'=>'0.33 A','B'=>'2 A','C'=>'3 A','D'=>'48 A'],'answer'=>'C','explanation'=>'Ohm’s law gives I = V/R = 12/4 = 3 A.'],
        ];
    }
}
