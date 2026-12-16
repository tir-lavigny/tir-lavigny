<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventChain;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class EventChainGeneratorService
{
    /**
     * Generates Event records for every occurrence defined by the chain.
     * Should be called once after a chain is created (via EventChainObserver).
     */
    public function generate(EventChain $chain): void
    {
        $dates = $chain->getOccurrenceDates();

        foreach ($dates as $date) {
            $this->createEventForDate($chain, $date);
        }

        Log::info('Event chain occurrences generated', [
            'event_chain_id' => $chain->id,
            'event_count' => count($dates),
        ]);
    }

    /**
     * Generates the occurrences added by moving the chain's end date later.
     *
     * Dates up to the previous end date are never regenerated, so events that
     * were deleted or detached on purpose do not come back. Dates which already
     * have an event in the chain are skipped.
     *
     * @return int The number of created events.
     */
    public function generateAfter(EventChain $chain, Carbon $previousEndDate): int
    {
        $existingDates = $chain->events()
            ->get()
            ->map(fn (Event $event): string => $event->localStartDate())
            ->flip();

        $dates = array_filter(
            $chain->getOccurrenceDates(),
            fn (Carbon $date): bool => $date->toDateString() > $previousEndDate->toDateString()
                && ! $existingDates->has($date->toDateString())
        );

        foreach ($dates as $date) {
            $this->createEventForDate($chain, $date);
        }

        Log::info('Event chain extended', [
            'event_chain_id' => $chain->id,
            'event_count' => count($dates),
        ]);

        return count($dates);
    }

    /**
     * Creates a single Event for a given occurrence date and chain config.
     */
    public function createEventForDate(EventChain $chain, Carbon $date): Event
    {
        $startDatetime = Carbon::parse($date->toDateString().' '.$chain->start_time, 'Europe/Zurich')->utc();
        $endDatetime = $chain->end_time
            ? Carbon::parse($date->toDateString().' '.$chain->end_time, 'Europe/Zurich')->utc()
            : null;

        /** @var Event $event */
        $event = Event::create([
            'title' => $chain->title,
            'start_datetime' => $startDatetime,
            'end_datetime' => $endDatetime,
            'location_id' => $chain->location_id,
            'content_id' => $chain->content_id,
            'event_chain_id' => $chain->id,
            'overridden_fields' => [],
            'has_chain_conflict' => false,
            'pending_conflict_fields' => [],
        ]);

        if ($chain->custom_body) {
            $event->customContent()->create(['body' => $chain->custom_body]);
        }

        return $event;
    }
}
