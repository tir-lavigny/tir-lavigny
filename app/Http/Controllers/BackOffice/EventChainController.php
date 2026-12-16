<?php

namespace App\Http\Controllers\BackOffice;

use App\Http\Controllers\Controller;
use App\Models\Content;
use App\Models\Event;
use App\Models\EventChain;
use App\Models\Location;
use App\Services\EventChainGeneratorService;
use App\Services\EventChainUpdaterService;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class EventChainController extends Controller implements HasMiddleware
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:create event chain', only: ['create', 'store']),
            new Middleware('permission:edit event chain', only: ['edit', 'update', 'resolveConflict', 'resetToChain', 'detachEvent']),
            new Middleware('permission:delete event chain', only: ['destroy']),
        ];
    }

    // ─── CRUD ─────────────────────────────────────────────────────────────────

    public function index(Request $request): Response
    {
        $search = $request->input('search');

        $query = EventChain::with('location')->withCount('events');
        $this->whereAccentInsensitiveLike($query, ['title'], $search);

        $chains = $query
            ->orderBy('start_date')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('backOffice/EventChains/Index', [
            'paginatedChains' => $chains,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/EventChains/Create', [
            'templates' => Content::all(),
            'locations' => Location::all(),
        ]);
    }

    public function store(Request $request, EventChainGeneratorService $generator): RedirectResponse
    {
        $data = $request->validate($this->chainRules());

        // The observer will call $generator->generate() automatically after create.
        EventChain::create($data);

        return redirect()
            ->route('bo.event-chains.index')
            ->with('success', 'Série créée et événements générés.');
    }

    public function show(EventChain $eventChain): Response
    {
        $eventChain->load('location', 'content');

        $query = $eventChain->events()
            ->with(['location', 'customContent'])
            ->orderBy('start_datetime');
        $events = $this->paginateWithinRange($query->getQuery(), 20)->withQueryString();

        return Inertia::render('backOffice/EventChains/Show', [
            'chain' => $eventChain,
            'paginatedEvents' => $events,
        ]);
    }

    public function edit(EventChain $eventChain, EventChainUpdaterService $updater): Response
    {
        $events = $updater->partitionByManualEdits($eventChain);
        $localStartDate = fn (Event $event): string => $event->localStartDate();

        return Inertia::render('backOffice/EventChains/Edit', [
            'chain' => $eventChain,
            'untouchedEventDates' => $events['untouched']->map($localStartDate)->values(),
            'editedEventDates' => $events['edited']->map($localStartDate)->values(),
            'templates' => Content::all(),
            'locations' => Location::all(),
        ]);
    }

    public function update(
        Request $request,
        EventChain $eventChain,
        EventChainUpdaterService $updater,
        EventChainGeneratorService $generator
    ): RedirectResponse {
        $data = $request->validate(array_merge(Arr::except($this->chainRules(), EventChain::SCHEDULE_FIELDS), [
            'end_date' => ['required', 'date', 'after_or_equal:'.$eventChain->start_date->toDateString()],
            'update_scope' => ['required', 'in:all,from_date'],
            'from_date' => ['required_if:update_scope,from_date', 'nullable', 'date'],
        ]));

        $scope = $data['update_scope'];
        $fromDate = isset($data['from_date']) ? Carbon::parse($data['from_date']) : null;

        // Determine which propagatable fields actually changed
        $changedFields = [];
        foreach (EventChain::PROPAGATABLE_FIELDS as $field) {
            if (array_key_exists($field, $data) && $this->comparableValue($field, $data[$field]) != $this->comparableValue($field, $eventChain->{$field})) {
                $changedFields[$field] = $data[$field];
            }
        }

        $chainData = collect($data)->except(['update_scope', 'from_date'])->toArray();
        $previousEndDate = $eventChain->end_date->copy();

        [$result, $createdCount, $deletedCount] = DB::transaction(function () use ($eventChain, $chainData, $changedFields, $scope, $fromDate, $previousEndDate, $updater, $generator): array {
            // Persist chain record (except scope fields)
            $eventChain->update($chainData);

            // Drop the events of a shortened range, propagate to the remaining
            // ones, then add the events of an extended range
            $deletedCount = $eventChain->end_date->lt($previousEndDate)
                ? $updater->deleteEventsAfterEndDate($eventChain)
                : 0;
            $result = $updater->update($eventChain, $changedFields, $scope, $fromDate);
            $createdCount = $eventChain->end_date->gt($previousEndDate)
                ? $generator->generateAfter($eventChain, $previousEndDate)
                : 0;

            return [$result, $createdCount, $deletedCount];
        });

        $message = "Série mise à jour. {$result['updated_count']} événement(s) modifié(s).";
        if ($createdCount > 0) {
            $message .= " {$createdCount} événement(s) créé(s).";
        }
        if ($deletedCount > 0) {
            $message .= " {$deletedCount} événement(s) supprimé(s).";
        }
        if (! empty($result['conflicted_event_ids'])) {
            $count = count($result['conflicted_event_ids']);
            $message .= " {$count} événement(s) en conflit à vérifier.";
        }

        return redirect()
            ->route('bo.event-chains.show', $eventChain)
            ->with('success', $message);
    }

    public function destroy(EventChain $eventChain): RedirectResponse
    {
        // Events will be detached (event_chain_id set to null) via nullOnDelete FK constraint.
        // Delete the now-orphaned chain events explicitly first, or keep them standalone.
        // Per spec: deleting a chain deletes ALL its events.
        $eventCount = $eventChain->events()->count();

        $eventChain->events()->delete();
        $eventChain->delete();

        Log::info('Event chain deleted', [
            'event_chain_id' => $eventChain->id,
            'deleted_event_count' => $eventCount,
        ]);

        return redirect()
            ->route('bo.event-chains.index')
            ->with('success', 'Série et événements supprimés.');
    }

    // ─── Additional actions ───────────────────────────────────────────────────

    /**
     * Resolve a chain-vs-override conflict on a single event field.
     * POST /back-office/event-chains/{eventChain}/events/{event}/resolve-conflict
     */
    public function resolveConflict(
        Request $request,
        EventChain $eventChain,
        Event $event,
        EventChainUpdaterService $updater
    ): RedirectResponse {
        $data = $request->validate([
            'field' => ['required', 'string', 'in:'.implode(',', EventChain::PROPAGATABLE_FIELDS)],
            'resolution' => ['required', 'in:accept_chain,keep_override'],
        ]);

        abort_unless($event->event_chain_id === $eventChain->id, 404);

        $updater->resolveConflict($event, $data['field'], $data['resolution'], $eventChain);

        return $this->redirectToPreviousList('bo.event-chains.show', $eventChain)
            ->with('success', 'Conflit résolu.');
    }

    /**
     * Resets a single event back to all of the chain's current values,
     * discarding all manual overrides.
     * POST /back-office/event-chains/{eventChain}/events/{event}/reset-to-chain
     */
    public function resetToChain(
        EventChain $eventChain,
        Event $event,
        EventChainUpdaterService $updater
    ): RedirectResponse {
        abort_unless($event->event_chain_id === $eventChain->id, 404);

        $updater->resetToChain($event, $eventChain);

        return $this->redirectToPreviousList('bo.event-chains.show', $eventChain)
            ->with('success', 'Événement réinitialisé aux valeurs de la série.');
    }

    /**
     * Detach a single event from its chain (makes it standalone).
     * POST /back-office/events/{event}/detach
     */
    public function detachEvent(Event $event): RedirectResponse
    {
        $event->detachFromChain();

        return redirect()
            ->back()
            ->with('success', 'Événement détaché de la série.');
    }

    /**
     * The form sends times as H:i while the database returns H:i:s.
     */
    private function comparableValue(string $field, mixed $value): mixed
    {
        return in_array($field, ['start_time', 'end_time'], true) && is_string($value)
            ? substr($value, 0, 5)
            : $value;
    }

    // ─── Validation rules ─────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function chainRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'recurrence_type' => ['required', 'in:'.implode(',', EventChain::RECURRENCE_TYPES)],
            'interval' => ['nullable', 'integer', 'min:1'],
            'interval_unit' => ['nullable', 'in:days,weeks'],
            'day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['nullable', 'date_format:H:i,H:i:s', 'after:start_time'],
            'location_id' => ['nullable', 'exists:locations,id'],
            'content_id' => ['nullable', 'exists:contents,id'],
            'custom_body' => ['nullable', 'string'],
        ];
    }
}
