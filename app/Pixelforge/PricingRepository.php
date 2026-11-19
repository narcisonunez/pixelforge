<?php

namespace App\Pixelforge;

use App\Billing\PricingCatalog;
use Illuminate\Support\Facades\Cache;

class PricingRepository
{
    public function __construct(private readonly PixelforgeClient $client) {}

    public function current(): PricingCatalog
    {
        $pricing = Cache::flexible('pixelforge.pricing', [300, 86_400], fn () => $this->client->pricing());

        return PricingCatalog::fromArray($pricing);
    }
}
