<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRateRequest;
use App\Http\Resources\RateResource;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => RateResource::collection($request->user()->rates()->orderBy('currency')->get()),
        ]);
    }

    public function update(UpdateRateRequest $request, string $currency): JsonResponse
    {
        $rate = $request->user()->rates()->updateOrCreate(
            ['currency' => $currency],
            ['micros' => Money::parseRate($request->validated('rate'))],
        );

        // Setting a rate is idempotent: always 200, even when the rate is new.
        return RateResource::make($rate)->response()->setStatusCode(200);
    }
}
