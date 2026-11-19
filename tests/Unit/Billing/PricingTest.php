<?php

use App\Billing\Nanodollars;
use App\Billing\PriceEstimator;
use App\Billing\Pricing;
use App\Billing\PricingCatalog;
use App\Billing\Rates;
use App\Billing\TokenUsage;
use App\Generations\Quality;
use App\Generations\Size;

it('parses and formats exact dollar amounts', function (string $decimal, int $nanos) {
    expect(Nanodollars::fromDecimal($decimal))->toBe($nanos)
        ->and(Nanodollars::toDecimal($nanos))->toBe(Nanodollars::toDecimal(Nanodollars::fromDecimal($decimal)));
})->with([
    ['0.046125000', 46_125_000],
    ['12.50', 12_500_000_000],
    ['0.000000001', 1],
    ['-1.5', -1_500_000_000],
]);

it('rejects amounts it cannot represent exactly', function () {
    Nanodollars::fromDecimal('0.0000000001');
})->throws(InvalidArgumentException::class);

it('matches the cost Pixelforge reports in its usage example', function () {
    $usage = new TokenUsage(inputText: 41, inputImage: 0, output: 3300, reasoning: 2950);

    $cost = Pricing::providerCost($usage, Rates::fromArray(pricingFixture()['rates']));

    expect(Nanodollars::toDecimal($cost))->toBe('0.169080000');
});

it('adds the markup without losing precision', function () {
    expect(Pricing::priceWithMarkup(169_080_000, 25))->toBe(211_350_000)
        ->and(Pricing::priceWithMarkup(1, 25))->toBe(2)
        ->and(Pricing::priceWithMarkup(0, 25))->toBe(0);
});

it('estimates the worked maximum from the Pixelforge docs', function () {
    $estimate = (new PriceEstimator)->estimate(
        PricingCatalog::fromArray(pricingFixture()),
        25,
        str_repeat('a', 400),
        Size::Landscape,
        Quality::High,
        2,
    );

    expect(Nanodollars::toDecimal($estimate->maxProviderCost))->toBe('0.373875000')
        ->and($estimate->maxTokens->inputText)->toBe(115)
        ->and($estimate->minTokens->inputText)->toBe(85)
        ->and($estimate->minTokens->reasoning)->toBe(1000)
        ->and($estimate->maxPrice)->toBe(Pricing::priceWithMarkup($estimate->maxProviderCost, 25));
});

it('counts prompt characters, not bytes', function () {
    $catalog = PricingCatalog::fromArray(pricingFixture());
    $estimator = new PriceEstimator;

    $accented = $estimator->estimate($catalog, 25, str_repeat('é', 8), Size::Square, Quality::Low, 0);

    expect($accented->minTokens->inputText)->toBe(1)
        ->and($accented->maxTokens->inputText)->toBe(3);
});
