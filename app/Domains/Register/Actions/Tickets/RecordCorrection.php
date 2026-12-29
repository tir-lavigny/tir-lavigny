<?php

namespace App\Domains\Register\Actions\Tickets;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Exceptions\CorrectionNotPossible;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\SeasonCashLedger;
use App\Domains\Register\Services\TicketRecorder;
use App\Domains\Stock\Models\StockLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Corrects the cash of a day, even a closed one, with a ticket for the difference.
 */
class RecordCorrection
{
    public function __construct(
        private readonly TicketRecorder $ticketRecorder,
        private readonly SeasonCashLedger $cashLedger,
    ) {}

    public function execute(OperatingDay $day, float $amount): Ticket
    {
        $product = Product::where('name', 'Correction')->first();

        if ($product === null) {
            throw CorrectionNotPossible::productMissing();
        }

        $lastTicket = $day->tickets()->withTrashed()->latest('sold_at')->first();
        $location = $lastTicket !== null
            ? $lastTicket->stockLocation
            : StockLocation::where('active', true)->orderBy('id')->first();

        if ($location === null) {
            throw CorrectionNotPossible::noActiveStockLocation();
        }

        $ticket = DB::transaction(function () use ($day, $amount, $product, $location): Ticket {
            $day->refreshForUpdate();

            $ticket = $this->ticketRecorder->record($day, [
                'payment_method' => 'cash',
                'sold_at' => now('Europe/Zurich')->toDateTimeString(),
                'stock_location_id' => $location->id,
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'custom_unit_price' => $amount,
                ]],
            ]);

            $this->cashLedger->refreshClosingBalances($day->season);

            return $ticket;
        });

        Log::info('Operating day correction ticket created', [
            'operating_day_id' => $day->id,
            'season_id' => $day->season_id,
            'stock_location_id' => $location->id,
            'amount' => $amount,
        ]);

        return $ticket;
    }
}
