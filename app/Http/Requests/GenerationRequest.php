<?php

namespace App\Http\Requests;

use App\Generations\Quality;
use App\Generations\Size;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerationRequest extends FormRequest
{
    public const MAX_PROMPT_LENGTH = 4000;

    public const MAX_REFERENCE_IMAGES = 4;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:'.self::MAX_PROMPT_LENGTH],
            'size' => ['required', Rule::enum(Size::class)],
            'quality' => ['required', Rule::enum(Quality::class)],
            'reference_images' => ['array', 'max:'.self::MAX_REFERENCE_IMAGES],
            'reference_images.*' => ['required', 'url:http,https', 'max:2048', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reference_images.*.url' => 'Reference images must be http(s) URLs.',
            'reference_images.*.required' => 'Remove empty reference image fields.',
        ];
    }

    public function prompt(): string
    {
        return (string) $this->validated('prompt');
    }

    public function size(): Size
    {
        return Size::from($this->validated('size'));
    }

    public function quality(): Quality
    {
        return Quality::from($this->validated('quality'));
    }

    /** @return list<string> */
    public function referenceImages(): array
    {
        return array_values($this->validated('reference_images') ?? []);
    }
}
