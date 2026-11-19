<?php

namespace App\Billing;

use App\Generations\Quality;
use App\Generations\Size;

final readonly class PricingCatalog
{
    /**
     * @param  array<string, array<string, int>>  $outputTokens  [quality][size] => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  [quality] => range
     */
    public function __construct(
        public Rates $rates,
        public int $charactersPerTextToken,
        public int $textTokenVarianceBasisPoints,
        public int $tokensPerReferenceImage,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /** @param  array<string, mixed>  $pricing */
    public static function fromArray(array $pricing): self
    {
        $tokens = $pricing['tokens'];

        return new self(
            rates: Rates::fromArray($pricing['rates']),
            charactersPerTextToken: (int) $tokens['characters_per_text_token'],
            textTokenVarianceBasisPoints: (int) round(((float) $tokens['text_token_variance']) * 10_000),
            tokensPerReferenceImage: (int) $tokens['per_reference_image'],
            outputTokens: $tokens['output'],
            reasoningTokens: $tokens['reasoning'],
        );
    }

    public function outputTokens(Quality $quality, Size $size): int
    {
        return (int) $this->outputTokens[$quality->value][$size->value];
    }

    /** @return array{min: int, max: int} */
    public function reasoningTokens(Quality $quality): array
    {
        $range = $this->reasoningTokens[$quality->value];

        return ['min' => (int) $range['min'], 'max' => (int) $range['max']];
    }
}
