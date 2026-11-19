<?php

namespace App\Pixelforge;

use App\Billing\TokenUsage;
use App\Generations\GenerationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final readonly class ProviderGeneration
{
    /**
     * @param  array<string, string>  $metadata
     * @param  array<string, string>  $rates
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public array $metadata,
        public array $rates,
        public ?TokenUsage $usage,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /** @param  array<string, mixed>  $object */
    public static function fromArray(array $object): self
    {
        return new self(
            id: $object['id'],
            status: GenerationStatus::from($object['status']),
            metadata: $object['metadata'] ?? [],
            rates: $object['rates'],
            usage: isset($object['usage']) ? TokenUsage::fromArray($object['usage']) : null,
            imageUrl: $object['image_url'] ?? null,
            imageUrlExpiresAt: self::date($object['image_url_expires_at'] ?? null),
            errorCode: $object['error']['code'] ?? null,
            errorMessage: $object['error']['message'] ?? null,
            startedAt: self::date($object['started_at'] ?? null),
            completedAt: self::date($object['completed_at'] ?? null),
        );
    }

    public function localUuid(): ?string
    {
        $uuid = $this->metadata[PixelforgeClient::METADATA_KEY] ?? null;

        return Str::isUuid($uuid) ? $uuid : null;
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc();
    }
}
