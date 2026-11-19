<?php

use App\Billing\CreditLedger;
use App\Billing\Nanodollars;
use App\Billing\TransactionType;
use App\Generations\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

function userWithCredits(int $dollars = 10): User
{
    $user = User::factory()->create();
    app(CreditLedger::class)->purchase($user, Nanodollars::fromDollars($dollars));

    return $user->refresh();
}

it('reserves the maximum possible price and queues the submission', function () {
    $user = userWithCredits();

    $this->actingAs($user)
        ->post('/generations', ['prompt' => 'A lighthouse at dawn', 'size' => '1024x1024', 'quality' => 'medium'])
        ->assertRedirect('/generate');

    $generation = Generation::sole();

    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->markup_percent)->toBe(25)
        ->and($user->refresh()->balance_nanos)->toBe(Nanodollars::fromDollars(10) - $generation->estimated_max_price_nanos)
        ->and($generation->creditTransactions()->sole()->type)->toBe(TransactionType::Hold);

    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($generation));
});

it('refuses to start a generation the user cannot afford', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/generations', ['prompt' => 'A lighthouse', 'size' => '1024x1024', 'quality' => 'high'])
        ->assertSessionHasErrors('balance');

    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('validates input the same way Pixelforge does', function (array $input, string $field) {
    $this->actingAs(userWithCredits())
        ->post('/generations', [...['prompt' => 'Hi', 'size' => '1024x1024', 'quality' => 'low'], ...$input])
        ->assertSessionHasErrors($field);
})->with([
    'missing prompt' => [['prompt' => ''], 'prompt'],
    'prompt too long' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
    'unknown size' => [['size' => '512x512'], 'size'],
    'unknown quality' => [['quality' => 'ultra'], 'quality'],
    'too many references' => [['reference_images' => array_fill(0, 5, 'https://example.com/a.png')], 'reference_images'],
    'non-http reference' => [['reference_images' => ['ftp://example.com/a.png']], 'reference_images.0'],
]);

it('returns a live estimate with the user balance', function () {
    $this->actingAs(userWithCredits(1))
        ->getJson('/generations/estimate?'.http_build_query([
            'prompt' => str_repeat('a', 400), 'size' => '1536x1024', 'quality' => 'high', 'reference_images_count' => 2,
        ]))
        ->assertOk()
        ->assertJson([
            'max_price' => Nanodollars::toDecimal(467_343_750),
            'balance' => '1.000000000',
            'affordable' => true,
            'tokens_per_reference_image' => 765,
        ]);
});
