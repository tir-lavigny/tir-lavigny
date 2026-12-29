<?php

namespace App\Domains\Register\Services;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Ticket;
use App\Traits\ConvertsLocalDatetimes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes a ticket with its lines, its stock movements and the totals of its day,
 * whatever the state of the day.
 */
class TicketRecorder
{
    use ConvertsLocalDatetimes;

    public function __construct(
        private readonly TicketCalculator $calculator,
        private readonly TicketStock $ticketStock,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function record(OperatingDay $day, array $data): Ticket
    {
        $ticket = DB::transaction(function () use ($day, $data): Ticket {
            /** @var array<int, array{product_id: int, quantity: int, custom_unit_price?: float, voucher_ids?: array<int, int|null>}> $items */
            $items = $data['items'];

            $result = $this->calculator->computeCents($items);

            $ticket = Ticket::create([
                'total_cents' => $result['total_cents'],
                'payment_method' => $data['payment_method'],
                'operating_day_id' => $day->id,
                'member_id' => $data['member_id'] ?? null,
                'sold_at' => $this->localToUtc($data['sold_at']),
                'stock_location_id' => $data['stock_location_id'],
            ]);

            foreach ($result['items'] as $itemData) {
                $ticket->ticketItems()->create($itemData);
            }

            $this->ticketStock->deduct($ticket);

            $day->recalculateTotals();

            return $ticket;
        });

        Log::info('Ticket created', [
            'ticket_id' => $ticket->id,
            'operating_day_id' => $ticket->operating_day_id,
            'stock_location_id' => $ticket->stock_location_id,
            'member_id' => $ticket->member_id,
            'payment_method' => $ticket->payment_method,
            'total' => $ticket->total,
            'item_count' => $ticket->ticketItems()->count(),
        ]);

        return $ticket;
    }
}
