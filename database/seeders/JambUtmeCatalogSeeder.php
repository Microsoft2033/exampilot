<?php

namespace Database\Seeders;

use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\Subject;
use Illuminate\Database\Seeder;

class JambUtmeCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $body = ExamBody::updateOrCreate(
            ['code' => 'JAMB'],
            [
                'name' => 'Joint Admissions and Matriculation Board',
                'description' => 'Examination catalogue entry for learner preparation.',
                'website_url' => 'https://www.jamb.gov.ng',
                'status' => 'active',
            ],
        );

        $exam = $body->exams()->updateOrCreate(
            ['code' => 'UTME'],
            [
                'name' => 'Unified Tertiary Matriculation Examination',
                'level' => 'tertiary-entry',
                'description' => 'JAMB UTME preparation.',
                'status' => 'active',
            ],
        );

        foreach ([
            [
                'name' => 'English Language',
                'code' => 'ENG',
                'slug' => 'english-language',
                'description' => 'English Language practice for UTME preparation.',
            ],
            [
                'name' => 'Mathematics',
                'code' => 'MATH',
                'slug' => 'mathematics',
                'description' => 'Mathematics preparation catalogue entry for UTME learners.',
            ],
        ] as $attributes) {
            $subject = Subject::updateOrCreate(
                ['slug' => $attributes['slug']],
                [...$attributes, 'status' => 'active'],
            );

            ExamSubject::updateOrCreate(
                ['exam_id' => $exam->id, 'subject_id' => $subject->id],
                ['status' => 'active'],
            );
        }
    }
}
