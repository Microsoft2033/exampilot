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

/** Seed original WAEC/WASSCE practice drafts for editorial review. */
final class ExamPilotWassceDraftSeeder extends Seeder
{
    private ContentSource $source;

    public function run(): void
    {
        $this->source = ContentSource::query()->firstOrCreate(['name' => 'ExamPilot AI-Generated Original Practice Drafts'], [
            'source_type' => 'original',
            'rights_status' => 'pending_review',
            'rights_holder' => 'ExamPilot',
            'license_reference' => 'Original AI-generated practice drafts; editorial and rights review required.',
            'permitted_uses' => [],
            'notes' => 'Generated original practice drafts. Not official past questions. Do not publish until an editor verifies content, answers, explanations, and usage rights.',
        ]);

        $exam = ExamBody::query()->where('code', 'WAEC')->firstOrFail()->exams()->where('code', 'WASSCE')->firstOrFail();
        $batches = [
            'english-language' => ['English Language', $this->english()],
            'general-mathematics' => ['General Mathematics', $this->mathematics()],
            'biology' => ['Biology', $this->biology()],
            'chemistry' => ['Chemistry', $this->chemistry()],
            'physics' => ['Physics', $this->physics()],
        ];

        $total = 0;
        $refreshedTotal = 0;
        foreach ($batches as $slug => [$subjectName, $items]) {
            $subject = $exam->subjects()->where('slug', $slug)->firstOrFail();
            $examSubject = ExamSubject::query()->where('exam_id', $exam->id)->where('subject_id', $subject->id)->firstOrFail();
            $created = 0;
            $refreshed = 0;
            foreach ($items as $item) {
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
                DB::transaction(function () use ($examSubject, $item, $fingerprint, $subjectName): void {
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
                        'source_id' => $this->source->id,
                        'source_reference' => 'ExamPilot AI-generated original practice draft | WAEC WASSCE '.$subjectName,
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
                        'source_id' => $this->source->id,
                    ]);
                    QuestionExplanation::query()->create([
                        'question_version_id' => $version->id,
                        'body' => $item['explanation'],
                        'explanation_type' => 'editorial',
                        'verification_status' => 'unreviewed',
                        'source_id' => $this->source->id,
                    ]);
                    $question->forceFill(['current_version_id' => $version->id])->save();
                });
                $created++;
            }
            $total += $created;
            $refreshedTotal += $refreshed;
            $this->command?->line("{$subjectName}: added {$created}; refreshed {$refreshed} unreviewed drafts.");
        }

        $this->command?->info("Added {$total} and refreshed {$refreshedTotal} WAEC/WASSCE drafts. None were published.");
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function english(): array
    {
        return [
            ['stem'=>'Choose the correct completion: The players, together with their coach, ___ arriving shortly.', 'options'=>['A'=>'is','B'=>'are','C'=>'was','D'=>'has'], 'answer'=>'B', 'explanation'=>'The main subject “players” is plural; “together with their coach” does not change its number.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the word nearest in meaning to “reluctant”.', 'options'=>['A'=>'unwilling','B'=>'eager','C'=>'careless','D'=>'confident'], 'answer'=>'A', 'explanation'=>'“Reluctant” means unwilling or hesitant to do something.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the word opposite in meaning to “generous”.', 'options'=>['A'=>'kind','B'=>'charitable','C'=>'stingy','D'=>'helpful'], 'answer'=>'C', 'explanation'=>'“Stingy” means unwilling to give or spend, the opposite of generous.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct preposition: The new policy will take effect ___ Monday.', 'options'=>['A'=>'in','B'=>'on','C'=>'at','D'=>'by'], 'answer'=>'B', 'explanation'=>'“On” is used with a specific day of the week.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct verb: The news ___ encouraging.', 'options'=>['A'=>'are','B'=>'were','C'=>'is','D'=>'have'], 'answer'=>'C', 'explanation'=>'“News” is an uncountable singular noun and takes a singular verb.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correctly spelt word.', 'options'=>['A'=>'priviledge','B'=>'privilege','C'=>'privelege','D'=>'privillage'], 'answer'=>'B', 'explanation'=>'The standard spelling is “privilege.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct completion: By the time we arrived, the film ___.', 'options'=>['A'=>'starts','B'=>'has started','C'=>'had started','D'=>'will start'], 'answer'=>'C', 'explanation'=>'The film started before another past event, so the past perfect “had started” is appropriate.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correct question tag: Let us begin the lesson, ___?', 'options'=>['A'=>'will we','B'=>'shall we','C'=>'do we','D'=>'aren’t we'], 'answer'=>'B', 'explanation'=>'The conventional question tag after “Let us” is “shall we?”', 'difficulty'=>'medium'],
            ['stem'=>'In the sentence “The explanation was brief but accurate,” the word “brief” means', 'options'=>['A'=>'short','B'=>'confusing','C'=>'incorrect','D'=>'formal'], 'answer'=>'A', 'explanation'=>'“Brief” means short in duration or length.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct expression: The committee is composed ___ seven members.', 'options'=>['A'=>'with','B'=>'from','C'=>'of','D'=>'by'], 'answer'=>'C', 'explanation'=>'The standard phrase is “composed of.”', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correctly punctuated sentence.', 'options'=>['A'=>'After the rain stopped, the children went outside.','B'=>'After, the rain stopped the children went outside.','C'=>'After the rain stopped the children, went outside.','D'=>'After the rain stopped; the children, went outside.'], 'answer'=>'A', 'explanation'=>'The introductory dependent clause is followed by a comma, and no comma separates the subject from its verb.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correct form: She would rather walk ___ wait for the bus.', 'options'=>['A'=>'than','B'=>'to','C'=>'from','D'=>'with'], 'answer'=>'A', 'explanation'=>'The standard comparison is “would rather … than …”.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the word nearest in meaning to “diligent”.', 'options'=>['A'=>'hard-working','B'=>'untidy','C'=>'impatient','D'=>'doubtful'], 'answer'=>'A', 'explanation'=>'A diligent person works carefully and persistently; “hard-working” is nearest in meaning.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct completion: Neither the books nor the notebook ___ on the table.', 'options'=>['A'=>'are','B'=>'were','C'=>'is','D'=>'have'], 'answer'=>'C', 'explanation'=>'With “neither … nor,” the verb agrees with the nearer subject. “Notebook” is singular, so “is” is used.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correct passive form: The workers are repairing the bridge.', 'options'=>['A'=>'The bridge repairs the workers.','B'=>'The bridge is being repaired by the workers.','C'=>'The bridge has repaired by the workers.','D'=>'The workers are being repaired by the bridge.'], 'answer'=>'B', 'explanation'=>'The present continuous passive is formed with “is being” plus the past participle “repaired.”', 'difficulty'=>'medium'],
            ['stem'=>'Choose the correct completion: If he ___ earlier, he would have caught the train.', 'options'=>['A'=>'leaves','B'=>'left','C'=>'had left','D'=>'has left'], 'answer'=>'C', 'explanation'=>'The third conditional uses “if” plus the past perfect: “If he had left … he would have caught …”.', 'difficulty'=>'medium'],
            ['stem'=>'Choose the word opposite in meaning to “temporary”.', 'options'=>['A'=>'brief','B'=>'permanent','C'=>'occasional','D'=>'uncertain'], 'answer'=>'B', 'explanation'=>'“Permanent” means lasting or intended to last indefinitely, opposite to temporary.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct pronoun: The person ___ owns this bicycle should collect it.', 'options'=>['A'=>'which','B'=>'whose','C'=>'who','D'=>'whom'], 'answer'=>'C', 'explanation'=>'“Who” is the subject of the verb “owns” and refers to a person.', 'difficulty'=>'easy'],
            ['stem'=>'Choose the correct completion: The principal congratulated the team ___ its success.', 'options'=>['A'=>'on','B'=>'with','C'=>'at','D'=>'by'], 'answer'=>'A', 'explanation'=>'The standard construction is “congratulate someone on something.”', 'difficulty'=>'easy'],
            ['stem'=>'In the sentence “The villagers put out the fire,” the phrase “put out” means', 'options'=>['A'=>'extinguished','B'=>'started','C'=>'observed','D'=>'spread'], 'answer'=>'A', 'explanation'=>'“Put out” means to extinguish a fire.', 'difficulty'=>'easy'],
        ];
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function mathematics(): array
    {
        return [
            ['stem'=>'Solve 3(2x − 1) = 15.', 'options'=>['A'=>'2','B'=>'3','C'=>'4','D'=>'6'], 'answer'=>'B', 'explanation'=>'Divide by 3 to get 2x − 1 = 5; hence 2x = 6 and x = 3.', 'difficulty'=>'easy'],
            ['stem'=>'A jacket marked ₦12,000 is sold at a 15% discount. What is the sale price?', 'options'=>['A'=>'₦9,800','B'=>'₦10,200','C'=>'₦10,800','D'=>'₦11,850'], 'answer'=>'B', 'explanation'=>'The discount is 0.15 × ₦12,000 = ₦1,800. Sale price = ₦12,000 − ₦1,800 = ₦10,200.', 'difficulty'=>'easy'],
            ['stem'=>'Express 0.375 as a fraction in its simplest form.', 'options'=>['A'=>'3/8','B'=>'5/8','C'=>'3/5','D'=>'7/20'], 'answer'=>'A', 'explanation'=>'0.375 = 375/1000. Dividing numerator and denominator by 125 gives 3/8.', 'difficulty'=>'easy'],
            ['stem'=>'The interior angles of a quadrilateral are 80°, 95°, 105°, and x°. Find x.', 'options'=>['A'=>'70°','B'=>'80°','C'=>'90°','D'=>'100°'], 'answer'=>'B', 'explanation'=>'The interior angles sum to 360°. Thus x = 360° − (80° + 95° + 105°) = 80°.', 'difficulty'=>'easy'],
            ['stem'=>'Find the equation of a straight line with gradient 3 and y-intercept −2.', 'options'=>['A'=>'y = 3x − 2','B'=>'y = −3x + 2','C'=>'y = 2x − 3','D'=>'y = 3x + 2'], 'answer'=>'A', 'explanation'=>'The slope-intercept form is y = mx + c. Substituting m = 3 and c = −2 gives y = 3x − 2.', 'difficulty'=>'easy'],
            ['stem'=>'If f(x) = x² + 2x, find f(3).', 'options'=>['A'=>'9','B'=>'12','C'=>'15','D'=>'18'], 'answer'=>'C', 'explanation'=>'f(3) = 3² + 2(3) = 9 + 6 = 15.', 'difficulty'=>'easy'],
            ['stem'=>'A bag contains 3 red and 5 blue balls. One ball is chosen at random. What is the probability it is red?', 'options'=>['A'=>'3/8','B'=>'5/8','C'=>'1/3','D'=>'3/5'], 'answer'=>'A', 'explanation'=>'There are 3 favourable outcomes among 8 equally likely balls, so the probability is 3/8.', 'difficulty'=>'easy'],
            ['stem'=>'Solve the simultaneous equations x + y = 11 and x − y = 5.', 'options'=>['A'=>'x = 3, y = 8','B'=>'x = 8, y = 3','C'=>'x = 6, y = 5','D'=>'x = 5, y = 6'], 'answer'=>'B', 'explanation'=>'Adding gives 2x = 16, so x = 8. Then y = 11 − 8 = 3.', 'difficulty'=>'medium'],
            ['stem'=>'Find the area of a circle of radius 7 cm. Use π = 22/7.', 'options'=>['A'=>'44 cm²','B'=>'77 cm²','C'=>'154 cm²','D'=>'308 cm²'], 'answer'=>'C', 'explanation'=>'Area = πr² = (22/7) × 7² = 154 cm².', 'difficulty'=>'easy'],
            ['stem'=>'Write 4,520,000 in standard form.', 'options'=>['A'=>'4.52 × 10⁵','B'=>'4.52 × 10⁶','C'=>'45.2 × 10⁶','D'=>'0.452 × 10⁷'], 'answer'=>'B', 'explanation'=>'Moving the decimal point six places left gives 4.52 × 10⁶.', 'difficulty'=>'easy'],
            ['stem'=>'Find the 8th term of the arithmetic sequence 5, 9, 13, 17, …', 'options'=>['A'=>'29','B'=>'31','C'=>'33','D'=>'37'], 'answer'=>'C', 'explanation'=>'The first term is 5 and the common difference is 4. T₈ = 5 + 7(4) = 33.', 'difficulty'=>'medium'],
            ['stem'=>'A scale drawing uses 1 cm to represent 4 m. What actual length is represented by 7.5 cm?', 'options'=>['A'=>'3 m','B'=>'11.5 m','C'=>'30 m','D'=>'300 m'], 'answer'=>'C', 'explanation'=>'Actual length = 7.5 × 4 = 30 m.', 'difficulty'=>'easy'],
            ['stem'=>'Factorise x² + 7x + 12.', 'options'=>['A'=>'(x + 2)(x + 6)','B'=>'(x + 3)(x + 4)','C'=>'(x − 3)(x − 4)','D'=>'(x + 1)(x + 12)'], 'answer'=>'B', 'explanation'=>'The numbers 3 and 4 multiply to 12 and add to 7, so x² + 7x + 12 = (x + 3)(x + 4).', 'difficulty'=>'medium'],
            ['stem'=>'If tan θ = 3/4 for an acute angle θ, find sin θ.', 'options'=>['A'=>'3/5','B'=>'4/5','C'=>'3/4','D'=>'5/3'], 'answer'=>'A', 'explanation'=>'Opposite:adjacent = 3:4, so the hypotenuse is 5 by Pythagoras. Therefore sin θ = 3/5.', 'difficulty'=>'medium'],
            ['stem'=>'A number is selected at random from 1 to 12 inclusive. What is the probability that it is a factor of 12?', 'options'=>['A'=>'1/4','B'=>'1/3','C'=>'1/2','D'=>'2/3'], 'answer'=>'C', 'explanation'=>'The factors are 1, 2, 3, 4, 6, and 12: 6 of the 12 numbers. Probability = 6/12 = 1/2.', 'difficulty'=>'easy'],
            ['stem'=>'Find the mean of 4, 6, 8, and 10.', 'options'=>['A'=>'6','B'=>'7','C'=>'8','D'=>'9'], 'answer'=>'B', 'explanation'=>'Mean = (4 + 6 + 8 + 10)/4 = 28/4 = 7.', 'difficulty'=>'easy'],
            ['stem'=>'Solve the inequality 2x + 1 < 9.', 'options'=>['A'=>'x < 4','B'=>'x > 4','C'=>'x < 5','D'=>'x > 5'], 'answer'=>'A', 'explanation'=>'Subtract 1 to get 2x < 8. Dividing by 2 gives x < 4.', 'difficulty'=>'easy'],
            ['stem'=>'What is the determinant of the matrix [[2, 1], [3, 4]]?', 'options'=>['A'=>'5','B'=>'8','C'=>'11','D'=>'14'], 'answer'=>'A', 'explanation'=>'For [[a,b],[c,d]], the determinant is ad − bc = (2)(4) − (1)(3) = 5.', 'difficulty'=>'medium'],
            ['stem'=>'A rectangular field measures 12 m by 7 m. Find its perimeter.', 'options'=>['A'=>'19 m','B'=>'38 m','C'=>'84 m','D'=>'168 m'], 'answer'=>'B', 'explanation'=>'Perimeter = 2(length + width) = 2(12 + 7) = 38 m.', 'difficulty'=>'easy'],
            ['stem'=>'If log₁₀ 1000 = x, find x.', 'options'=>['A'=>'2','B'=>'3','C'=>'10','D'=>'100'], 'answer'=>'B', 'explanation'=>'Since 10³ = 1000, log₁₀ 1000 = 3.', 'difficulty'=>'easy'],
        ];
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function biology(): array
    {
        return [
            ['stem'=>'Which cell structure controls most activities of a typical plant cell?', 'options'=>['A'=>'Cell wall','B'=>'Nucleus','C'=>'Vacuole','D'=>'Chloroplast'], 'answer'=>'B', 'explanation'=>'The nucleus contains genetic material and regulates many cell activities.', 'difficulty'=>'easy'],
            ['stem'=>'The movement of water vapour from plant leaves to the atmosphere is called', 'options'=>['A'=>'translocation','B'=>'transpiration','C'=>'germination','D'=>'fertilisation'], 'answer'=>'B', 'explanation'=>'Transpiration is the loss of water vapour from the aerial parts of a plant, especially through stomata.', 'difficulty'=>'easy'],
            ['stem'=>'Which raw material for photosynthesis is absorbed from the soil by plant roots?', 'options'=>['A'=>'Carbon dioxide','B'=>'Oxygen','C'=>'Water','D'=>'Chlorophyll'], 'answer'=>'C', 'explanation'=>'Roots absorb water from the soil; carbon dioxide enters leaves mainly through stomata.', 'difficulty'=>'easy'],
            ['stem'=>'A plant with genotype Bb is crossed with bb. If B is dominant, what proportion of offspring is expected to show the dominant trait?', 'options'=>['A'=>'0','B'=>'1/4','C'=>'1/2','D'=>'All'], 'answer'=>'C', 'explanation'=>'The Bb parent produces B and b gametes while bb produces only b. Half the offspring are Bb and show the dominant trait.', 'difficulty'=>'medium'],
            ['stem'=>'Which organism is a primary consumer in a simple grassland food chain?', 'options'=>['A'=>'Grass','B'=>'Grasshopper','C'=>'Lizard that eats grasshoppers','D'=>'Fungus decomposing a lizard'], 'answer'=>'B', 'explanation'=>'A primary consumer feeds directly on producers; a grasshopper can feed on grass.', 'difficulty'=>'easy'],
            ['stem'=>'Which blood vessels carry blood away from the heart?', 'options'=>['A'=>'Arteries','B'=>'Veins','C'=>'Capillaries only','D'=>'Lymph vessels'], 'answer'=>'A', 'explanation'=>'Arteries carry blood away from the heart; veins return blood toward it.', 'difficulty'=>'easy'],
            ['stem'=>'Which process produces two genetically similar daughter cells for growth and repair?', 'options'=>['A'=>'Meiosis','B'=>'Mitosis','C'=>'Fertilisation','D'=>'Mutation'], 'answer'=>'B', 'explanation'=>'Mitosis produces two daughter cells with the same chromosome number and, normally, the same genetic information as the parent cell.', 'difficulty'=>'easy'],
            ['stem'=>'The main function of guard cells is to', 'options'=>['A'=>'transport sugars through phloem','B'=>'control the opening and closing of stomata','C'=>'absorb mineral salts from soil','D'=>'produce pollen grains'], 'answer'=>'B', 'explanation'=>'Guard cells change shape to regulate the stomatal pore and thereby influence gas exchange and water loss.', 'difficulty'=>'easy'],
            ['stem'=>'Which part of the digestive system absorbs most digested nutrients into the blood?', 'options'=>['A'=>'Oesophagus','B'=>'Stomach','C'=>'Small intestine','D'=>'Large intestine'], 'answer'=>'C', 'explanation'=>'The small intestine has villi and microvilli that provide a large surface for nutrient absorption.', 'difficulty'=>'easy'],
            ['stem'=>'The relationship in which both organisms benefit is called', 'options'=>['A'=>'parasitism','B'=>'mutualism','C'=>'competition','D'=>'predation'], 'answer'=>'B', 'explanation'=>'Mutualism is an interaction in which both participating organisms benefit.', 'difficulty'=>'easy'],
            ['stem'=>'Which nutrient is mainly used by the body as a source of energy?', 'options'=>['A'=>'Carbohydrate','B'=>'Water','C'=>'Mineral salts','D'=>'Vitamins'], 'answer'=>'A', 'explanation'=>'Carbohydrates are a major energy source in the diet.', 'difficulty'=>'easy'],
            ['stem'=>'Which gas is released by green plants during photosynthesis?', 'options'=>['A'=>'Nitrogen','B'=>'Oxygen','C'=>'Carbon monoxide','D'=>'Methane'], 'answer'=>'B', 'explanation'=>'Oxygen is released when water molecules are split during the light-dependent reactions of photosynthesis.', 'difficulty'=>'easy'],
            ['stem'=>'A habitat is best described as', 'options'=>['A'=>'the role of an organism in a food web','B'=>'the place where an organism normally lives','C'=>'all the populations in a region','D'=>'the process of energy transfer'], 'answer'=>'B', 'explanation'=>'A habitat is the natural place or environment in which an organism lives.', 'difficulty'=>'easy'],
            ['stem'=>'Which structure in the human eye changes shape to focus on near and distant objects?', 'options'=>['A'=>'Retina','B'=>'Lens','C'=>'Cornea only','D'=>'Optic nerve'], 'answer'=>'B', 'explanation'=>'The lens changes curvature during accommodation to focus images on the retina.', 'difficulty'=>'medium'],
            ['stem'=>'Which type of reproduction usually involves one parent and no fusion of gametes?', 'options'=>['A'=>'Sexual reproduction','B'=>'Asexual reproduction','C'=>'Cross-pollination','D'=>'Double fertilisation'], 'answer'=>'B', 'explanation'=>'Asexual reproduction involves one parent and does not require fusion of gametes.', 'difficulty'=>'easy'],
            ['stem'=>'Which human organ produces insulin?', 'options'=>['A'=>'Liver','B'=>'Pancreas','C'=>'Kidney','D'=>'Lung'], 'answer'=>'B', 'explanation'=>'The pancreas produces insulin, which helps regulate blood glucose concentration.', 'difficulty'=>'easy'],
            ['stem'=>'Which organisms convert atmospheric nitrogen into compounds that plants can use?', 'options'=>['A'=>'Nitrogen-fixing bacteria','B'=>'Moulds only','C'=>'Earthworms','D'=>'Green plants during transpiration'], 'answer'=>'A', 'explanation'=>'Nitrogen-fixing bacteria convert atmospheric nitrogen into nitrogen compounds that can enter biological systems.', 'difficulty'=>'medium'],
            ['stem'=>'In humans, fertilisation normally occurs in the', 'options'=>['A'=>'uterus','B'=>'oviduct','C'=>'cervix','D'=>'vagina'], 'answer'=>'B', 'explanation'=>'The sperm and ovum usually meet and fuse in the oviduct (fallopian tube).', 'difficulty'=>'easy'],
            ['stem'=>'A characteristic that improves an organism’s chance of surviving and reproducing in its environment is an', 'options'=>['A'=>'adaptation','B'=>'extinction','C'=>'immigration','D'=>'inoculation'], 'answer'=>'A', 'explanation'=>'An adaptation is an inherited feature that can improve survival or reproductive success in a particular environment.', 'difficulty'=>'medium'],
            ['stem'=>'Which ecological pyramid is always upright when it represents energy at successive trophic levels?', 'options'=>['A'=>'Pyramid of numbers','B'=>'Pyramid of biomass','C'=>'Pyramid of energy','D'=>'Pyramid of population age'], 'answer'=>'C', 'explanation'=>'Energy decreases at each trophic transfer, so the energy pyramid is upright.', 'difficulty'=>'medium'],
        ];
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function chemistry(): array
    {
        return [
            ['stem'=>'Which indicator colour is expected when blue litmus paper is placed in dilute hydrochloric acid?', 'options'=>['A'=>'It turns red','B'=>'It turns green','C'=>'It remains blue in every case','D'=>'It turns black'], 'answer'=>'A', 'explanation'=>'Acids turn blue litmus paper red.', 'difficulty'=>'easy'],
            ['stem'=>'What is the formula of calcium oxide?', 'options'=>['A'=>'CaO','B'=>'Ca₂O','C'=>'CaO₂','D'=>'Ca₂O₃'], 'answer'=>'A', 'explanation'=>'Calcium forms Ca²⁺ and oxide is O²⁻, so they combine in a 1:1 ratio to form CaO.', 'difficulty'=>'easy'],
            ['stem'=>'Which gas is produced when dilute hydrochloric acid reacts with zinc?', 'options'=>['A'=>'Chlorine','B'=>'Hydrogen','C'=>'Oxygen','D'=>'Carbon dioxide'], 'answer'=>'B', 'explanation'=>'A reactive metal plus dilute hydrochloric acid produces a salt and hydrogen gas: Zn + 2HCl → ZnCl₂ + H₂.', 'difficulty'=>'easy'],
            ['stem'=>'What is the relative molecular mass of CO₂? (C = 12, O = 16)', 'options'=>['A'=>'28','B'=>'32','C'=>'44','D'=>'48'], 'answer'=>'C', 'explanation'=>'Mr(CO₂) = 12 + 2(16) = 44.', 'difficulty'=>'easy'],
            ['stem'=>'Which element is the most electronegative among the following?', 'options'=>['A'=>'Sodium','B'=>'Magnesium','C'=>'Chlorine','D'=>'Potassium'], 'answer'=>'C', 'explanation'=>'Chlorine is a halogen and is much more electronegative than the listed metals.', 'difficulty'=>'medium'],
            ['stem'=>'Which gas turns limewater milky?', 'options'=>['A'=>'Hydrogen','B'=>'Carbon dioxide','C'=>'Ammonia','D'=>'Oxygen'], 'answer'=>'B', 'explanation'=>'Carbon dioxide reacts with limewater to form insoluble calcium carbonate, making it appear milky.', 'difficulty'=>'easy'],
            ['stem'=>'A solution has a hydrogen-ion concentration of 1 × 10⁻² mol dm⁻³. What is its pH?', 'options'=>['A'=>'2','B'=>'7','C'=>'12','D'=>'14'], 'answer'=>'A', 'explanation'=>'pH = −log₁₀[H⁺] = −log₁₀(10⁻²) = 2.', 'difficulty'=>'medium'],
            ['stem'=>'Which process at the cathode involves the gain of electrons?', 'options'=>['A'=>'Oxidation','B'=>'Reduction','C'=>'Neutralisation','D'=>'Combustion'], 'answer'=>'B', 'explanation'=>'Reduction is gain of electrons; cations may be reduced at the cathode during electrolysis.', 'difficulty'=>'easy'],
            ['stem'=>'Which hydrocarbon belongs to the alkane homologous series?', 'options'=>['A'=>'C₂H₂','B'=>'C₂H₄','C'=>'C₂H₆','D'=>'C₆H₆'], 'answer'=>'C', 'explanation'=>'Alkanes have the general formula CₙH₂ₙ₊₂; for n = 2, the formula is C₂H₆.', 'difficulty'=>'easy'],
            ['stem'=>'Which method is suitable for obtaining pure water from seawater?', 'options'=>['A'=>'Filtration only','B'=>'Simple distillation','C'=>'Magnetic separation','D'=>'Sublimation'], 'answer'=>'B', 'explanation'=>'During simple distillation, water vaporises and is condensed, leaving most dissolved salts behind.', 'difficulty'=>'easy'],
            ['stem'=>'Which type of reaction occurs when an acid reacts with a base to form salt and water?', 'options'=>['A'=>'Neutralisation','B'=>'Cracking','C'=>'Polymerisation','D'=>'Addition'], 'answer'=>'A', 'explanation'=>'Acid-base neutralisation produces salt and water.', 'difficulty'=>'easy'],
            ['stem'=>'What is the oxidation number of sulfur in H₂SO₄?', 'options'=>['A'=>'−2','B'=>'+2','C'=>'+4','D'=>'+6'], 'answer'=>'D', 'explanation'=>'For neutral H₂SO₄: 2(+1) + S + 4(−2) = 0, so S = +6.', 'difficulty'=>'medium'],
            ['stem'=>'How many moles are present in 11 g of carbon dioxide? (C = 12, O = 16)', 'options'=>['A'=>'0.10 mol','B'=>'0.25 mol','C'=>'0.50 mol','D'=>'2.0 mol'], 'answer'=>'B', 'explanation'=>'Mr(CO₂) = 44. Amount = mass/Mr = 11/44 = 0.25 mol.', 'difficulty'=>'medium'],
            ['stem'=>'Which oxide is acidic?', 'options'=>['A'=>'Sodium oxide','B'=>'Magnesium oxide','C'=>'Sulfur dioxide','D'=>'Calcium oxide'], 'answer'=>'C', 'explanation'=>'Sulfur dioxide is a non-metal oxide that forms an acidic solution in water.', 'difficulty'=>'easy'],
            ['stem'=>'In the reaction N₂ + 3H₂ ⇌ 2NH₃, increasing pressure at constant temperature shifts equilibrium', 'options'=>['A'=>'toward nitrogen and hydrogen','B'=>'toward ammonia','C'=>'in neither direction because the gas moles are equal','D'=>'toward the side with more gas molecules'], 'answer'=>'B', 'explanation'=>'There are four moles of gas on the left and two on the right; increased pressure favours the side with fewer gas molecules.', 'difficulty'=>'medium'],
            ['stem'=>'Which metal is extracted from its ore by electrolysis because it is highly reactive?', 'options'=>['A'=>'Sodium','B'=>'Copper','C'=>'Silver','D'=>'Gold'], 'answer'=>'A', 'explanation'=>'Highly reactive metals such as sodium are extracted by electrolysis of their molten compounds.', 'difficulty'=>'medium'],
            ['stem'=>'What is the main product when ethene reacts with hydrogen in the presence of a suitable catalyst?', 'options'=>['A'=>'Ethanol','B'=>'Ethane','C'=>'Ethanoic acid','D'=>'Ethanal'], 'answer'=>'B', 'explanation'=>'Hydrogen adds across the carbon-carbon double bond in ethene, forming ethane.', 'difficulty'=>'easy'],
            ['stem'=>'Which particle has a relative charge of −1 and a very small mass compared with a proton?', 'options'=>['A'=>'Neutron','B'=>'Electron','C'=>'Alpha particle','D'=>'Proton'], 'answer'=>'B', 'explanation'=>'An electron carries a negative elementary charge and has much less mass than a proton.', 'difficulty'=>'easy'],
            ['stem'=>'What volume does 1 mole of an ideal gas occupy at standard temperature and pressure (0 °C and 1 atm), approximately?', 'options'=>['A'=>'2.24 dm³','B'=>'22.4 dm³','C'=>'24.0 dm³','D'=>'224 dm³'], 'answer'=>'B', 'explanation'=>'At 0 °C and 1 atm, the molar volume of an ideal gas is approximately 22.4 dm³ mol⁻¹.', 'difficulty'=>'medium'],
            ['stem'=>'Which substance is used to test for water by changing from white to blue?', 'options'=>['A'=>'Anhydrous copper(II) sulfate','B'=>'Limewater','C'=>'Bromine water','D'=>'Universal indicator'], 'answer'=>'A', 'explanation'=>'Anhydrous copper(II) sulfate is white and turns blue when it becomes hydrated by water.', 'difficulty'=>'easy'],
        ];
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function physics(): array
    {
        return [
            ['stem'=>'A car accelerates uniformly from rest to 20 m s⁻¹ in 5 s. What is its acceleration?', 'options'=>['A'=>'2 m s⁻²','B'=>'4 m s⁻²','C'=>'5 m s⁻²','D'=>'100 m s⁻²'], 'answer'=>'B', 'explanation'=>'a = (v − u)/t = (20 − 0)/5 = 4 m s⁻².', 'difficulty'=>'easy'],
            ['stem'=>'A force of 10 N moves an object 3 m in the direction of the force. How much work is done?', 'options'=>['A'=>'3 J','B'=>'13 J','C'=>'30 J','D'=>'300 J'], 'answer'=>'C', 'explanation'=>'Work done = force × distance in the direction of the force = 10 × 3 = 30 J.', 'difficulty'=>'easy'],
            ['stem'=>'A 2 kg object is raised vertically through 5 m. Take g = 10 m s⁻². What is its gain in gravitational potential energy?', 'options'=>['A'=>'10 J','B'=>'25 J','C'=>'100 J','D'=>'200 J'], 'answer'=>'C', 'explanation'=>'Gain in GPE = mgh = 2 × 10 × 5 = 100 J.', 'difficulty'=>'easy'],
            ['stem'=>'A 6 Ω resistor is connected to a 12 V battery. What is the current?', 'options'=>['A'=>'0.5 A','B'=>'2 A','C'=>'6 A','D'=>'72 A'], 'answer'=>'B', 'explanation'=>'I = V/R = 12/6 = 2 A.', 'difficulty'=>'easy'],
            ['stem'=>'Which instrument is connected in parallel to measure the potential difference across a component?', 'options'=>['A'=>'Ammeter','B'=>'Voltmeter','C'=>'Galvanometer in series only','D'=>'Fuse'], 'answer'=>'B', 'explanation'=>'A voltmeter measures potential difference and is connected in parallel across the component.', 'difficulty'=>'easy'],
            ['stem'=>'A wave completes 12 oscillations in 3 s. What is its frequency?', 'options'=>['A'=>'0.25 Hz','B'=>'4 Hz','C'=>'9 Hz','D'=>'36 Hz'], 'answer'=>'B', 'explanation'=>'Frequency = number of oscillations/time = 12/3 = 4 Hz.', 'difficulty'=>'easy'],
            ['stem'=>'Which form of heat transfer can occur through a vacuum?', 'options'=>['A'=>'Conduction','B'=>'Convection','C'=>'Radiation','D'=>'All three equally'], 'answer'=>'C', 'explanation'=>'Radiation transfers energy by electromagnetic waves and does not require a material medium.', 'difficulty'=>'easy'],
            ['stem'=>'A ray of light strikes a plane mirror at an angle of incidence of 35°. What is the angle of reflection?', 'options'=>['A'=>'25°','B'=>'35°','C'=>'55°','D'=>'70°'], 'answer'=>'B', 'explanation'=>'The law of reflection states that the angle of reflection equals the angle of incidence, measured from the normal.', 'difficulty'=>'easy'],
            ['stem'=>'A pressure of 2,000 Pa acts on an area of 0.5 m². What force is applied?', 'options'=>['A'=>'1,000 N','B'=>'2,000 N','C'=>'4,000 N','D'=>'10,000 N'], 'answer'=>'A', 'explanation'=>'Pressure = force/area, so force = pressure × area = 2,000 × 0.5 = 1,000 N.', 'difficulty'=>'medium'],
            ['stem'=>'A 4 μF capacitor is charged to 10 V. What charge does it store?', 'options'=>['A'=>'0.4 μC','B'=>'4 μC','C'=>'14 μC','D'=>'40 μC'], 'answer'=>'D', 'explanation'=>'Q = CV = 4 μF × 10 V = 40 μC.', 'difficulty'=>'medium'],
            ['stem'=>'A transformer has 500 turns in its primary coil and 100 turns in its secondary coil. If the primary voltage is 240 V, what is the secondary voltage for an ideal transformer?', 'options'=>['A'=>'24 V','B'=>'48 V','C'=>'120 V','D'=>'1,200 V'], 'answer'=>'B', 'explanation'=>'Vs/Vp = Ns/Np = 100/500. Thus Vs = 240 × 0.2 = 48 V.', 'difficulty'=>'medium'],
            ['stem'=>'Which lens is used to correct short-sightedness (myopia)?', 'options'=>['A'=>'Concave lens','B'=>'Convex lens','C'=>'Cylindrical lens only','D'=>'Plane glass'], 'answer'=>'A', 'explanation'=>'A concave (diverging) lens moves the image of distant objects back onto the retina for a short-sighted eye.', 'difficulty'=>'medium'],
            ['stem'=>'A 0.5 kg ball moves at 8 m s⁻¹. What is its momentum?', 'options'=>['A'=>'0.0625 kg m s⁻¹','B'=>'4 kg m s⁻¹','C'=>'8.5 kg m s⁻¹','D'=>'16 kg m s⁻¹'], 'answer'=>'B', 'explanation'=>'Momentum p = mv = 0.5 × 8 = 4 kg m s⁻¹.', 'difficulty'=>'easy'],
            ['stem'=>'A machine receives 500 J of energy and gives 350 J of useful output energy. What is its efficiency?', 'options'=>['A'=>'30%','B'=>'50%','C'=>'70%','D'=>'85%'], 'answer'=>'C', 'explanation'=>'Efficiency = (useful output/input) × 100 = (350/500) × 100 = 70%.', 'difficulty'=>'easy'],
            ['stem'=>'The time period of a wave is 0.02 s. What is its frequency?', 'options'=>['A'=>'0.02 Hz','B'=>'2 Hz','C'=>'20 Hz','D'=>'50 Hz'], 'answer'=>'D', 'explanation'=>'Frequency f = 1/T = 1/0.02 = 50 Hz.', 'difficulty'=>'medium'],
            ['stem'=>'Which property of a sound wave mainly determines how high or low a note is perceived?', 'options'=>['A'=>'Amplitude','B'=>'Frequency','C'=>'Speed only','D'=>'Intensity'], 'answer'=>'B', 'explanation'=>'Pitch is primarily determined by frequency: higher frequency is perceived as a higher pitch.', 'difficulty'=>'easy'],
            ['stem'=>'A radioactive sample has a half-life of 6 hours. What fraction remains after 18 hours?', 'options'=>['A'=>'1/2','B'=>'1/4','C'=>'1/8','D'=>'1/16'], 'answer'=>'C', 'explanation'=>'Eighteen hours is three half-lives, so the fraction remaining is (1/2)³ = 1/8.', 'difficulty'=>'medium'],
            ['stem'=>'A convex lens forms a real image when the object is placed', 'options'=>['A'=>'between the lens and its principal focus','B'=>'at the optical centre only','C'=>'beyond the principal focus','D'=>'behind the lens'], 'answer'=>'C', 'explanation'=>'For a converging convex lens, an object beyond the focal point forms a real image on the opposite side; an object inside the focal length forms a virtual image.', 'difficulty'=>'medium'],
            ['stem'=>'What is the net force on an object moving at constant velocity in a straight line?', 'options'=>['A'=>'Zero','B'=>'Equal to its weight','C'=>'Always increasing','D'=>'Equal to its momentum'], 'answer'=>'A', 'explanation'=>'Constant velocity means zero acceleration, so the resultant force is zero by Newton’s second law.', 'difficulty'=>'easy'],
            ['stem'=>'Which particles are emitted in ordinary beta-minus decay?', 'options'=>['A'=>'Electrons','B'=>'Protons','C'=>'Helium nuclei','D'=>'Neutrons only'], 'answer'=>'A', 'explanation'=>'In beta-minus decay, a neutron changes into a proton and an electron (and an antineutrino); the emitted beta particle is an electron.', 'difficulty'=>'medium'],
        ];
    }
}
