<?php

namespace App\Http\Controllers;

use App\Billing\Nanodollars;
use App\Billing\PriceEstimator;
use App\Generations\Quality;
use App\Generations\Size;
use App\Http\Requests\GenerationRequest;
use App\Pixelforge\PricingRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EstimateController extends Controller
{
    public function __invoke(Request $request, PricingRepository $pricing, PriceEstimator $estimator): JsonResponse
    {
        $input = $request->validate([
            'prompt' => ['nullable', 'string', 'max:'.GenerationRequest::MAX_PROMPT_LENGTH],
            'size' => ['required', Rule::enum(Size::class)],
            'quality' => ['required', Rule::enum(Quality::class)],
            'reference_images_count' => ['required', 'integer', 'between:0,'.GenerationRequest::MAX_REFERENCE_IMAGES],
        ]);

        $catalog = $pricing->current();

        $estimate = $estimator->estimate(
            $catalog,
            config('billing.markup_percent'),
            (string) ($input['prompt'] ?? ''),
            Size::from($input['size']),
            Quality::from($input['quality']),
            (int) $input['reference_images_count'],
        );

        $balance = $request->user()->balance_nanos;

        return response()->json([
            ...$estimate->toArray(),
            'balance' => Nanodollars::toDecimal($balance),
            'affordable' => $balance >= $estimate->maxPrice,
            'tokens_per_reference_image' => $catalog->tokensPerReferenceImage,
        ]);
    }
}
