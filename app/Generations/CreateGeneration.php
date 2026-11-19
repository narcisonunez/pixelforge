<?php

namespace App\Generations;

use App\Billing\CreditLedger;
use App\Billing\PriceEstimator;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PricingRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateGeneration
{
    public function __construct(
        private readonly PricingRepository $pricing,
        private readonly PriceEstimator $estimator,
        private readonly CreditLedger $ledger,
    ) {}

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws InsufficientCredits
     */
    public function handle(User $user, string $prompt, Size $size, Quality $quality, array $referenceImages): Generation
    {
        $markupPercent = config('billing.markup_percent');
        $estimate = $this->estimator->estimate(
            $this->pricing->current(), $markupPercent, $prompt, $size, $quality, count($referenceImages),
        );

        return DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $markupPercent, $estimate) {
            $balance = User::query()->lockForUpdate()->whereKey($user->id)->value('balance_nanos');

            if ($balance < $estimate->maxPrice) {
                throw new InsufficientCredits;
            }

            $generation = $user->generations()->create([
                'uuid' => (string) Str::uuid7(),
                'status' => GenerationStatus::Pending,
                'prompt' => $prompt,
                'size' => $size,
                'quality' => $quality,
                'reference_images' => $referenceImages,
                'markup_percent' => $markupPercent,
                'estimated_min_price_nanos' => $estimate->minPrice,
                'estimated_max_price_nanos' => $estimate->maxPrice,
            ]);

            $this->ledger->hold($generation, $estimate->maxPrice);

            SubmitGeneration::dispatch($generation)->afterCommit();

            return $generation;
        });
    }
}
