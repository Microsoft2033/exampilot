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

/** Seed an original JAMB English Language draft batch for editorial review. */
final class ExamPilotJambEnglishDraftSeeder extends Seeder
{
    public function run(): void
    {
        $exam = ExamBody::query()->where('code', 'JAMB')->firstOrFail()->exams()->where('code', 'UTME')->firstOrFail();
        $subject = $exam->subjects()->where('slug', 'english-language')->firstOrFail();
        $examSubject = ExamSubject::query()->where('exam_id', $exam->id)->where('subject_id', $subject->id)->firstOrFail();
        $source = ContentSource::query()->firstOrCreate(['name' => 'ExamPilot AI-Generated Original Practice Drafts'], [
            'source_type' => 'original',
            'rights_status' => 'pending_review',
            'rights_holder' => 'ExamPilot',
            'license_reference' => 'Original AI-generated practice drafts; editorial and rights review required.',
            'permitted_uses' => [],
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
                    'source_reference' => 'ExamPilot AI-generated original practice draft | JAMB UTME English Language',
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

        $this->command?->info("Added {$created} AI-generated JAMB English Language drafts for review. No drafts were published.");
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function questions(): array
    {
        return [
            ['stem'=>'Choose the word that correctly completes the sentence: Neither of the candidates ___ submitted the form.', 'options'=>['A'=>'have','B'=>'has','C'=>'were','D'=>'are'], 'answer'=>'B', 'explanation'=>'“Neither” is singular in this construction and takes the singular verb “has.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the word nearest in meaning to “scarce”.', 'options'=>['A'=>'abundant','B'=>'rare','C'=>'ordinary','D'=>'visible'], 'answer'=>'B', 'explanation'=>'“Scarce” means insufficient or not commonly available; “rare” is the nearest option.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the word opposite in meaning to “expand”.', 'options'=>['A'=>'extend','B'=>'enlarge','C'=>'contract','D'=>'increase'], 'answer'=>'C', 'explanation'=>'“Contract” means to become smaller, the opposite of “expand.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct completion: If she studies consistently, she ___ the examination.', 'options'=>['A'=>'passed','B'=>'would passed','C'=>'will pass','D'=>'had pass'], 'answer'=>'C', 'explanation'=>'A real future condition uses the present simple in the if-clause and “will” plus the base verb in the main clause.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct preposition: Musa is interested ___ learning French.', 'options'=>['A'=>'on','B'=>'at','C'=>'in','D'=>'for'], 'answer'=>'C', 'explanation'=>'The standard collocation is “interested in” something or doing something.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct pronoun: ___ did the principal invite to speak?', 'options'=>['A'=>'Who','B'=>'Whom','C'=>'Whose','D'=>'Which’s'], 'answer'=>'B', 'explanation'=>'The pronoun is the object of “invite”; in formal standard English, the object form is “whom.”', 'difficulty'=>'medium'],
            ['stem'=>'Change to reported speech: Ada said, “I am ready.”', 'options'=>['A'=>'Ada said that I am ready.','B'=>'Ada said that she was ready.','C'=>'Ada says that she ready.','D'=>'Ada said that she is be ready.'], 'answer'=>'B', 'explanation'=>'With a past reporting verb, the first-person pronoun changes to “she” and the present form “am” usually backshifts to “was.”', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correctly punctuated sentence.', 'options'=>['A'=>'“We are leaving now,” Tunde said.','B'=>'“We are leaving now” Tunde said.','C'=>'We are leaving now, “Tunde said.”','D'=>'“We are leaving now; Tunde said.'], 'answer'=>'A', 'explanation'=>'The reporting clause follows the closing quotation, and a comma separates the quoted statement from “Tunde said.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct passive form: The committee approved the proposal.', 'options'=>['A'=>'The proposal approved the committee.','B'=>'The proposal was approved by the committee.','C'=>'The committee was approved by the proposal.','D'=>'The proposal is approving by the committee.'], 'answer'=>'B', 'explanation'=>'The object “the proposal” becomes the subject; the simple past passive is “was approved.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct expression: The laboratory needs ___ before the experiment begins.', 'options'=>['A'=>'an equipment','B'=>'many equipment','C'=>'some equipment','D'=>'equipments'], 'answer'=>'C', 'explanation'=>'“Equipment” is normally an uncountable noun in standard English, so “some equipment” is correct.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correct comparative form: This route is ___ than the one we used yesterday.', 'options'=>['A'=>'good','B'=>'best','C'=>'better','D'=>'more better'], 'answer'=>'C', 'explanation'=>'The comparative form of “good” is “better”; “more better” is non-standard.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct verb: Neither the teacher nor the students ___ absent today.', 'options'=>['A'=>'is','B'=>'are','C'=>'was','D'=>'has'], 'answer'=>'B', 'explanation'=>'With “neither…nor,” the verb commonly agrees with the nearer subject. “Students” is plural, so “are” is used.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correct question tag: You have finished the assignment, ___?', 'options'=>['A'=>'have you','B'=>'haven’t you','C'=>'do you','D'=>'didn’t you'], 'answer'=>'B', 'explanation'=>'A positive statement with the auxiliary “have” takes a negative tag using the same auxiliary: “haven’t you?”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the word nearest in meaning to “meticulous”.', 'options'=>['A'=>'careful','B'=>'careless','C'=>'hurried','D'=>'uncertain'], 'answer'=>'A', 'explanation'=>'“Meticulous” describes someone who pays close attention to detail; “careful” is the nearest option.', 'difficulty'=>'medium'],
            ['stem'=>'In the sentence “The match was called off because of the rain,” the phrase “called off” means', 'options'=>['A'=>'announced','B'=>'cancelled','C'=>'continued','D'=>'postponed briefly'], 'answer'=>'B', 'explanation'=>'“Call off” means to cancel an event or arrangement.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correctly spelt word.', 'options'=>['A'=>'accomodate','B'=>'acommodate','C'=>'accommodate','D'=>'accommmodate'], 'answer'=>'C', 'explanation'=>'The standard spelling is “accommodate,” with two c’s and two m’s.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct completion: If I had known about the meeting, I ___ you.', 'options'=>['A'=>'will call','B'=>'would call','C'=>'would have called','D'=>'called'], 'answer'=>'C', 'explanation'=>'This is a third conditional: “if” + past perfect, followed by “would have” + past participle.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the sentence in which “their” is correctly used.', 'options'=>['A'=>'Their going to arrive soon.','B'=>'The students submitted their assignments.','C'=>'The red bag is their’s.','D'=>'Their is a book on the desk.'], 'answer'=>'B', 'explanation'=>'“Their” is a possessive determiner; it correctly shows that the assignments belong to the students.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct form: Each of the players ___ given a numbered shirt.', 'options'=>['A'=>'were','B'=>'have been','C'=>'was','D'=>'are'], 'answer'=>'C', 'explanation'=>'“Each” is grammatically singular and takes a singular verb: “was given.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the word that best completes the sentence: The witness gave a ___ account of what happened, including every small detail.', 'options'=>['A'=>'vague','B'=>'comprehensive','C'=>'brief','D'=>'contradictory'], 'answer'=>'B', 'explanation'=>'“Comprehensive” means complete and thorough, which fits an account containing every relevant detail.', 'difficulty'=>'medium'],
        ];
    }
}
