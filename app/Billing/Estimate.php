<?php

namespace App\Billing;

final readonly class Estimate
{
    public function __construct(
        public TokenUsage $minTokens,
        public TokenUsage $maxTokens,
        public int $minProviderCost,
        public int $maxProviderCost,
        public int $minPrice,
        public int $maxPrice,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'min_tokens' => $this->minTokens->toArray(),
            'max_tokens' => $this->maxTokens->toArray(),
            'min_price' => Nanodollars::toDecimal($this->minPrice),
            'max_price' => Nanodollars::toDecimal($this->maxPrice),
        ];
    }
}
