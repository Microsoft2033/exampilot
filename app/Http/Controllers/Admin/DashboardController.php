<?php

namespace App\Http\Controllers\Admin;

use App\Models\AiOcrUsage;
use App\Models\ContentSource;
use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\User;
use Illuminate\View\View;

final class DashboardController
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'userCount' => User::query()->count(),
            'questionCount' => Question::query()->count(),
            'reviewQuestionCount' => Question::query()->whereIn('status', ['draft', 'in_review'])->count(),
            'openReportCount' => QuestionReport::query()->whereIn('status', ['open', 'triaged'])->count(),
            'sourceReviewCount' => ContentSource::query()->where('rights_status', 'pending_review')->count(),
            'recentOcrUsage' => AiOcrUsage::query()->where('created_at', '>=', now()->subDays(7))->count(),
        ]);
    }
}
