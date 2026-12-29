<?php

namespace App\Domains\Register\Actions\Tickets;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\TicketCalculator;
use App\Domains\Register\Services\TicketService;
use Illuminate\Support\Facades\DB;

class CreateTicket
{
    public function __construct(
        private readonly TicketService $ticketService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, OperatingDay $day, TicketCalculator $calculator): Ticket
    {
        return DB::transaction(function () use ($data, $day, $calculator) {
            return $this->ticketService->create($data, $day, $calculator);
        });
    }
}
