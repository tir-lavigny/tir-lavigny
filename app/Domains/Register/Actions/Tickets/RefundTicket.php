<?php

namespace App\Domains\Register\Actions\Tickets;

use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Exceptions\TicketAlreadyRefunded;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\SeasonCashLedger;
use App\Domains\Register\Services\TicketStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RefundTicket
{
    public function __construct(
        private readonly TicketStock $ticketStock,
        private readonly SeasonCashLedger $cashLedger,
    ) {}

    public function execute(Ticket $ticket): void
    {
        $day = $ticket->operatingDay;

        DB::transaction(function () use ($ticket, $day): void {
            $day->refreshForUpdate();
            $ticket->refresh();

            if (! $day->isOpen()) {
                throw OperatingDayNotOpen::for($day);
            }

            if ($ticket->trashed()) {
                throw TicketAlreadyRefunded::for($ticket);
            }

            $this->ticketStock->restore($ticket);

            $ticket->delete();

            $day->recalculateTotals();
            $this->cashLedger->refreshClosingBalances($day->season);
        });

        Log::info('Ticket refunded', [
            'ticket_id' => $ticket->id,
            'operating_day_id' => $day->id,
            'stock_location_id' => $ticket->stock_location_id,
            'member_id' => $ticket->member_id,
            'payment_method' => $ticket->payment_method,
            'total' => $ticket->total,
        ]);
    }
}
