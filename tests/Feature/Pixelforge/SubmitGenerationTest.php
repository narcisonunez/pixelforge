<?php

use App\Billing\CreditLedger;
use App\Generations\FailureReason;
use App\Generations\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function pendingGeneration(): Generation
{
    $generation = Generation::factory()->create();
    app(CreditLedger::class)->hold($generation, $generation->estimated_max_price_nanos);

    return $generation;
}

function runSubmission(Generation $generation): SubmitGeneration
{
    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

function pixelforgeError(int $status, string $code, ?int $retryAfter = null): mixed
{
    return Http::response(
        ['error' => ['type' => 'x', 'code' => $code, 'message' => $code]],
        $status,
        $retryAfter ? ['Retry-After' => (string) $retryAfter] : [],
    );
}

it('submits with an idempotency key and our id in the metadata', function () {
    $generation = pendingGeneration();
    Http::fake([PIXELFORGE.'/generations' => Http::response(providerGeneration($generation, 'queued'), 202)]);

    runSubmission($generation)->assertNotReleased();

    Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key')[0] === $generation->uuid
        && $request['metadata'] === ['generation_uuid' => $generation->uuid]
        && ! array_key_exists('user_id', $request->data()));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->provider_id)->toStartWith('gen_')
        ->and($generation->rates)->toBe(pricingFixture()['rates']);
});

it('waits for capacity when Pixelforge is at its limits', function (string $code) {
    $generation = pendingGeneration();
    Http::fake([PIXELFORGE.'/generations' => pixelforgeError(429, $code, 7)]);

    runSubmission($generation)->assertReleased(7);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending);
})->with(['rate_limit_exceeded', 'concurrency_limit_exceeded']);

it('does not call Pixelforge while our own generations fill every slot', function () {
    Generation::factory()->count(3)->create(['status' => GenerationStatus::Processing]);
    $generation = pendingGeneration();
    Http::fake();

    runSubmission($generation)->assertReleased(5);

    Http::assertNothingSent();
});

it('backs off on overload and gives up after a few attempts, for free', function () {
    $generation = pendingGeneration();
    $balanceBefore = $generation->user->balance_nanos;
    Http::fake([PIXELFORGE.'/generations' => pixelforgeError(503, 'overloaded', 2)]);

    foreach (range(1, SubmitGeneration::MAX_OVERLOADED_ATTEMPTS - 1) as $attempt) {
        runSubmission($generation)->assertReleased();
    }
    runSubmission($generation)->assertNotReleased();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe(FailureReason::Overloaded->value)
        ->and($generation->price_nanos)->toBe(0)
        ->and($generation->user->balance_nanos)->toBe($balanceBefore + $generation->estimated_max_price_nanos);
});

it('fails immediately and refunds the hold when the prompt is rejected', function () {
    $generation = pendingGeneration();
    Http::fake([PIXELFORGE.'/generations' => pixelforgeError(400, 'content_policy_violation')]);

    runSubmission($generation)->assertNotReleased();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('content_policy_violation')
        ->and($generation->user->balance_nanos)->toBe(0);
});

it('keeps retrying with the same key when the outcome of a request is unknown', function () {
    $generation = pendingGeneration();
    Http::fake([PIXELFORGE.'/generations' => fn () => throw new ConnectionException('timeout')]);

    runSubmission($generation)->assertReleased();

    expect($generation->refresh()->submission_uncertain)->toBeTrue();

    (new SubmitGeneration($generation))->failed(null);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending);
});

it('adopts whatever state Pixelforge already reached on an idempotent replay', function () {
    $generation = pendingGeneration();
    Http::fake([PIXELFORGE.'/generations' => Http::response(providerGeneration($generation, 'succeeded'), 202, ['Idempotent-Replayed' => 'true'])]);

    runSubmission($generation);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->price_nanos)->toBeGreaterThan(0);
});

it('runs end to end through the queue', function () {
    $generation = pendingGeneration();
    Http::fake([PIXELFORGE.'/generations' => Http::response(providerGeneration($generation, 'queued'), 202)]);

    SubmitGeneration::dispatch($generation);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
});

it('only counts overloaded replies towards the overload limit', function () {
    $generation = pendingGeneration();
    $generation->update(['submit_attempts' => 4]);
    Http::fake([PIXELFORGE.'/generations' => pixelforgeError(503, 'overloaded', 2)]);

    runSubmission($generation)->assertReleased();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending)
        ->and($generation->overloaded_responses)->toBe(1);
});

it('stops quietly when the generation was deleted with its user', function () {
    $generation = pendingGeneration();
    $generation->user->delete();
    Http::fake();

    runSubmission($generation)->assertNotReleased();
    (new SubmitGeneration($generation))->failed(null);

    Http::assertNothingSent();
});
