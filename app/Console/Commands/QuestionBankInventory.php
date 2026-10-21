<?php

namespace App\Console\Commands;

use App\Models\ExamSubject;
use Illuminate\Console\Command;

final class QuestionBankInventory extends Command
{
    protected $signature = 'questions:inventory {--target=1000 : Published objective questions required for every active exam-subject pair}';

    protected $description = 'Show published objective and theory question counts for every active exam-subject pair';

    public function handle(): int
    {
        $target = max(1, (int) $this->option('target'));
        $pairs = ExamSubject::query()
            ->where('status', 'active')
            ->whereHas('exam', fn ($query) => $query->where('status', 'active'))
            ->whereHas('subject', fn ($query) => $query->where('status', 'active'))
            ->with(['exam.examBody', 'subject'])
            ->withCount([
                'questions as objective_count' => fn ($query) => $query->where('status', 'published')->where('question_type', 'single_choice'),
                'questions as theory_count' => fn ($query) => $query->where('status', 'published')->whereIn('question_type', ['theory', 'essay', 'short_answer', 'constructed_response']),
            ])
            ->orderBy('exam_id')->orderBy('subject_id')->get();

        if ($pairs->isEmpty()) {
            $this->warn('No active exam-subject pairs found. Seed the exam catalogue first.');

            return self::SUCCESS;
        }

        $this->table(
            ['Exam', 'Subject', 'Published objective', 'Objective remaining', 'Published theory'],
            $pairs->map(fn (ExamSubject $pair) => [
                $pair->exam->examBody->code.' '.$pair->exam->code,
                $pair->subject->name,
                $pair->objective_count,
                max(0, $target - $pair->objective_count),
                $pair->theory_count,
            ])->all(),
        );

        $this->line('Objective target: '.$target.' per active exam-subject pair. Theory counts are reported separately and have no target set yet.');

        return self::SUCCESS;
    }
}
