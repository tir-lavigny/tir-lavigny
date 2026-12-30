<?php

namespace App\Domains\Register\Actions\Tickets;

use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Exceptions\OperatingDayPast;
use App\Domains\Register\Exceptions\VoucherAlreadyUsed;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\TicketItem;
use App\Domains\Register\Services\TicketRecorder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateTicket
{
    public function __construct(
        private readonly TicketRecorder $ticketRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(OperatingDay $day, array $data): Ticket
    {
        return DB::transaction(function () use ($day, $data): Ticket {
            $day->refreshForUpdate();

            if (! $day->isOpen()) {
                throw OperatingDayNotOpen::for($day);
            }

            if ($day->date->toDateString() < now('Europe/Zurich')->toDateString()) {
                throw OperatingDayPast::for($day);
            }

            $voucherIds = Arr::flatten(array_column($data['items'], 'voucher_ids'));

            if (TicketItem::whereIn('voucher_id', $voucherIds)->exists()) {
                throw VoucherAlreadyUsed::cannotUseAgain();
            }

            return $this->ticketRecorder->record($day, $data);
        });
    }
}
