<?php

use App\Jobs\StoreGenerationImageJob;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config([
        'queue.default' => 'database',
        'services.pixelforge.webhook_secret' => 'whsec_test',
    ]);

    $this->freezeSecond();
    Storage::fake('public');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->imageAnswers = [];

    Http::fake([
        'pixelforge.promptedit.dev/images/*' => fn () => array_shift($this->imageAnswers)
            ?? Http::response(file_get_contents(__DIR__.'/../Fixtures/pixelforge/image.png'), 200, ['Content-Type' => 'image/png']),
    ]);
});

function imageSuccessEvent(Generation $generation, int $linkValidForHours = 24): array
{
    return pixelforgeEvent('generation.succeeded', pixelforgeGenerationOf($generation, 'succeeded', [
        'image_url' => "https://pixelforge.promptedit.dev/images/{$generation->provider_id}.png?expires=1764180000&signature=0b1c",
        'image_url_expires_at' => now()->addHours($linkValidForHours)->toIso8601ZuluString(),
    ]));
}

function imageDownloads(): int
{
    return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/images/'))->count();
}

test("a generation that becomes successful has its image copied, and the page shows our copy even after Pixelforge's link expires", function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();

    postPixelforgeWebhook(imageSuccessEvent($generation))->assertOk();
    runQueue();

    $storedPath = "{$generation->fresh()->getFirstMedia('image')->uuid}/{$generation->reference}.png";

    Storage::disk('public')->assertExists($storedPath);

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'successful',
        'imageUrl' => Storage::disk('public')->url($storedPath),
    ]);

    $this->travel(25)->hours();

    expect(generationsOnPage()[0]['imageUrl'])->toBe(Storage::disk('public')->url($storedPath));
});

test("while the copy has not happened the page shows Pixelforge's link and the price, and the scheduled command copies the image later", function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();
    $this->imageAnswers = [Http::response('', 500)];

    postPixelforgeWebhook(imageSuccessEvent($generation))->assertOk();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'successful',
        'price' => ['display' => '$0.3819', 'exact' => '0.381887500'],
        'imageUrl' => "https://pixelforge.promptedit.dev/images/{$generation->provider_id}.png?expires=1764180000&signature=0b1c",
    ]);

    $this->travel(1)->minutes();
    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[0]['imageUrl'])->toBe(Storage::disk('public')->url("{$generation->fresh()->getFirstMedia('image')->uuid}/{$generation->reference}.png"));
});

test("once Pixelforge's link has expired without a copy, nothing is downloaded and the page shows no image", function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();
    $this->imageAnswers = [Http::response('', 500)];

    postPixelforgeWebhook(imageSuccessEvent($generation, linkValidForHours: 1))->assertOk();
    runQueue();

    $this->travel(2)->hours();
    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(imageDownloads())->toBe(1)
        ->and(generationsOnPage()[0]['imageUrl'])->toBeNull();
});

test('delivering the success twice, or running the copy twice, stores one file', function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();
    $event = imageSuccessEvent($generation);

    postPixelforgeWebhook($event)->assertOk();
    postPixelforgeWebhook($event, deliveryAttempt: 2)->assertOk();
    runQueue();

    StoreGenerationImageJob::dispatch($generation);
    runQueue();

    expect(imageDownloads())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1);
});
