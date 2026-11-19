<?php

use App\Pixelforge\WebhookSignature;

it('accepts a correctly signed, recent payload', function () {
    $header = WebhookSignature::header('{"id":"evt_1"}', 'secret', 1_000);

    expect((new WebhookSignature('secret'))->isValid('{"id":"evt_1"}', $header, now: 1_100))->toBeTrue();
});

it('rejects tampered, stale, unsigned or misconfigured requests', function (?string $secret, string $payload, ?string $header, int $now) {
    expect((new WebhookSignature($secret))->isValid($payload, $header, $now))->toBeFalse();
})->with([
    'tampered body' => ['secret', '{"id":"evt_2"}', WebhookSignature::header('{"id":"evt_1"}', 'secret', 1_000), 1_000],
    'wrong secret' => ['secret', '{}', WebhookSignature::header('{}', 'other', 1_000), 1_000],
    'replayed too late' => ['secret', '{}', WebhookSignature::header('{}', 'secret', 1_000), 1_301],
    'missing header' => ['secret', '{}', null, 1_000],
    'no secret configured' => [null, '{}', WebhookSignature::header('{}', '', 1_000), 1_000],
]);
