<?php

namespace Database\Factories;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'pixelforge',
            'status' => GenerationStatus::Queued,
            'prompt' => fake()->sentence(),
            'size' => GenerationSize::Square,
            'quality' => GenerationQuality::Medium,
            'reference_images' => [],
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'markup_bps' => 2_500,
            'estimate' => Money::fromDollars('0.086337500'),
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (): array => [
            'provider_id' => 'gen_'.Str::ulid(),
            'submitted_at' => now(),
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Processing,
            'provider_id' => 'gen_'.Str::ulid(),
            'submitted_at' => now(),
            'started_at' => now(),
        ]);
    }

    public function successful(): static
    {
        return $this->processing()->state(fn (): array => [
            'status' => GenerationStatus::Successful,
            'input_text_tokens' => 12,
            'input_image_tokens' => 0,
            'output_tokens' => 1_100,
            'reasoning_tokens' => 1_000,
            'provider_cost' => Money::fromDollars('0.056560000'),
            'price' => Money::fromDollars('0.070700000'),
            'image_url' => 'https://pixelforge.promptedit.dev/images/example.png',
            'image_url_expires_at' => now()->addDay(),
            'completed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => GenerationStatus::Failed,
            'error_code' => 'content_policy_violation',
            'error_message' => "Pixelforge rejected this prompt. You weren't charged.",
            'provider_cost' => Money::zero(),
            'price' => Money::zero(),
            'completed_at' => now(),
        ]);
    }
}
