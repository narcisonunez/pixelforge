<?php

namespace App\Http\Resources;

use App\Billing\Nanodollars;
use App\Generations\FailureReason;
use App\Generations\GenerationStatus;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $succeeded = $this->status === GenerationStatus::Succeeded;

        return [
            'id' => $this->uuid,
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_images,
            'status' => $this->status->value,
            'estimated_min_price' => Nanodollars::toDecimal($this->estimated_min_price_nanos),
            'estimated_max_price' => Nanodollars::toDecimal($this->estimated_max_price_nanos),
            'price' => $this->price_nanos === null ? null : Nanodollars::toDecimal($this->price_nanos),
            'tokens' => $succeeded ? [
                'input_text' => $this->input_text_tokens,
                'input_image' => $this->input_image_tokens,
                'output' => $this->output_tokens,
                'reasoning' => $this->reasoning_tokens,
            ] : null,
            'image_url' => $this->imageIsAvailable() ? $this->image_url : null,
            'image_expired' => $succeeded && ! $this->imageIsAvailable(),
            'error_message' => $this->error_message,
            'retryable' => $this->error_code !== null && FailureReason::tryFrom($this->error_code)?->isRetryable(),
            'submit_attempts' => $this->submit_attempts,
            'created_at' => $this->created_at->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
