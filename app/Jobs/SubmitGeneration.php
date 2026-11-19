<?php

namespace App\Jobs;

use App\Generations\FailureReason;
use App\Generations\GenerationStatus;
use App\Generations\GenerationSync;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class SubmitGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const MAX_OVERLOADED_ATTEMPTS = 5;

    public int $tries = 0;

    public int $uniqueFor = 3600;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Generation $generation) {}

    public function uniqueId(): string
    {
        return $this->generation->uuid;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    public function handle(PixelforgeClient $client, GenerationSync $sync): void
    {
        $generation = $this->generation->fresh();

        if ($generation?->status !== GenerationStatus::Pending) {
            return;
        }

        if ($this->atConcurrencyLimit()) {
            $this->release(5);

            return;
        }

        $generation->increment('submit_attempts');

        try {
            $sync->apply($generation, $client->createGeneration($generation));
        } catch (PixelforgeException $e) {
            $this->handleRejection($generation, $e, $sync);
        } catch (ConnectionException) {
            $generation->update(['submission_uncertain' => true]);
            $this->release($this->retryDelay($generation));
        }
    }

    public function failed(?Throwable $exception): void
    {
        $generation = $this->generation->fresh();

        if ($generation && ! $generation->submission_uncertain) {
            app(GenerationSync::class)->failBeforeAcceptance($generation, FailureReason::NoCapacity);
        }
    }

    private function handleRejection(Generation $generation, PixelforgeException $e, GenerationSync $sync): void
    {
        if ($e->isWaitForCapacity()) {
            $this->release($e->retryAfter ?? 5);

            return;
        }

        if ($e->is(PixelforgeException::OVERLOADED)) {
            $generation->increment('overloaded_responses');

            if ($generation->overloaded_responses < self::MAX_OVERLOADED_ATTEMPTS || $generation->submission_uncertain) {
                $this->release($this->retryDelay($generation, $e->retryAfter));
            } else {
                $sync->failBeforeAcceptance($generation, FailureReason::Overloaded);
            }

            return;
        }

        if (! $e->nothingWasCreated()) {
            $generation->update(['submission_uncertain' => true]);
            $this->release($this->retryDelay($generation));

            return;
        }

        if (! in_array($e->errorCode, [FailureReason::ContentPolicy->value, FailureReason::DailyLimit->value], true)) {
            report($e);
        }

        $sync->failBeforeAcceptance($generation, FailureReason::fromProviderCode($e->errorCode));
    }

    private function atConcurrencyLimit(): bool
    {
        return Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->count() >= config('services.pixelforge.max_concurrent_generations');
    }

    private function retryDelay(Generation $generation, ?int $retryAfter = null): int
    {
        return min(60, max($retryAfter ?? 2, 2 ** $generation->submit_attempts));
    }
}
