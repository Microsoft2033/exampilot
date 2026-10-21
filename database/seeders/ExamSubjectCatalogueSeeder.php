<?php

namespace Database\Seeders;

use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Add the main selectable subjects used for original ExamPilot practice content. */
final class ExamSubjectCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $catalogue = [
            'JAMB' => [
                'UTME' => ['English Language', 'Mathematics', 'Biology', 'Chemistry', 'Physics', 'Agricultural Science', 'Commerce', 'Economics', 'Government', 'Christian Religious Studies', 'Islamic Studies', 'Literature-in-English', 'Geography', 'Accounting', 'Computer Studies', 'French', 'Arabic', 'Hausa', 'Igbo', 'Yoruba', 'Further Mathematics', 'Home Economics'],
            ],
            'WAEC' => [
                'WASSCE' => ['English Language', 'General Mathematics', 'Biology', 'Chemistry', 'Physics', 'Agricultural Science', 'Further Mathematics', 'Geography', 'Technical Drawing', 'Government', 'Christian Religious Studies', 'Islamic Studies', 'Nigerian Languages', 'French', 'Arabic', 'Visual Art', 'Music', 'Literature-in-English', 'Home Management', 'Catering Craft', 'Accounting', 'Commerce', 'Marketing', 'Economics', 'Civic Education', 'Computer Studies', 'Data Processing', 'Food and Nutrition'],
            ],
            'NECO' => [
                'SSCE' => ['English Language', 'Mathematics', 'Biology', 'Chemistry', 'Physics', 'Agricultural Science', 'Further Mathematics', 'Geography', 'Technical Drawing', 'Government', 'Civic Education', 'Christian Religious Studies', 'Islamic Studies', 'Literature-in-English', 'Commerce', 'Economics', 'Financial Accounting', 'Computer Studies', 'Data Processing', 'Home Economics', 'Food and Nutrition', 'French', 'Hausa', 'Igbo', 'Yoruba'],
            ],
            'NABTEB' => [
                'NBC' => ['English Language', 'Mathematics', 'Biology', 'Chemistry', 'Physics', 'Economics', 'Commerce', 'Financial Accounting', 'Office Practice', 'Computer Studies', 'Data Processing', 'Catering Craft', 'Fashion Design', 'Salesmanship'],
                'NTC' => ['English Language', 'Mathematics', 'Biology', 'Chemistry', 'Physics', 'Technical Drawing', 'Basic Electricity', 'Electronics Works', 'Building and Engineering Drawing', 'General Metal Work', 'General Wood Work', 'Plumbing and Pipe Fitting', 'Vehicle Body Building', 'Agricultural Equipment Mechanics', 'Computer Hardware and GSM Repairs'],
            ],
        ];

        foreach ($catalogue as $bodyCode => $exams) {
            $body = ExamBody::query()->where('code', $bodyCode)->first();
            if (! $body) {
                continue;
            }

            foreach ($exams as $examCode => $subjectNames) {
                $exam = $body->exams()->where('code', $examCode)->first();
                if (! $exam) {
                    continue;
                }

                foreach ($subjectNames as $name) {
                    $slug = Str::slug($name);
                    $subject = Subject::query()->firstOrCreate(
                        ['slug' => $slug],
                        ['name' => $name, 'code' => Str::upper(Str::limit(Str::slug($name, ''), 12, '')), 'description' => $name.' study and practice.', 'status' => 'active'],
                    );
                    if ($subject->status !== 'active') {
                        $subject->forceFill(['status' => 'active'])->save();
                    }
                    ExamSubject::query()->updateOrCreate(
                        ['exam_id' => $exam->id, 'subject_id' => $subject->id],
                        ['status' => 'active'],
                    );
                }
            }
        }

        $this->command?->info('Exam subject catalogue mappings are ready. Verify available subjects against each exam’s current registration guide before producing exam-specific batches.');
    }
}
