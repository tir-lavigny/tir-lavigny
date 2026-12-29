<?php

namespace App\Http\Controllers\API\Register;

use App\Domains\Register\Models\Season;
use App\Http\Controllers\Controller;
use App\Http\Resources\SeasonResource;
use Illuminate\Http\JsonResponse;

class SeasonController extends Controller
{
    public function getCurrentSeason(): JsonResponse
    {
        $season = Season::current()->first();

        if (! $season) {
            return response()->json(['data' => null], 404);
        }

        return response()->json(['data' => new SeasonResource($season)]);
    }
}
