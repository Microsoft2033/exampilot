<?php

namespace App\Services\Ai;

use App\Contracts\AiTutorProvider;
use App\Exceptions\AiTutorProviderException;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use Illuminate\Validation\ValidationException;

final class AiUsagePolicy
{
    public function __construct(
        private readonly AiTutorProviderRegistry $providers,
        private readonly EntitlementService $entitlements,
    ) {}

    public function assertMayStart(User $user, string $task): AiTutorProvider
    {
        if (! in_array($task, config('ai.tasks', []), true)) {
            throw ValidationException::withMessages(['task' => 'This AI tutor task is not available.']);
        }

        $isFreeStudentTask = in_array($task, config('ai.free_student_tasks', []), true);
        $requiredEntitlement = (string) config('ai.required_entitlement', 'ai.tutor');
        if (! $isFreeStudentTask && ! $this->entitlements->allows($user, $requiredEntitlement)) {
            throw ValidationException::withMessages(['ai' => 'An active AI tutor entitlement is required.']);
        }

        try {
            $provider = $this->providers->current();
        } catch (AiTutorProviderException $exception) {
            throw ValidationException::withMessages(['ai' => 'The AI tutor is not available right now.']);
        }

        $limits = config('ai.limits', []);
        $dayStart = now()->startOfDay();
        $userDailyLimit = (int) ($limits['requests_per_user_per_day'] ?? 0);
        $userPerMinuteLimit = (int) ($limits['requests_per_user_per_minute'] ?? 0);
        $concurrentLimit = (int) ($limits['concurrent_requests_per_user'] ?? 0);
        $platformDailyLimit = (int) ($limits['requests_per_day'] ?? 0);

        $userRequestsToday = AiRequest::query()->where('user_id', $user->id)->where('created_at', '>=', $dayStart)->count();
        if ($userDailyLimit < 1 || $userRequestsToday >= $userDailyLimit) {
            throw ValidationException::withMessages(['ai' => 'You have reached today’s AI tutor usage limit.']);
        }
        $taskDailyLimit = (int) ($limits['requests_per_task_per_user_per_day'] ?? 0);
        if ($taskDailyLimit < 1 || AiRequest::query()->where('user_id', $user->id)->where('task_type', $task)
            ->where('created_at', '>=', $dayStart)->count() >= $taskDailyLimit) {
            throw ValidationException::withMessages(['ai' => 'You have reached today’s limit for this AI tutor task.']);
        }
        if ($userPerMinuteLimit < 1 || AiRequest::query()->where('user_id', $user->id)->where('created_at', '>=', now()->subMinute())->count() >= $userPerMinuteLimit) {
            throw ValidationException::withMessages(['ai' => 'Please wait a moment before sending another AI tutor request.']);
        }
        if ($concurrentLimit < 1 || AiRequest::query()->where('user_id', $user->id)->whereIn('status', ['queued', 'running'])->count() >= $concurrentLimit) {
            throw ValidationException::withMessages(['ai' => 'You already have the maximum number of AI tutor requests in progress.']);
        }
        if ($platformDailyLimit < 1 || AiRequest::query()->where('created_at', '>=', $dayStart)->count() >= $platformDailyLimit) {
            throw ValidationException::withMessages(['ai' => 'The AI tutor has reached its daily service limit. Please try again tomorrow.']);
        }

        return $provider;
    }
}
