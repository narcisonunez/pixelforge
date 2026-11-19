<?php

namespace App\Pixelforge;

use Illuminate\Http\Client\Response;
use RuntimeException;

class PixelforgeException extends RuntimeException
{
    public const RATE_LIMIT_EXCEEDED = 'rate_limit_exceeded';

    public const CONCURRENCY_LIMIT_EXCEEDED = 'concurrency_limit_exceeded';

    public const DAILY_LIMIT_EXCEEDED = 'daily_limit_exceeded';

    public const OVERLOADED = 'overloaded';

    public const NOT_FOUND = 'not_found';

    public function __construct(
        public readonly int $status,
        public readonly ?string $errorCode,
        string $message,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error') ?? [];
        $retryAfter = $response->header('Retry-After');

        return new self(
            status: $response->status(),
            errorCode: $error['code'] ?? null,
            message: $error['message'] ?? "Pixelforge responded with HTTP {$response->status()}.",
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    public function is(string $code): bool
    {
        return $this->errorCode === $code;
    }

    public function isWaitForCapacity(): bool
    {
        return $this->is(self::RATE_LIMIT_EXCEEDED) || $this->is(self::CONCURRENCY_LIMIT_EXCEEDED);
    }

    public function nothingWasCreated(): bool
    {
        return $this->status >= 400 && $this->status < 500 || $this->is(self::OVERLOADED);
    }
}
