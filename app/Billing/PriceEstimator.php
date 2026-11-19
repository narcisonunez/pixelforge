<?php

namespace App\Billing;

use App\Generations\Quality;
use App\Generations\Size;

final class PriceEstimator
{
    public function estimate(
        PricingCatalog $catalog,
        int $markupPercent,
        string $prompt,
        Size $size,
        Quality $quality,
        int $referenceImageCount,
    ): Estimate {
        $textTokens = (int) ceil(mb_strlen($prompt) / $catalog->charactersPerTextToken);
        $variance = $catalog->textTokenVarianceBasisPoints;
        $imageTokens = $referenceImageCount * $catalog->tokensPerReferenceImage;
        $outputTokens = $catalog->outputTokens($quality, $size);
        $reasoning = $catalog->reasoningTokens($quality);

        $minTokens = new TokenUsage(
            inputText: intdiv($textTokens * (10_000 - $variance), 10_000),
            inputImage: $imageTokens,
            output: $outputTokens,
            reasoning: $reasoning['min'],
        );

        $maxTokens = new TokenUsage(
            inputText: intdiv($textTokens * (10_000 + $variance) + 9_999, 10_000),
            inputImage: $imageTokens,
            output: $outputTokens,
            reasoning: $reasoning['max'],
        );

        $minCost = Pricing::providerCost($minTokens, $catalog->rates);
        $maxCost = Pricing::providerCost($maxTokens, $catalog->rates);

        return new Estimate(
            minTokens: $minTokens,
            maxTokens: $maxTokens,
            minProviderCost: $minCost,
            maxProviderCost: $maxCost,
            minPrice: Pricing::priceWithMarkup($minCost, $markupPercent),
            maxPrice: Pricing::priceWithMarkup($maxCost, $markupPercent),
        );
    }
}
