<?php

namespace App\Http\Controllers\Admin;

use App\Models\AuditLog;
use App\Support\AccountActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class AuditLogController
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $logs = $this->filteredLogs($filters)
            ->with('actor')
            ->orderByDesc('audit_logs.created_at')
            ->orderByDesc('audit_logs.id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'eventTypes' => AuditLog::query()->distinct()->orderBy('event_type')->pluck('event_type'),
        ]);
    }

    public function export(Request $request, AccountActivity $activity): StreamedResponse
    {
        $filters = $this->filters($request);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500', 'regex:/\S/'],
        ]);
        $logs = $this->filteredLogs($filters)
            ->with('actor')
            ->orderByDesc('audit_logs.created_at')
            ->orderByDesc('audit_logs.id')
            ->limit(1000)
            ->get();

        $activity->audit($request, 'audit_log.exported', $request->user(), AuditLog::class, null, [
            'reason' => trim($validated['reason']),
            'filters' => $filters,
            'row_count' => $logs->count(),
            'row_limit' => 1000,
        ]);

        return response()->streamDownload(function () use ($logs): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['created_at', 'event_type', 'actor_name', 'actor_email', 'subject_type', 'subject_id']);
            foreach ($logs as $log) {
                fputcsv($output, [
                    $this->csvCell($log->created_at?->toIso8601String()),
                    $this->csvCell($log->event_type),
                    $this->csvCell($log->actor?->name),
                    $this->csvCell($log->actor?->email),
                    $this->csvCell($log->subject_type ? class_basename($log->subject_type) : null),
                    $this->csvCell($log->subject_id === null ? null : (string) $log->subject_id),
                ]);
            }
            fclose($output);
        }, 'exampilot-audit-logs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{event: ?string, actor: ?string, from: ?string, to: ?string} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'event' => ['nullable', 'string', 'max:120'],
            'actor' => ['nullable', 'string', 'max:180'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
        ]);

        return [
            'event' => $validated['event'] ?? null,
            'actor' => $validated['actor'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];
    }

    /** @param array{event: ?string, actor: ?string, from: ?string, to: ?string} $filters */
    private function filteredLogs(array $filters): Builder
    {
        return AuditLog::query()
            ->when($filters['event'], fn (Builder $query, string $event) => $query->where('event_type', $event))
            ->when($filters['actor'], fn (Builder $query, string $actor) => $query->whereHas('actor', fn (Builder $users) => $users
                ->where('name', 'like', '%'.$actor.'%')
                ->orWhere('email', 'like', '%'.$actor.'%')))
            ->when($filters['from'], fn (Builder $query, string $date) => $query->where(
                'created_at', '>=', Carbon::parse($date, config('app.timezone'))->startOfDay(),
            ))
            ->when($filters['to'], fn (Builder $query, string $date) => $query->where(
                'created_at', '<', Carbon::parse($date, config('app.timezone'))->addDay()->startOfDay(),
            ));
    }

    private function csvCell(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/u', $value) === 1 ? "'".$value : $value;
    }
}
