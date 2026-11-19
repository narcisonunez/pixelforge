<?php

use App\Billing\CreditLedger;
use App\Billing\Nanodollars;
use App\Billing\TransactionType;
use App\Generations\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Pixelforge\WebhookSignature;

function heldGeneration(array $attributes = []): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->purchase($user, Nanodollars::fromDollars(1));

    $generation = Generation::factory()->for($user)->create([
        'status' => GenerationStatus::Queued,
        'provider_id' => 'gen_01TEST',
        'rates' => pricingFixture()['rates'],
        ...$attributes,
    ]);
    app(CreditLedger::class)->hold($generation, $generation->estimated_max_price_nanos);

    return $generation;
}

it('charges the exact cost plus markup when a generation succeeds', function () {
    $generation = heldGeneration();

    sendWebhook($this, webhookEvent('evt_1', $generation, 'succeeded'))->assertNoContent();

    $generation->refresh();
    $cost = 12 * 5_000 + 1100 * 40_000 + 800 * 12_500;

    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nanos)->toBe($cost)
        ->and($generation->price_nanos)->toBe($cost * 125 / 100)
        ->and($generation->output_tokens)->toBe(1100)
        ->and($generation->image_url)->not->toBeNull()
        ->and($generation->user->balance_nanos)->toBe(Nanodollars::fromDollars(1) - $generation->price_nanos);
});

it('records an event delivered twice only once', function () {
    $generation = heldGeneration();
    $event = webhookEvent('evt_dup', $generation, 'succeeded');

    sendWebhook($this, $event)->assertNoContent();
    sendWebhook($this, $event)->assertNoContent();

    expect($generation->creditTransactions()->where('type', TransactionType::Charge)->count())->toBe(1)
        ->and(WebhookEvent::sole()->duplicate_deliveries)->toBe(1)
        ->and($generation->user->refresh()->balance_nanos)->toBe(Nanodollars::fromDollars(1) - $generation->refresh()->price_nanos);
});

it('never charges twice even when the same outcome arrives under different events', function () {
    $generation = heldGeneration();

    sendWebhook($this, webhookEvent('evt_a', $generation, 'succeeded'));
    sendWebhook($this, webhookEvent('evt_b', $generation, 'succeeded'));

    expect($generation->creditTransactions()->where('type', TransactionType::Charge)->count())->toBe(1);
});

it('ignores a late processing event after the generation finished', function () {
    $generation = heldGeneration();

    sendWebhook($this, webhookEvent('evt_done', $generation, 'succeeded'));
    sendWebhook($this, webhookEvent('evt_late', $generation, 'processing'));

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

it('applies a succeeded event that arrives before the processing one', function () {
    $generation = heldGeneration();

    sendWebhook($this, webhookEvent('evt_2', $generation, 'succeeded'));
    sendWebhook($this, webhookEvent('evt_1', $generation, 'processing'));
    sendWebhook($this, webhookEvent('evt_0', $generation, 'queued'));

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

it('does not charge failed generations and releases the hold', function () {
    $generation = heldGeneration();

    sendWebhook($this, webhookEvent('evt_fail', $generation, 'failed'))->assertNoContent();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->price_nanos)->toBe(0)
        ->and($generation->error_code)->toBe('generation_failed')
        ->and($generation->user->balance_nanos)->toBe(Nanodollars::fromDollars(1));
});

it('matches a webhook that beats the create response by our metadata id', function () {
    $generation = heldGeneration(['status' => GenerationStatus::Pending, 'provider_id' => null, 'rates' => null]);

    sendWebhook($this, webhookEvent('evt_early', $generation, 'processing', ['id' => 'gen_EARLY']))->assertNoContent();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Processing)
        ->and($generation->provider_id)->toBe('gen_EARLY')
        ->and($generation->rates)->toBe(pricingFixture()['rates']);
});

it('bills at the rates fixed when the generation was created', function () {
    $generation = heldGeneration(['rates' => [...pricingFixture()['rates'], 'output_tokens' => '20.00']]);

    sendWebhook($this, webhookEvent('evt_rates', $generation, 'succeeded'));

    expect($generation->refresh()->provider_cost_nanos)->toBe(12 * 5_000 + 1100 * 20_000 + 800 * 12_500);
});

it('rejects requests with a bad signature', function () {
    $generation = heldGeneration();
    $event = webhookEvent('evt_forged', $generation, 'succeeded');

    sendWebhook($this, $event, WebhookSignature::header(json_encode($event), 'wrong', time()))->assertStatus(400);
    sendWebhook($this, $event, WebhookSignature::header(json_encode($event), WEBHOOK_SECRET, time() - 600))->assertStatus(400);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and(WebhookEvent::count())->toBe(0);
});

it('acknowledges ping events and events for unknown generations', function () {
    sendWebhook($this, ['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => ['object' => null]])->assertNoContent();

    $stranger = Generation::factory()->make(['uuid' => 'not-ours', 'provider_id' => 'gen_OTHER']);
    sendWebhook($this, webhookEvent('evt_other', $stranger, 'succeeded'))->assertNoContent();

    expect(WebhookEvent::count())->toBe(2);
});
