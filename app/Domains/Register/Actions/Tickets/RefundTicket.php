<?php

namespace App\Domains\Register\Actions\Tickets;

use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\TicketService;
use Illuminate\Support\Facades\DB;

class RefundTicket
{
    public function __construct(
        private readonly TicketService $ticketService,
    ) {}

    public function execute(Ticket $ticket): void
    {
        DB::transaction(function () use ($ticket) {
            $this->ticketService->refund($ticket);
        });
    }
}
