<?php

use App\Billing\CreditLedger;
use App\Generations\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('polls generations whose webhooks never arrived', function () {
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'provider_id' => 'gen_LOST',
        'rates' => pricingFixture()['rates'],
        'last_synced_at' => now()->subMinutes(5),
    ]);
    app(CreditLedger::class)->hold($generation, $generation->estimated_max_price_nanos);
    Http::fake([PIXELFORGE.'/generations/gen_LOST' => Http::response(providerGeneration($generation, 'succeeded'))]);

    $this->artisan('pixelforge:reconcile')->assertSuccessful();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->price_nanos)->toBeGreaterThan(0);
});

it('leaves recently updated generations to their webhooks', function () {
    Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'provider_id' => 'gen_FRESH',
        'last_synced_at' => now(),
    ]);
    Http::fake();

    $this->artisan('pixelforge:reconcile')->assertSuccessful();

    Http::assertNothingSent();
});

it('resubmits generations stuck before Pixelforge accepted them', function () {
    Queue::fake();
    $stuck = Generation::factory()->create(['updated_at' => now()->subMinutes(10)]);

    $this->artisan('pixelforge:reconcile')->assertSuccessful();

    Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generation->is($stuck));
});

it('gives up on generations Pixelforge no longer knows, releasing the hold', function () {
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_GONE',
        'last_synced_at' => now()->subMinutes(5),
        'created_at' => now()->subHours(2),
    ]);
    app(CreditLedger::class)->hold($generation, $generation->estimated_max_price_nanos);
    Http::fake([PIXELFORGE.'/generations/gen_GONE' => Http::response(['error' => ['code' => 'not_found', 'message' => 'No such generation.']], 404)]);

    $this->artisan('pixelforge:reconcile')->assertSuccessful();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('lost')
        ->and($generation->user->balance_nanos)->toBe(0);
});

it('keeps polling a recent generation that briefly returns 404', function () {
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_NEW',
        'last_synced_at' => now()->subMinutes(5),
        'created_at' => now()->subMinutes(10),
    ]);
    Http::fake([PIXELFORGE.'/generations/gen_NEW' => Http::response(['error' => ['code' => 'not_found', 'message' => 'x']], 404)]);

    $this->artisan('pixelforge:reconcile')->assertSuccessful();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
});
