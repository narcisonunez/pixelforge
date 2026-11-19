<?php

namespace App\Generations;

use App\Billing\CreditLedger;
use App\Billing\Pricing;
use App\Billing\Rates;
use App\Models\Generation;
use App\Pixelforge\ProviderGeneration;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerationSync
{
    public function __construct(private readonly CreditLedger $ledger) {}

    public function apply(Generation $generation, ProviderGeneration $remote): Generation
    {
        return DB::transaction(function () use ($generation, $remote) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($generation->status->isFinal() || $remote->status->rank() < $generation->status->rank()) {
                return $generation;
            }

            $generation->fill([
                'provider_id' => $generation->provider_id ?? $remote->id,
                'rates' => $generation->rates ?? $remote->rates,
                'submitted_at' => $generation->submitted_at ?? now(),
                'started_at' => $remote->startedAt ?? $generation->started_at,
                'last_synced_at' => now(),
            ]);

            match ($remote->status) {
                GenerationStatus::Succeeded => $this->succeed($generation, $remote),
                GenerationStatus::Failed => $this->fail($generation, FailureReason::fromProviderCode($remote->errorCode), $remote->completedAt),
                default => $generation->status = $remote->status,
            };

            $generation->save();

            return $generation;
        });
    }

    public function failBeforeAcceptance(Generation $generation, FailureReason $reason): Generation
    {
        return $this->failLocally($generation, $reason, fn (Generation $locked) => $locked->status === GenerationStatus::Pending);
    }

    public function failUnfinished(Generation $generation, FailureReason $reason): Generation
    {
        return $this->failLocally($generation, $reason, fn (Generation $locked) => ! $locked->status->isFinal());
    }

    /** @param  callable(Generation): bool  $canFail */
    private function failLocally(Generation $generation, FailureReason $reason, callable $canFail): Generation
    {
        return DB::transaction(function () use ($generation, $reason, $canFail) {
            $generation = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if (! $canFail($generation)) {
                return $generation;
            }

            $this->fail($generation, $reason, now());
            $generation->save();

            return $generation;
        });
    }

    private function succeed(Generation $generation, ProviderGeneration $remote): void
    {
        $usage = $remote->usage;
        $cost = Pricing::providerCost($usage, Rates::fromArray($generation->rates));
        $price = Pricing::priceWithMarkup($cost, $generation->markup_percent);

        $generation->fill([
            'status' => GenerationStatus::Succeeded,
            ...$usage->toArray(),
            'provider_cost_nanos' => $cost,
            'price_nanos' => $price,
            'image_url' => $remote->imageUrl,
            'image_url_expires_at' => $remote->imageUrlExpiresAt,
            'completed_at' => $remote->completedAt,
        ]);

        $this->ledger->charge($generation, $price);

        if ($price > $generation->estimated_max_price_nanos) {
            Log::warning('Generation cost more than its estimated maximum.', [
                'generation' => $generation->uuid,
                'price_nanos' => $price,
                'estimated_max_price_nanos' => $generation->estimated_max_price_nanos,
            ]);
        }
    }

    private function fail(Generation $generation, FailureReason $reason, ?CarbonInterface $completedAt): void
    {
        $generation->fill([
            'status' => GenerationStatus::Failed,
            'provider_cost_nanos' => 0,
            'price_nanos' => 0,
            'error_code' => $reason->value,
            'error_message' => $reason->message(),
            'completed_at' => $completedAt ?? now(),
        ]);

        $this->ledger->releaseHold($generation);
    }
}
