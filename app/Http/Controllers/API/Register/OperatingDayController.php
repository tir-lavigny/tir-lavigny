<?php

namespace App\Http\Controllers\API\Register;

use App\Domains\Register\Actions\Days\CloseDay;
use App\Domains\Register\Actions\Days\OpenDay;
use App\Domains\Register\Actions\Days\ReopenDay;
use App\Domains\Register\Actions\Days\SendCashRemark;
use App\Domains\Register\Actions\Days\UpdateCashRemark;
use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Models\OperatingDay;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\Register\StoreDayRequest;
use App\Http\Requests\API\Register\UpdateDayRequest;
use App\Http\Resources\OperatingDayResource;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class OperatingDayController extends Controller
{
    public function store(StoreDayRequest $request, OpenDay $openDay): JsonResponse
    {
        $day = $openDay->execute(
            $request->integer('season_id'),
            Carbon::today('Europe/Zurich')->toDateString(),
        );

        return response()->json(['data' => new OperatingDayResource($day)], 201);
    }

    public function update(
        UpdateDayRequest $request,
        OperatingDay $operatingDay,
        CloseDay $closeDay,
        ReopenDay $reopenDay,
        UpdateCashRemark $updateCashRemark,
        SendCashRemark $sendCashRemark,
    ): JsonResponse {
        $status = $request->input('status');

        if ($status === 'closed') {
            $cashRemark = $request->input('cash_remark');

            try {
                $closeDay->execute($operatingDay, $cashRemark);
            } catch (OperatingDayNotOpen) {
                return response()->json(['message' => 'Cette journée est déjà fermée.'], 422);
            }

            if (! empty($cashRemark)) {
                $sendCashRemark->execute($operatingDay);
            }
        } elseif ($status === 'open') {
            $reopenDay->execute($operatingDay);
        } else {
            $updateCashRemark->execute($operatingDay, $request->input('cash_remark', $operatingDay->cash_remark));
        }

        return response()->json(['data' => new OperatingDayResource($operatingDay->fresh())]);
    }

    public function current(): JsonResponse
    {
        $day = OperatingDay::whereDate('date', Carbon::today('Europe/Zurich'))
            ->with(['tickets' => fn ($q) => $q->withTrashed()], 'tickets.ticketItems.product', 'tickets.ticketItems.voucher')
            ->first();

        if (! $day) {
            return response()->json(['message' => 'No open operating day for today.'], 404);
        }

        return response()->json(['data' => new OperatingDayResource($day)]);
    }

    public function previousUnclosed(): JsonResponse
    {
        $day = OperatingDay::whereDate('date', '<', Carbon::today('Europe/Zurich'))
            ->whereNull('closed_at')
            ->with(['tickets' => fn ($q) => $q->withTrashed()], 'tickets.ticketItems.product', 'tickets.ticketItems.voucher')
            ->orderBy('date', 'desc')
            ->first();

        if (! $day) {
            return response()->json(['message' => 'No previous unclosed operating day found.'], 404);
        }

        return response()->json(['data' => new OperatingDayResource($day)]);
    }

    public function show(OperatingDay $operatingDay): JsonResponse
    {
        $operatingDay->setRelation('tickets', $operatingDay->tickets()->withTrashed()
            ->with(['ticketItems.product', 'ticketItems.voucher'])
            ->get());

        return response()->json(['data' => new OperatingDayResource($operatingDay)]);
    }
}
