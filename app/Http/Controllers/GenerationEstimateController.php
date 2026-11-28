<?php

namespace App\Http\Controllers;

use App\Exceptions\ProviderException;
use App\Http\Requests\GenerationRequest;
use App\Services\Generation\GenerationProviderFactory;
use App\Services\Pricing\PriceCalculator;
use Illuminate\Http\JsonResponse;

class GenerationEstimateController extends Controller
{
    public function __invoke(GenerationRequest $request, PriceCalculator $calculator): JsonResponse
    {
        try {
            $pricing = GenerationProviderFactory::make(config('lightbox.provider'))->pricing();
        } catch (ProviderException) {
            return response()->json(['message' => "Lightbox couldn't fetch Pixelforge's rates right now. Try again in a moment."], 503);
        }

        $estimate = $calculator->estimate(
            $request->prompt(),
            $request->size(),
            $request->quality(),
            count($request->referenceImages()),
            $pricing,
            config('lightbox.markup_bps'),
        );

        return response()->json([
            'estimate' => $estimate->highest,
            'lowest' => $estimate->lowest,
            'insufficientCredits' => $request->user()->insufficientCreditsFor($estimate->highest),
        ]);
    }
}
