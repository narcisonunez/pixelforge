<?php

namespace App\Pixelforge;

use App\Models\Generation;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PixelforgeClient
{
    public const METADATA_KEY = 'generation_uuid';

    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
    ) {}

    /**
     * @throws PixelforgeException
     * @throws ConnectionException
     */
    public function createGeneration(Generation $generation): ProviderGeneration
    {
        $response = $this->request()
            ->withHeader('Idempotency-Key', $generation->uuid)
            ->post('generations', [
                'prompt' => $generation->prompt,
                'size' => $generation->size->value,
                'quality' => $generation->quality->value,
                'reference_images' => $generation->reference_images,
                'metadata' => [self::METADATA_KEY => $generation->uuid],
            ]);

        return ProviderGeneration::fromArray($this->json($response));
    }

    /**
     * @throws PixelforgeException
     * @throws ConnectionException
     */
    public function getGeneration(string $id): ProviderGeneration
    {
        return ProviderGeneration::fromArray($this->json($this->request()->get("generations/{$id}")));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     * @throws ConnectionException
     */
    public function pricing(): array
    {
        return $this->json(Http::baseUrl($this->baseUrl)->acceptJson()->timeout(10)->get('pricing'));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     * @throws ConnectionException
     */
    public function usage(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        return $this->json($this->request()->get('usage', [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ]));
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withToken((string) $this->apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        if ($response->successful()) {
            return $response->json();
        }

        throw PixelforgeException::fromResponse($response);
    }
}
