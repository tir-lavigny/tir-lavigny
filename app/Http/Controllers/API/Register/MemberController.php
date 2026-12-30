<?php

namespace App\Http\Controllers\API\Register;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Http\Controllers\Controller;
use App\Http\Resources\MemberResource;
use App\Http\Resources\MemberVoucherResource;
use App\MemberStatus;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class MemberController extends Controller
{
    public function index(): JsonResponse
    {
        $members = Member::active()->get();

        return response()->json(['data' => MemberResource::collection($members)]);
    }

    public function vouchers(Member $member): JsonResponse
    {
        if ($member->status !== MemberStatus::ACTIVE) {
            return response()->json(['message' => 'Member is not active.'], 404);
        }

        $day = OperatingDay::whereDate('date', Carbon::today('Europe/Zurich'))
            ->whereNull('closed_at')
            ->first();

        if (! $day) {
            return response()->json(['message' => 'No open operating day for today.'], 404);
        }

        $vouchers = $member->vouchers()
            ->where('season_id', $day->season_id)
            ->whereDoesntHave('ticketItems')
            ->with('product')
            ->get();

        return response()->json(['data' => $vouchers]);
    }

    /**
     * Every voucher of the member for the current season, used or not. A refunded ticket frees its vouchers.
     */
    public function seasonVouchers(Member $member): JsonResponse
    {
        if ($member->status !== MemberStatus::ACTIVE) {
            return response()->json(['message' => 'Member is not active.'], 404);
        }

        $season = Season::current()->first();

        if (! $season) {
            return response()->json(['message' => 'No current season.'], 404);
        }

        $vouchers = $member->vouchers()
            ->where('season_id', $season->id)
            ->with(['product', 'ticketItems.ticket'])
            ->orderBy('id')
            ->get();

        return response()->json(['data' => MemberVoucherResource::collection($vouchers)]);
    }
}
