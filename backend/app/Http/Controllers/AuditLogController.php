<?php

namespace App\Http\Controllers;

use App\Audit\Activity;
use App\Http\Requests\Projects\AuditLogRequest;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Browsing the audit log of a project (ATB-9.4): filter by user, date, module and action, or
 * ask for the history of one record. Only whoever holds `audit.view` (the admin) may read it;
 * reads are already limited to the current project.
 */
class AuditLogController extends Controller
{
    public function index(AuditLogRequest $request): JsonResponse
    {
        $query = Activity::query()->with('causer')->orderByDesc('id');

        $query
            ->when($request->filled('user'), fn ($q) => $q->where('causer_type', 'user')->where('causer_id', $request->integer('user')))
            ->when($request->filled('module'), fn ($q) => $q->where('log_name', $request->string('module')->toString()))
            ->when($request->filled('action'), fn ($q) => $q->where('event', $request->string('action')->toString()))
            ->when($request->filled('subject_type'), fn ($q) => $q
                ->where('subject_type', $request->string('subject_type')->toString())
                ->where('subject_id', $request->integer('subject_id')))
            // Days are the days of the business, in its own time zone.
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $this->startOf($request->string('from')->toString())))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<', $this->startOf($request->string('to')->toString())->addDay()));

        /** @var LengthAwarePaginator<int, Activity> $page */
        $page = $query->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Activity $entry): array => $this->present($entry))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * What the filters can offer: the people who appear in the log, and the modules and actions
     * it holds.
     */
    public function options(): JsonResponse
    {
        $causerIds = Activity::query()->where('causer_type', 'user')->whereNotNull('causer_id')
            ->distinct()->pluck('causer_id');

        return response()->json([
            'users' => User::query()->whereIn('id', $causerIds)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])->values(),
            'modules' => Activity::query()->whereNotNull('log_name')->distinct()->orderBy('log_name')->pluck('log_name')->values(),
            'actions' => Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event')->values(),
        ]);
    }

    private function startOf(string $day): Carbon
    {
        return Carbon::parse($day, config('app.timezone'))->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Activity $entry): array
    {
        $changes = $entry->attribute_changes;
        $causer = $entry->causer instanceof User ? $entry->causer : null;

        return [
            'id' => $entry->id,
            'date' => $entry->created_at?->toIso8601String(),
            'user' => $causer === null ? null : ['id' => $causer->id, 'name' => $causer->name],
            'module' => $entry->log_name,
            'action' => $entry->event,
            'description' => $entry->description,
            'subject' => $entry->subject_type === null ? null : ['type' => $entry->subject_type, 'id' => $entry->subject_id],
            'old' => $changes?->get('old') ?? [],
            'new' => $changes?->get('attributes') ?? [],
            'properties' => $entry->properties?->all() ?? [],
        ];
    }
}
