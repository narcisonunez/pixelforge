<?php

namespace Database\Factories;

use App\Generations\GenerationStatus;
use App\Generations\Quality;
use App\Generations\Size;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Generation> */
class GenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid7(),
            'user_id' => User::factory(),
            'status' => GenerationStatus::Pending,
            'prompt' => fake()->sentence(),
            'size' => Size::Square,
            'quality' => Quality::Medium,
            'reference_images' => [],
            'markup_percent' => 25,
            'estimated_min_price_nanos' => 57_500_000,
            'estimated_max_price_nanos' => 86_250_000,
        ];
    }
}
