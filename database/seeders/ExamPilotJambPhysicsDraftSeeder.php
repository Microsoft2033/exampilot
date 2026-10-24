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

/** Seed an original JAMB Physics draft batch for editorial review. */
final class ExamPilotJambPhysicsDraftSeeder extends Seeder
{
    public function run(): void
    {
        $exam = ExamBody::query()->where('code', 'JAMB')->firstOrFail()->exams()->where('code', 'UTME')->firstOrFail();
        $subject = $exam->subjects()->where('slug', 'physics')->firstOrFail();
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
        $refreshed = 0;
        foreach ($this->questions() as $item) {
            $fingerprint = hash('sha256', mb_strtolower(trim($item['stem'])).'|'.json_encode($item['options']));
            $existingVersion = QuestionVersion::query()->where('content_fingerprint', $fingerprint)->first();
            if ($existingVersion) {
                if ($existingVersion->question->status === 'draft') {
                    $answerKey = $existingVersion->answerKeys()->where('verification_status', 'unverified')->first();
                    $answerKey?->forceFill(['answer_payload' => ['option' => $item['answer']]])->save();
                    $explanation = $existingVersion->explanations()->where('verification_status', 'unreviewed')->first();
                    $explanation?->forceFill(['body' => $item['explanation']])->save();
                    $refreshed++;
                }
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
                    'source_reference' => 'ExamPilot AI-generated original practice draft | JAMB UTME Physics',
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

        $this->command?->info("Added {$created} and refreshed {$refreshed} unreviewed AI-generated JAMB Physics drafts. No drafts were published.");
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function questions(): array
    {
        return [
            ['stem'=>'What is the SI unit of force?', 'options'=>['A'=>'Joule','B'=>'Newton','C'=>'Watt','D'=>'Pascal'], 'answer'=>'B', 'explanation'=>'Force is measured in newtons (N) in the SI system.', 'difficulty'=>'easy'],
            ['stem'=>'A 4 Ω resistor is connected across a 12 V supply. What current flows through it?', 'options'=>['A'=>'0.33 A','B'=>'3 A','C'=>'8 A','D'=>'48 A'], 'answer'=>'B', 'explanation'=>'Ohm’s law gives I = V/R = 12/4 = 3 A.', 'difficulty'=>'easy'],
            ['stem'=>'A cyclist travels 150 m in 30 s at constant speed. Find the speed.', 'options'=>['A'=>'3 m s⁻¹','B'=>'5 m s⁻¹','C'=>'30 m s⁻¹','D'=>'180 m s⁻¹'], 'answer'=>'B', 'explanation'=>'Speed = distance/time = 150/30 = 5 m s⁻¹.', 'difficulty'=>'easy'],
            ['stem'=>'A substance has mass 200 g and volume 50 cm³. What is its density?', 'options'=>['A'=>'0.25 g cm⁻³','B'=>'2.5 g cm⁻³','C'=>'4 g cm⁻³','D'=>'10 g cm⁻³'], 'answer'=>'C', 'explanation'=>'Density = mass/volume = 200/50 = 4 g cm⁻³.', 'difficulty'=>'easy'],
            ['stem'=>'Calculate the weight of a 5 kg object where g = 10 m s⁻².', 'options'=>['A'=>'0.5 N','B'=>'5 N','C'=>'50 N','D'=>'500 N'], 'answer'=>'C', 'explanation'=>'Weight W = mg = 5 × 10 = 50 N.', 'difficulty'=>'easy'],
            ['stem'=>'Which expression gives the kinetic energy of an object of mass m moving at speed v?', 'options'=>['A'=>'mv','B'=>'mv²','C'=>'½mv²','D'=>'2mv²'], 'answer'=>'C', 'explanation'=>'Kinetic energy is given by Eₖ = ½mv².', 'difficulty'=>'easy'],
            ['stem'=>'A machine transfers 600 J of energy in 20 s. What is its power?', 'options'=>['A'=>'12 W','B'=>'30 W','C'=>'580 W','D'=>'12,000 W'], 'answer'=>'B', 'explanation'=>'Power = energy transferred/time = 600/20 = 30 W.', 'difficulty'=>'easy'],
            ['stem'=>'Two resistors of 2 Ω and 3 Ω are connected in series. What is their total resistance?', 'options'=>['A'=>'1.2 Ω','B'=>'2.5 Ω','C'=>'5 Ω','D'=>'6 Ω'], 'answer'=>'C', 'explanation'=>'Resistances in series add: Rₜ = 2 + 3 = 5 Ω.', 'difficulty'=>'easy'],
            ['stem'=>'Resistors of 6 Ω and 3 Ω are connected in parallel. What is their equivalent resistance?', 'options'=>['A'=>'2 Ω','B'=>'3 Ω','C'=>'4.5 Ω','D'=>'9 Ω'], 'answer'=>'A', 'explanation'=>'1/Rₜ = 1/6 + 1/3 = 1/2, so Rₜ = 2 Ω.', 'difficulty'=>'medium'],
            ['stem'=>'A wave has frequency 4 Hz and wavelength 0.5 m. What is its speed?', 'options'=>['A'=>'0.125 m s⁻¹','B'=>'2 m s⁻¹','C'=>'4.5 m s⁻¹','D'=>'8 m s⁻¹'], 'answer'=>'B', 'explanation'=>'Wave speed v = fλ = 4 × 0.5 = 2 m s⁻¹.', 'difficulty'=>'easy'],
            ['stem'=>'What does a concave lens do to a parallel beam of light?', 'options'=>['A'=>'Converges it to a real focus','B'=>'Diverges it','C'=>'Reflects it back along the same path','D'=>'Splits it into a spectrum'], 'answer'=>'B', 'explanation'=>'A concave lens is a diverging lens: parallel incident rays spread out after refraction.', 'difficulty'=>'easy'],
            ['stem'=>'An object is placed in front of a plane mirror. The image is formed', 'options'=>['A'=>'at the same distance behind the mirror as the object is in front','B'=>'on the mirror surface','C'=>'twice as far behind the mirror','D'=>'only when the object is moving'], 'answer'=>'A', 'explanation'=>'A plane mirror forms a virtual image the same perpendicular distance behind the mirror as the object is in front.', 'difficulty'=>'easy'],
            ['stem'=>'How much heat is needed to raise the temperature of 2 kg of a substance with specific heat capacity 500 J kg⁻¹ K⁻¹ by 3 K?', 'options'=>['A'=>'300 J','B'=>'1,000 J','C'=>'3,000 J','D'=>'6,000 J'], 'answer'=>'C', 'explanation'=>'Q = mcΔT = 2 × 500 × 3 = 3,000 J.', 'difficulty'=>'medium'],
            ['stem'=>'Refraction occurs when light passes from one medium to another and its', 'options'=>['A'=>'frequency changes because its source changes','B'=>'speed changes, usually causing its direction to change','C'=>'energy is completely destroyed','D'=>'wavelength remains fixed while speed changes'], 'answer'=>'B', 'explanation'=>'A change in optical medium changes light’s speed; unless it enters along the normal, its direction also changes. Frequency remains constant at the boundary.', 'difficulty'=>'medium'],
            ['stem'=>'A 2 Ω resistor carries a current of 3 A. What electrical power is dissipated in it?', 'options'=>['A'=>'6 W','B'=>'9 W','C'=>'18 W','D'=>'27 W'], 'answer'=>'C', 'explanation'=>'P = I²R = 3² × 2 = 18 W.', 'difficulty'=>'medium'],
            ['stem'=>'What is the momentum of a 2 kg object moving at 3 m s⁻¹?', 'options'=>['A'=>'1.5 kg m s⁻¹','B'=>'5 kg m s⁻¹','C'=>'6 kg m s⁻¹','D'=>'18 kg m s⁻¹'], 'answer'=>'C', 'explanation'=>'Momentum p = mv = 2 × 3 = 6 kg m s⁻¹.', 'difficulty'=>'easy'],
            ['stem'=>'The period of a simple pendulum is the time taken for it to', 'options'=>['A'=>'move from one extreme to the other','B'=>'complete one full oscillation','C'=>'travel one metre','D'=>'reach its maximum speed'], 'answer'=>'B', 'explanation'=>'One period is the time for one complete oscillation, returning to the same position and direction of motion.', 'difficulty'=>'easy'],
            ['stem'=>'A force of 20 N acts normally on an area of 4 m². What pressure does it exert?', 'options'=>['A'=>'5 Pa','B'=>'16 Pa','C'=>'24 Pa','D'=>'80 Pa'], 'answer'=>'A', 'explanation'=>'Pressure = force/area = 20/4 = 5 Pa.', 'difficulty'=>'easy'],
            ['stem'=>'A transformer operates by electromagnetic induction and requires', 'options'=>['A'=>'a steady direct current only','B'=>'a changing current, usually alternating current','C'=>'a chemical electrolyte','D'=>'a permanent current with no changing magnetic field'], 'answer'=>'B', 'explanation'=>'A transformer needs changing magnetic flux, normally produced by alternating current in its primary coil.', 'difficulty'=>'medium'],
            ['stem'=>'Which statement expresses conservation of energy?', 'options'=>['A'=>'Energy can be created but not transferred','B'=>'Energy disappears when friction acts','C'=>'Energy changes form, but the total in a closed system remains constant','D'=>'Kinetic energy is always conserved in every collision'], 'answer'=>'C', 'explanation'=>'The conservation principle states that energy is not created or destroyed; it is transferred or transformed, with total energy conserved in a closed system.', 'difficulty'=>'medium'],
        ];
    }
}
