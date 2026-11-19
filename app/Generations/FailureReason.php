<?php

namespace App\Generations;

enum FailureReason: string
{
    case GenerationFailed = 'generation_failed';
    case InternalError = 'internal_error';
    case ContentPolicy = 'content_policy_violation';
    case DailyLimit = 'daily_limit_exceeded';
    case Overloaded = 'overloaded';
    case NoCapacity = 'no_capacity';
    case Lost = 'lost';
    case Rejected = 'rejected';

    public static function fromProviderCode(?string $code): self
    {
        return self::tryFrom((string) $code) ?? self::Rejected;
    }

    public function message(): string
    {
        return match ($this) {
            self::GenerationFailed => "The model couldn't produce an image for this prompt. Try rephrasing it.",
            self::InternalError => 'Pixelforge hit an internal error while generating. Retrying usually works.',
            self::ContentPolicy => "Pixelforge's content policy rejected this prompt.",
            self::DailyLimit => 'The daily generation limit has been reached. It resets at midnight UTC.',
            self::Overloaded => 'Pixelforge is overloaded and kept refusing the request. Please try again in a few minutes.',
            self::NoCapacity => 'Pixelforge had no free capacity for over an hour. Please try again.',
            self::Lost => 'Pixelforge no longer has a record of this generation. Please try again.',
            self::Rejected => "Pixelforge rejected the request. We've been notified.",
        };
    }

    public function isRetryable(): bool
    {
        return in_array($this, [self::InternalError, self::Overloaded, self::NoCapacity, self::GenerationFailed, self::Lost], true);
    }
}
