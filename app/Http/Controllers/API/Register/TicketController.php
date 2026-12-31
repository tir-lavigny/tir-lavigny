<?php

namespace App\Http\Controllers\API\Register;

use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Actions\Tickets\RefundTicket;
use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Exceptions\OperatingDayPast;
use App\Domains\Register\Exceptions\VoucherAlreadyUsed;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\TicketCalculator;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\Register\StoreTicketPreviewRequest;
use App\Http\Requests\API\Register\StoreTicketRequest;
use App\Http\Resources\TicketResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;

class TicketController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:refund ticket', only: ['refund']),
        ];
    }

    public function store(StoreTicketRequest $request, CreateTicket $create): JsonResponse
    {
        $day = OperatingDay::findOrFail($request->input('operating_day_id'));
        assert($day instanceof OperatingDay);

        try {
            $ticket = $create->execute($day, $request->validated());
        } catch (OperatingDayNotOpen) {
            return response()->json(['message' => 'The operating day is closed.'], 422);
        } catch (OperatingDayPast) {
            return response()->json(['message' => 'The operating day is in the past. Can\'t create tickets for it.'], 422);
        } catch (VoucherAlreadyUsed) {
            throw ValidationException::withMessages(['items' => 'The voucher has already been used.']);
        }

        $ticket->load(['ticketItems.product', 'ticketItems.voucher']);

        return response()->json(['data' => $ticket], 201);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $allItems = $ticket->ticketItems()->withTrashed()
            ->with(['product', 'voucher'])
            ->get();

        $ticket->load(['member', 'stockLocation'])->setRelation('ticketItems', $allItems);

        return response()->json(['data' => new TicketResource($ticket)]);
    }

    public function preview(StoreTicketPreviewRequest $request, TicketCalculator $calculator): JsonResponse
    {
        $day = OperatingDay::findOrFail($request->input('operating_day_id'));
        assert($day instanceof OperatingDay);

        if (! $day->isOpen()) {
            return response()->json(['message' => 'The operating day is closed.'], 422);
        }

        $result = $calculator->compute($request->input('items'));

        return response()->json([
            'total' => $result['total'],
            'items' => $result['items'],
        ]);
    }

    public function refund(Ticket $ticket, RefundTicket $refund): JsonResponse
    {
        try {
            $refund->execute($ticket);
        } catch (OperatingDayNotOpen) {
            return response()->json(['message' => 'The operating day is closed.'], 422);
        }

        return response()->json(['message' => 'Ticket remboursé.']);
    }
}
