<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamBody;
use App\Models\ExamSubject;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_browse_catalogue_and_exam_details(): void
    {
        $body = ExamBody::query()->create([
            'code' => 'JAMB',
            'name' => 'Joint Admissions and Matriculation Board',
            'status' => 'active',
        ]);
        $exam = Exam::query()->create([
            'exam_body_id' => $body->id,
            'code' => 'UTME',
            'name' => 'Unified Tertiary Matriculation Examination',
            'status' => 'active',
        ]);

        $this->get(route('exams.index'))
            ->assertOk()
            ->assertSeeText('Examination catalogue')
            ->assertSeeText('JAMB');

        $this->get(route('exams.show', ['examBody' => $body->code, 'examCode' => $exam->code]))
            ->assertOk()
            ->assertSeeText($exam->name)
            ->assertSeeText('No subjects listed yet');
    }

    public function test_exam_subject_page_shows_a_clear_practice_setup_form(): void
    {
        $body = ExamBody::query()->create([
            'code' => 'WAEC',
            'name' => 'West African Examinations Council',
            'status' => 'active',
        ]);
        $exam = Exam::query()->create([
            'exam_body_id' => $body->id,
            'code' => 'WASSCE',
            'name' => 'West African Senior School Certificate Examination',
            'status' => 'active',
        ]);
        $subject = Subject::query()->create([
            'name' => 'Mathematics',
            'code' => 'MATH',
            'slug' => 'mathematics',
            'description' => 'Mathematics practice.',
            'status' => 'active',
        ]);
        ExamSubject::query()->create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'status' => 'active',
        ]);

        $this->get(route('exams.show', ['examBody' => $body->code, 'examCode' => $exam->code]))
            ->assertOk()
            ->assertSee('class="catalogue-practice-form"', false)
            ->assertSee('Question type')
            ->assertSee('Number of questions')
            ->assertSee('name="question_count"', false)
            ->assertSee('Start practice')
            ->assertSee('Build a practice set');
    }
}
