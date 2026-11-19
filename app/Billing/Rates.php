<?php

namespace App\Billing;

final readonly class Rates
{
    public function __construct(
        public int $inputText,
        public int $inputImage,
        public int $output,
        public int $reasoning,
    ) {}

    /** @param  array<string, string>  $rates */
    public static function fromArray(array $rates): self
    {
        return new self(
            inputText: Nanodollars::fromDecimal($rates['input_text_tokens']),
            inputImage: Nanodollars::fromDecimal($rates['input_image_tokens']),
            output: Nanodollars::fromDecimal($rates['output_tokens']),
            reasoning: Nanodollars::fromDecimal($rates['reasoning_tokens']),
        );
    }
}
