<?php

namespace App\Http\Controllers;

use App\Models\ExamBody;
use Illuminate\View\View;

class LandingController
{
    public function __invoke(): View
    {
        $catalogue = ExamBody::query()
            ->where('status', 'active')
            ->with(['exams' => fn ($query) => $query->where('status', 'active')])
            ->get()
            ->keyBy('code');

        $examOptions = collect([
            [
                'code' => 'JAMB',
                'name' => 'JAMB UTME',
                'full_name' => 'Unified Tertiary Matriculation Examination',
                'description' => 'Prepare for entry into universities, polytechnics, and colleges of education.',
                'icon' => 'JU',
                'tone' => 'blue',
                'exam_code' => 'UTME',
            ],
            [
                'code' => 'WAEC',
                'name' => 'WAEC SSCE',
                'full_name' => 'West African Senior School Certificate Examination',
                'description' => 'Build confidence across the subjects in your senior school certificate exams.',
                'icon' => 'W',
                'tone' => 'green',
                'exam_code' => 'SSCE',
            ],
            [
                'code' => 'NECO',
                'name' => 'NECO SSCE',
                'full_name' => 'National Examinations Council Senior School Certificate Examination',
                'description' => 'Revise core subjects and get ready for your NECO senior school exams.',
                'icon' => 'N',
                'tone' => 'purple',
                'exam_code' => 'SSCE',
            ],
            [
                'code' => 'NABTEB',
                'name' => 'NABTEB',
                'full_name' => 'National Business and Technical Examinations Board',
                'description' => 'Prepare for business, technical, and vocational examinations.',
                'icon' => 'N',
                'tone' => 'orange',
                'exam_code' => 'NBC',
            ],
        ])->map(function (array $exam) use ($catalogue): array {
            $body = $catalogue->get($exam['code']);
            $isAvailable = $body?->exams->contains('code', $exam['exam_code']) ?? false;

            return [
                ...$exam,
                'available' => $isAvailable,
                'url' => $isAvailable
                    ? route('exams.show', ['examBody' => $exam['code'], 'examCode' => $exam['exam_code']])
                    : route('exams.index').'#'.$exam['code'],
            ];
        });

        return view('welcome', compact('examOptions'));
    }
}
