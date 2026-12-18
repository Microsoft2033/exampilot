<?php

namespace App\Http\Controllers;

use App\Models\PracticeSession;
use App\Services\Practice\PracticeSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OfflinePracticeController
{
    public function csrfToken(): JsonResponse
    {
        return response()->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function download(Request $request, PracticeSession $session): JsonResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        $pack = $this->buildPack($session);

        return response()->json($pack)->header('Cache-Control', 'no-store, private');
    }

    public function sync(Request $request, PracticeSession $session, PracticeSessionService $practice): JsonResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        $data = $request->validate([
            'operation_id' => ['required', 'uuid'],
            'answers' => ['required', 'array', 'max:40'],
            'answers.*' => ['nullable', 'string', 'max:200'],
        ]);
        $answers = $data['answers'];
        ksort($answers, SORT_STRING);
        $payloadHash = hash('sha256', json_encode($answers, JSON_THROW_ON_ERROR));
        $userId = (int) $request->user()->id;

        $result = DB::transaction(function () use ($session, $practice, $data, $answers, $payloadHash, $userId): array {
            $lockedSession = PracticeSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedSession->user_id === $userId, 404);

            $existingOperation = DB::table('offline_sync_operations')
                ->where('user_id', $userId)
                ->where('practice_session_id', $lockedSession->id)
                ->where('operation_id', $data['operation_id'])
                ->lockForUpdate()
                ->first();

            if ($existingOperation !== null) {
                if (! hash_equals($existingOperation->payload_hash, $payloadHash)) {
                    return ['status' => 'conflict'];
                }

                return $this->syncResult($lockedSession, 'already_synced');
            }

            if ($lockedSession->status !== 'in_progress') {
                return ['status' => 'conflict'];
            }

            $questionIds = $lockedSession->questions()->pluck('id')->map(fn ($id): string => (string) $id)->all();
            if (array_diff(array_keys($answers), $questionIds) !== []) {
                throw ValidationException::withMessages(['answers' => 'The offline answers do not match this practice set.']);
            }

            $this->buildPack($lockedSession);
            $practice->submitOffline($lockedSession, $answers);

            DB::table('offline_sync_operations')->insert([
                'user_id' => $userId,
                'practice_session_id' => $lockedSession->id,
                'operation_id' => $data['operation_id'],
                'payload_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $this->syncResult($lockedSession->fresh(), 'synced');
        });

        $status = $result['status'] === 'conflict' ? 409 : 200;

        return response()->json($result, $status)->header('Cache-Control', 'no-store, private');
    }

    private function buildPack(PracticeSession $session): array
    {
        if ($session->status !== 'in_progress' || $session->started_at->lt(now()->subDays(14))) {
            throw ValidationException::withMessages(['session' => 'This practice set is no longer available for offline use.']);
        }

        $session->load(['questions.question', 'questions.version.source', 'questions.version.options', 'questions.version.answerKeys.source']);
        if ($session->questions->isEmpty() || $session->questions->count() !== (int) $session->question_count) {
            throw ValidationException::withMessages(['session' => 'This practice set is incomplete and cannot be saved for offline use.']);
        }

        $questions = [];
        foreach ($session->questions as $item) {
            $source = $item->version->source;
            $hasVerifiedAnswer = $item->version->answerKeys->contains(fn ($key): bool => $key->verification_status === 'verified'
                && ($key->source ?? $source)?->allows('answer_key'));
            if ($item->question->question_type !== 'single_choice'
                || $item->question->status !== 'published'
                || (int) $item->question->current_version_id !== (int) $item->question_version_id
                || ! $source?->allows('display')
                || ! $source?->allows('practice')
                || ! $source?->allows('offline')
                || ! $hasVerifiedAnswer
                || $item->version->options->isEmpty()) {
                throw ValidationException::withMessages(['session' => 'Every question in this set must have current offline-use rights and a verified answer before it can be saved.']);
            }

            $questions[] = [
                'id' => (int) $item->id,
                'version' => (int) $item->question_version_id,
                'position' => (int) $item->position,
                'stem' => $item->version->stem,
                'options' => $item->version->options->map(fn ($option): array => [
                    'key' => $option->option_key,
                    'text' => $option->option_text,
                ])->values()->all(),
            ];
        }

        return [
            'version' => 1,
            'sessionId' => (int) $session->id,
            'ownerId' => (int) $session->user_id,
            'downloadedAt' => now()->toISOString(),
            'expiresAt' => $session->started_at->copy()->addDays(14)->toISOString(),
            'questions' => $questions,
        ];
    }

    private function syncResult(PracticeSession $session, string $status): array
    {
        return [
            'status' => $status,
            'sessionUrl' => route('practice.sessions.show', $session),
            'correct' => $session->questions()->whereHas('response', fn ($query) => $query->where('is_correct', true))->count(),
            'total' => (int) $session->question_count,
        ];
    }
}
