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

/** Seed an original JAMB Biology draft batch for editorial review. */
final class ExamPilotJambBiologyDraftSeeder extends Seeder
{
    public function run(): void
    {
        $exam = ExamBody::query()->where('code', 'JAMB')->firstOrFail()->exams()->where('code', 'UTME')->firstOrFail();
        $subject = $exam->subjects()->where('slug', 'biology')->firstOrFail();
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
                    'source_reference' => 'ExamPilot AI-generated original practice draft | JAMB UTME Biology',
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

        $this->command?->info("Added {$created} AI-generated JAMB Biology drafts for review. No drafts were published.");
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function questions(): array
    {
        return [
            ['stem'=>'Which organelle is the main site of aerobic respiration in a typical eukaryotic cell?', 'options'=>['A'=>'Ribosome','B'=>'Mitochondrion','C'=>'Golgi apparatus','D'=>'Vacuole'], 'answer'=>'B', 'explanation'=>'Mitochondria contain the machinery for most stages of aerobic respiration and ATP production.', 'difficulty'=>'easy'],
            ['stem'=>'Which plant tissue transports water and dissolved mineral salts from the roots?', 'options'=>['A'=>'Phloem','B'=>'Epidermis','C'=>'Xylem','D'=>'Cortex'], 'answer'=>'C', 'explanation'=>'Xylem conducts water and mineral ions from roots toward stems and leaves.', 'difficulty'=>'easy'],
            ['stem'=>'Which feature of alveoli most directly supports rapid gas exchange in the lungs?', 'options'=>['A'=>'Thick walls and small surface area','B'=>'Thin walls and a large surface area','C'=>'A waterproof outer layer','D'=>'A low blood supply'], 'answer'=>'B', 'explanation'=>'Alveoli provide a large surface area and a very thin exchange barrier, supporting diffusion of oxygen and carbon dioxide.', 'difficulty'=>'easy'],
            ['stem'=>'In a plant, tallness (T) is dominant to shortness (t). What proportion of offspring is expected to be tall from Tt × tt?', 'options'=>['A'=>'0','B'=>'1/4','C'=>'1/2','D'=>'1'], 'answer'=>'C', 'explanation'=>'The Tt parent produces T and t gametes; the tt parent produces only t. Half the offspring are Tt (tall) and half tt (short).', 'difficulty'=>'medium'],
            ['stem'=>'What is the main ecological role of decomposers such as many bacteria and fungi?', 'options'=>['A'=>'They make sunlight available to plants','B'=>'They return nutrients from dead matter to the environment','C'=>'They consume all producers in a habitat','D'=>'They prevent nutrient cycling'], 'answer'=>'B', 'explanation'=>'Decomposers break down dead organisms and wastes, releasing mineral nutrients that can be reused in ecosystems.', 'difficulty'=>'easy'],
            ['stem'=>'When light intensity is very low, which process in a green plant is most directly limited?', 'options'=>['A'=>'Photosynthesis','B'=>'Osmosis','C'=>'Transpiration pull only','D'=>'Seed dispersal'], 'answer'=>'A', 'explanation'=>'Light supplies energy for photosynthesis, so low light can limit its rate when light is the limiting factor.', 'difficulty'=>'easy'],
            ['stem'=>'Which component of red blood cells binds oxygen for transport?', 'options'=>['A'=>'Plasma','B'=>'Haemoglobin','C'=>'Platelets','D'=>'Fibrin'], 'answer'=>'B', 'explanation'=>'Haemoglobin reversibly binds oxygen in the lungs and releases it to tissues where oxygen is needed.', 'difficulty'=>'easy'],
            ['stem'=>'Osmosis is the net movement of water molecules through a selectively permeable membrane from a region of', 'options'=>['A'=>'lower water potential to higher water potential','B'=>'higher water potential to lower water potential','C'=>'higher solute concentration to lower solute concentration only','D'=>'higher pressure to lower pressure in every case'], 'answer'=>'B', 'explanation'=>'Osmosis is the net movement of water across a selectively permeable membrane down a water-potential gradient.', 'difficulty'=>'medium'],
            ['stem'=>'A population in ecology consists of organisms that', 'options'=>['A'=>'belong to different species in one habitat','B'=>'belong to the same species and live in a particular area','C'=>'occupy every habitat in a country','D'=>'perform the same role but are unrelated'], 'answer'=>'B', 'explanation'=>'A population is a group of individuals of the same species living in a defined area at a given time.', 'difficulty'=>'easy'],
            ['stem'=>'In a flower, which structure receives pollen grains during pollination?', 'options'=>['A'=>'Anther','B'=>'Stigma','C'=>'Ovary','D'=>'Filament'], 'answer'=>'B', 'explanation'=>'The stigma is the receptive surface of the carpel on which pollen lands during pollination.', 'difficulty'=>'easy'],
            ['stem'=>'What is the functional unit of the mammalian kidney?', 'options'=>['A'=>'Alveolus','B'=>'Neuron','C'=>'Nephron','D'=>'Villus'], 'answer'=>'C', 'explanation'=>'Each nephron filters blood and contributes to the formation and concentration of urine.', 'difficulty'=>'easy'],
            ['stem'=>'Which of the following is an abiotic factor in an ecosystem?', 'options'=>['A'=>'Predation','B'=>'Competition','C'=>'Temperature','D'=>'Parasitism'], 'answer'=>'C', 'explanation'=>'Temperature is a non-living physical condition; predation, competition, and parasitism are interactions among organisms.', 'difficulty'=>'easy'],
            ['stem'=>'How many chambers are present in the normal adult human heart?', 'options'=>['A'=>'Two','B'=>'Three','C'=>'Four','D'=>'Five'], 'answer'=>'C', 'explanation'=>'The human heart has two atria and two ventricles, making four chambers.', 'difficulty'=>'easy'],
            ['stem'=>'The tiny pores on the leaf surface that allow gas exchange are called', 'options'=>['A'=>'lenticels','B'=>'stomata','C'=>'root hairs','D'=>'hydathodes'], 'answer'=>'B', 'explanation'=>'Stomata are pores in the epidermis, usually controlled by guard cells, through which gases diffuse.', 'difficulty'=>'easy'],
            ['stem'=>'Which sequence correctly describes a simple reflex arc?', 'options'=>['A'=>'Effector → motor neuron → receptor → sensory neuron','B'=>'Receptor → sensory neuron → relay neuron → motor neuron → effector','C'=>'Sensory neuron → receptor → effector → relay neuron','D'=>'Receptor → motor neuron → sensory neuron → effector'], 'answer'=>'B', 'explanation'=>'A stimulus is detected by a receptor; the impulse travels along a sensory neuron, through the central nervous system (often via a relay neuron), then along a motor neuron to an effector.', 'difficulty'=>'medium'],
            ['stem'=>'Human height in a large population is usually an example of which type of variation?', 'options'=>['A'=>'Continuous variation','B'=>'Discontinuous variation','C'=>'Seasonal migration','D'=>'Artificial selection'], 'answer'=>'A', 'explanation'=>'Height can take many values across a range and is influenced by multiple genes and environmental factors, so it is continuous variation.', 'difficulty'=>'medium'],
            ['stem'=>'In parasitism, the parasite generally', 'options'=>['A'=>'benefits while the host is harmed','B'=>'is harmed while the host benefits','C'=>'and the host both benefit equally','D'=>'has no relationship with the host'], 'answer'=>'A', 'explanation'=>'Parasitism is an interaction in which the parasite benefits at the host’s expense.', 'difficulty'=>'easy'],
            ['stem'=>'What is the main digestive role of bile in the small intestine?', 'options'=>['A'=>'It digests starch into maltose','B'=>'It emulsifies fats into smaller droplets','C'=>'It converts proteins into amino acids','D'=>'It absorbs glucose into the blood'], 'answer'=>'B', 'explanation'=>'Bile salts emulsify large fat globules into smaller droplets, increasing the surface area available to lipase; bile is not a digestive enzyme.', 'difficulty'=>'medium'],
            ['stem'=>'What is the main chromosome-number outcome of meiosis in a diploid organism?', 'options'=>['A'=>'Four cells with the diploid number','B'=>'Two cells with the diploid number','C'=>'Four cells with half the diploid number','D'=>'One cell with twice the diploid number'], 'answer'=>'C', 'explanation'=>'Meiosis consists of two divisions and normally produces four haploid cells, each with half the chromosome number of the original diploid cell.', 'difficulty'=>'medium'],
            ['stem'=>'Which statement best describes a balanced diet?', 'options'=>['A'=>'It contains only protein and carbohydrate','B'=>'It supplies appropriate amounts of required nutrients and energy','C'=>'It excludes fats and minerals','D'=>'It contains the same amount of every nutrient'], 'answer'=>'B', 'explanation'=>'A balanced diet supplies the essential nutrients and energy in suitable proportions for an individual’s needs.', 'difficulty'=>'easy'],
        ];
    }
}
