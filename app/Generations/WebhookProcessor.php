<?php

namespace App\Generations;

use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\ProviderGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookProcessor
{
    public function __construct(private readonly GenerationSync $sync) {}

    /** @param  array<string, mixed>  $event */
    public function handle(array $event): void
    {
        DB::transaction(function () use ($event) {
            $object = $event['data']['object'] ?? null;

            $isNew = WebhookEvent::query()->insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'provider_generation_id' => $object['id'] ?? null,
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]) === 1;

            if (! $isNew) {
                WebhookEvent::query()->where('event_id', $event['id'])->increment('duplicate_deliveries');

                return;
            }

            if (! str_starts_with($event['type'], 'generation.') || ! is_array($object)) {
                return;
            }

            $remote = ProviderGeneration::fromArray($object);
            $generation = $this->findGeneration($remote);

            if ($generation === null) {
                Log::warning('Pixelforge webhook for an unknown generation.', ['event' => $event['id'], 'generation' => $remote->id]);

                return;
            }

            $this->sync->apply($generation, $remote);
        });
    }

    private function findGeneration(ProviderGeneration $remote): ?Generation
    {
        return Generation::query()
            ->when(
                $remote->localUuid(),
                fn ($query, $uuid) => $query->where('uuid', $uuid),
                fn ($query) => $query->where('provider_id', $remote->id),
            )
            ->first();
    }
}
