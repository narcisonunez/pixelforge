<?php

namespace App\Console\Commands;

use App\Generations\FailureReason;
use App\Generations\GenerationStatus;
use App\Generations\GenerationSync;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;

#[Signature('pixelforge:reconcile {--limit=10}')]
#[Description('Poll Pixelforge for generations whose webhooks are late, and resubmit stuck ones')]
class ReconcileGenerations extends Command
{
    public const LOST_AFTER_MINUTES = 60;

    public function handle(PixelforgeClient $client, GenerationSync $sync): void
    {
        Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->where('updated_at', '<', now()->subMinutes(2))
            ->each(fn (Generation $generation) => SubmitGeneration::dispatch($generation));

        $stale = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->where('last_synced_at', '<', now()->subMinutes(2))
            ->orderBy('last_synced_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($stale as $generation) {
            try {
                $sync->apply($generation, $client->getGeneration($generation->provider_id));
            } catch (PixelforgeException|ConnectionException $e) {
                $this->warn("Could not refresh {$generation->uuid}: {$e->getMessage()}");

                if ($e instanceof PixelforgeException && $e->is(PixelforgeException::NOT_FOUND)
                    && $generation->created_at->lt(now()->subMinutes(self::LOST_AFTER_MINUTES))) {
                    $sync->failUnfinished($generation, FailureReason::Lost);

                    continue;
                }

                if ($e instanceof PixelforgeException && $e->isWaitForCapacity()) {
                    return;
                }
            }

            $generation->touch('last_synced_at');
        }
    }
}
