<?php

namespace Database\Seeders;

use App\Models\ExamBody;
use Illuminate\Database\Seeder;

class AdditionalExamCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalogue = [
            [
                'body' => ['code' => 'WAEC', 'name' => 'West African Examinations Council', 'website_url' => 'https://www.waecnigeria.org'],
                'exams' => [
                    ['code' => 'WASSCE', 'name' => 'West African Senior School Certificate Examination', 'description' => 'General study guidance for WAEC senior school candidates.'],
                ],
            ],
            [
                'body' => ['code' => 'NECO', 'name' => 'National Examinations Council', 'website_url' => 'https://neco.gov.ng'],
                'exams' => [
                    ['code' => 'SSCE', 'name' => 'Senior School Certificate Examination', 'description' => 'General study guidance for NECO senior school candidates.'],
                ],
            ],
            [
                'body' => ['code' => 'NABTEB', 'name' => 'National Business and Technical Examinations Board', 'website_url' => 'https://nabteb.gov.ng'],
                'exams' => [
                    ['code' => 'NBC', 'name' => 'National Business Certificate', 'description' => 'General study guidance for NABTEB business candidates.'],
                    ['code' => 'NTC', 'name' => 'National Technical Certificate', 'description' => 'General study guidance for NABTEB technical candidates.'],
                ],
            ],
        ];

        foreach ($catalogue as $entry) {
            $body = ExamBody::query()->updateOrCreate(
                ['code' => $entry['body']['code']],
                [...$entry['body'], 'description' => 'Examination catalogue entry for learner study guidance.', 'status' => 'active'],
            );

            foreach ($entry['exams'] as $exam) {
                $body->exams()->updateOrCreate(
                    ['code' => $exam['code']],
                    [...$exam, 'level' => 'senior-secondary', 'status' => 'active'],
                );
            }
        }
    }
}
