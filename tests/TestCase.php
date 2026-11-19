<?php

namespace Tests;

use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\WebhookSignature;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->app->instance(PixelforgeClient::class, new PixelforgeClient('https://pixelforge.test/v1', 'pf_test'));
        $this->app->instance(WebhookSignature::class, new WebhookSignature('whsec_test'));
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
