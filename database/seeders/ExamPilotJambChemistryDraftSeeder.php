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

/** Seed an original JAMB Chemistry draft batch for editorial review. */
final class ExamPilotJambChemistryDraftSeeder extends Seeder
{
    public function run(): void
    {
        $exam = ExamBody::query()->where('code', 'JAMB')->firstOrFail()->exams()->where('code', 'UTME')->firstOrFail();
        $subject = $exam->subjects()->where('slug', 'chemistry')->firstOrFail();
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
                    'source_reference' => 'ExamPilot AI-generated original practice draft | JAMB UTME Chemistry',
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

        $this->command?->info("Added {$created} AI-generated JAMB Chemistry drafts for review. No drafts were published.");
    }

    /** @return list<array{stem:string,options:array<string,string>,answer:string,explanation:string,difficulty:string}> */
    private function questions(): array
    {
        return [
            ['stem'=>'The atomic number of an element is equal to the number of', 'options'=>['A'=>'neutrons in its nucleus','B'=>'protons in its nucleus','C'=>'protons plus neutrons','D'=>'electrons plus neutrons'], 'answer'=>'B', 'explanation'=>'The atomic number is defined as the number of protons in the nucleus of an atom.', 'difficulty'=>'easy'],
            ['stem'=>'Atoms of the same element with different numbers of neutrons are called', 'options'=>['A'=>'isotopes','B'=>'isobars','C'=>'ions','D'=>'allotropes'], 'answer'=>'A', 'explanation'=>'Isotopes have the same proton number but different numbers of neutrons.', 'difficulty'=>'easy'],
            ['stem'=>'What type of bonding holds sodium and chloride ions together in solid sodium chloride?', 'options'=>['A'=>'Metallic bonding','B'=>'Ionic bonding','C'=>'Non-polar covalent bonding','D'=>'Hydrogen bonding'], 'answer'=>'B', 'explanation'=>'Sodium transfers an electron to chlorine; electrostatic attraction between Na⁺ and Cl⁻ ions forms ionic bonding.', 'difficulty'=>'easy'],
            ['stem'=>'How many moles of water are present in 18 g of H₂O? (H = 1, O = 16)', 'options'=>['A'=>'0.5 mol','B'=>'1 mol','C'=>'2 mol','D'=>'18 mol'], 'answer'=>'B', 'explanation'=>'Molar mass of H₂O = 2(1) + 16 = 18 g mol⁻¹. Therefore, 18 g is 1 mol.', 'difficulty'=>'easy'],
            ['stem'=>'How many electrons are in the outer shell of a neutral atom of a Group 1 element (excluding hydrogen)?', 'options'=>['A'=>'1','B'=>'2','C'=>'7','D'=>'8'], 'answer'=>'A', 'explanation'=>'Group 1 elements have one electron in their outermost shell.', 'difficulty'=>'easy'],
            ['stem'=>'At 25 °C, an aqueous solution with pH 3 is', 'options'=>['A'=>'acidic','B'=>'neutral','C'=>'alkaline','D'=>'a pure element'], 'answer'=>'A', 'explanation'=>'At 25 °C, pH values below 7 are acidic; pH 7 is neutral and values above 7 are alkaline.', 'difficulty'=>'easy'],
            ['stem'=>'A catalyst increases the rate of a reaction mainly by', 'options'=>['A'=>'increasing the amount of product at equilibrium','B'=>'lowering the activation energy pathway','C'=>'being permanently consumed','D'=>'raising the energy of every reactant molecule'], 'answer'=>'B', 'explanation'=>'A catalyst provides an alternative reaction pathway with lower activation energy and is regenerated during the reaction.', 'difficulty'=>'medium'],
            ['stem'=>'For an exothermic reaction, the enthalpy change of the reacting system is generally', 'options'=>['A'=>'positive','B'=>'negative','C'=>'always zero','D'=>'undefined'], 'answer'=>'B', 'explanation'=>'An exothermic reaction releases heat to the surroundings, so the products have lower enthalpy than the reactants and ΔH is negative.', 'difficulty'=>'medium'],
            ['stem'=>'During electrolysis, oxidation takes place at the', 'options'=>['A'=>'anode','B'=>'cathode','C'=>'electrolyte surface only','D'=>'salt bridge'], 'answer'=>'A', 'explanation'=>'Oxidation is loss of electrons and occurs at the anode in both electrolytic and galvanic cell conventions.', 'difficulty'=>'medium'],
            ['stem'=>'A covalent bond is formed when atoms', 'options'=>['A'=>'share one or more pairs of electrons','B'=>'transfer protons between nuclei','C'=>'share neutrons','D'=>'lose all their electrons'], 'answer'=>'A', 'explanation'=>'Covalent bonding involves sharing electron pair(s) between atoms.', 'difficulty'=>'easy'],
            ['stem'=>'A compound contains 40.0% carbon, 6.7% hydrogen, and 53.3% oxygen by mass. What is its empirical formula? (C = 12, H = 1, O = 16)', 'options'=>['A'=>'CHO','B'=>'CH₂O','C'=>'C₂H₄O₂','D'=>'C₆H₁₂O₆'], 'answer'=>'B', 'explanation'=>'For 100 g: C = 40/12 ≈ 3.33 mol, H = 6.7 mol, O = 53.3/16 ≈ 3.33 mol. The simplest ratio is 1:2:1, giving CH₂O.', 'difficulty'=>'hard'],
            ['stem'=>'At constant temperature, if the pressure of a fixed mass of gas is doubled, its volume becomes', 'options'=>['A'=>'twice as large','B'=>'half as large','C'=>'four times as large','D'=>'unchanged'], 'answer'=>'B', 'explanation'=>'Boyle’s law states that pressure is inversely proportional to volume for a fixed mass of gas at constant temperature.', 'difficulty'=>'medium'],
            ['stem'=>'Which method is most suitable for separating a mixture of two miscible liquids with different boiling points?', 'options'=>['A'=>'Filtration','B'=>'Decantation','C'=>'Fractional distillation','D'=>'Magnetic separation'], 'answer'=>'C', 'explanation'=>'Fractional distillation separates miscible liquids according to differences in their boiling points.', 'difficulty'=>'easy'],
            ['stem'=>'An oxidizing agent in a redox reaction is the species that', 'options'=>['A'=>'loses electrons and is oxidized','B'=>'gains electrons and is reduced','C'=>'does not take part in electron transfer','D'=>'always supplies oxygen atoms'], 'answer'=>'B', 'explanation'=>'An oxidizing agent accepts electrons from another species and is itself reduced.', 'difficulty'=>'medium'],
            ['stem'=>'What is the oxidation number of carbon in methane, CH₄?', 'options'=>['A'=>'−4','B'=>'−1','C'=>'+1','D'=>'+4'], 'answer'=>'A', 'explanation'=>'Hydrogen is +1 when bonded to a non-metal. For neutral CH₄, x + 4(+1) = 0, so carbon x = −4.', 'difficulty'=>'medium'],
            ['stem'=>'What is the concentration of a solution containing 0.20 mol of solute in 500 cm³ of solution?', 'options'=>['A'=>'0.10 mol dm⁻³','B'=>'0.20 mol dm⁻³','C'=>'0.40 mol dm⁻³','D'=>'2.5 mol dm⁻³'], 'answer'=>'C', 'explanation'=>'500 cm³ = 0.500 dm³. Concentration = n/V = 0.20/0.500 = 0.40 mol dm⁻³.', 'difficulty'=>'medium'],
            ['stem'=>'Which metal is commonly used as the catalyst in the Haber process?', 'options'=>['A'=>'Copper','B'=>'Iron','C'=>'Zinc','D'=>'Aluminium'], 'answer'=>'B', 'explanation'=>'The Haber process for ammonia synthesis commonly uses an iron catalyst.', 'difficulty'=>'easy'],
            ['stem'=>'Which observation is expected when bromine water is shaken with an alkene?', 'options'=>['A'=>'It changes from orange-brown to colourless','B'=>'It changes from colourless to blue-black','C'=>'It produces a silver mirror','D'=>'It forms a permanent white precipitate'], 'answer'=>'A', 'explanation'=>'The carbon-carbon double bond in an alkene undergoes addition with bromine, decolourising bromine water.', 'difficulty'=>'medium'],
            ['stem'=>'According to 2H₂ + O₂ → 2H₂O, how many moles of oxygen are needed to react completely with 4 moles of hydrogen?', 'options'=>['A'=>'1 mol','B'=>'2 mol','C'=>'4 mol','D'=>'8 mol'], 'answer'=>'B', 'explanation'=>'The balanced equation gives a 2:1 mole ratio of hydrogen to oxygen. Four moles of H₂ require 2 moles of O₂.', 'difficulty'=>'easy'],
            ['stem'=>'How many moles of atoms are present in 1 mole of carbon dioxide molecules, CO₂?', 'options'=>['A'=>'1 mol','B'=>'2 mol','C'=>'3 mol','D'=>'6 mol'], 'answer'=>'C', 'explanation'=>'Each CO₂ molecule contains one carbon atom and two oxygen atoms, so 1 mole of molecules contains 3 moles of atoms.', 'difficulty'=>'easy'],
        ];
    }
}
