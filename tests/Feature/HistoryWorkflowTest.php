<?php

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('the history shows the newest ten generations and the older ones on the next page', function (): void {
    Generation::factory()->for($this->user)->count(11)
        ->sequence(fn (Sequence $sequence): array => ['prompt' => "Image {$sequence->index}"])
        ->create();

    $firstPage = $this->get(route('generations.index'))->assertOk()->inertiaProps('generations');

    expect(array_column($firstPage['data'], 'prompt'))->toBe(array_map(fn (int $index): string => "Image {$index}", range(10, 1)))
        ->and($firstPage['last_page'])->toBe(2)
        ->and(array_column($this->get(route('generations.index', ['page' => 2]))->inertiaProps('generations.data'), 'prompt'))->toBe(['Image 0']);
});

test("each generation shows its price once final and Pixelforge's image only until its link expires", function (): void {
    Generation::factory()->for($this->user)->processing()->create();
    Generation::factory()->for($this->user)->successful()->create();
    Generation::factory()->for($this->user)->successful()->create(['image_url_expires_at' => now()]);
    Generation::factory()->for($this->user)->failed()->create();

    [$failed, $expired, $successful, $processing] = $this->get(route('generations.index'))->inertiaProps('generations.data');

    expect($processing)->toMatchArray(['isFinal' => false, 'price' => null, 'imageUrl' => null])
        ->and($successful)->toMatchArray([
            'isFinal' => true,
            'price' => ['display' => '$0.0707', 'exact' => '0.070700000'],
            'imageUrl' => 'https://pixelforge.promptedit.dev/images/example.png',
        ])
        ->and($expired['imageUrl'])->toBeNull()
        ->and($failed)->toMatchArray([
            'isFinal' => true,
            'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
            'imageUrl' => null,
        ]);
});

test('polling reloads only the history, on the page the user is reading, with fresh statuses', function (): void {
    [$oldest] = Generation::factory()->for($this->user)->count(11)->create();

    $this->get(route('generations.index', ['page' => 2]))
        ->assertInertia(function (Assert $page) use ($oldest): void {
            $oldest->update(['status' => GenerationStatus::Processing]);

            $page->reloadOnly('generations', fn (Assert $reload) => $reload
                ->missing('sizes')
                ->where('generations.current_page', 2)
                ->where('generations.data.0.status', 'processing'));
        });
});
