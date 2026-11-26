<?php

use App\Jobs\ProcessWebhookEventJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->retrieveAnswers = [];

    Http::fake([
        'pixelforge.promptedit.dev/v1/generations' => fn (Request $request) => Http::response(pixelforgeGeneration('queued', [
            'id' => "gen_{$request['metadata']['reference']}",
            'metadata' => $request['metadata'],
        ]), 202),
        'pixelforge.promptedit.dev/v1/generations/*' => fn (Request $request) => array_shift($this->retrieveAnswers[Str::afterLast($request->url(), '/')]),
    ]);
});

test('the reconcile command is scheduled every minute without overlapping itself', function (): void {
    $reconcile = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'generations:reconcile'));

    expect($reconcile->expression)->toBe('* * * * *')
        ->and($reconcile->withoutOverlapping)->toBeTrue();
});

test('a generation whose webhooks never arrive is finished by the scheduled command, and the next waiting one then goes out', function (): void {
    config(['services.pixelforge.concurrency' => 1]);
    $stuck = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);
    $waiting = Generation::factory()->for($this->user)->create();
    $this->retrieveAnswers[$stuck->provider_id] = [Http::response(pixelforgeGenerationOf($stuck, 'succeeded'))];

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    [$next, $finished] = generationsOnPage();

    expect($finished)->toMatchArray([
        'status' => 'successful',
        'price' => ['display' => '$0.3819', 'exact' => '0.381887500'],
    ])
        ->and(idempotencyKeysSent())->toBe([$waiting->reference])
        ->and($next)->toMatchArray(['status' => 'queued', 'canBeCancelled' => false]);
});

test('a generation synced less than two minutes ago is not asked about, and a final one never is', function (): void {
    Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subSeconds(119)]);
    Generation::factory()->for($this->user)->successful()->create(['synced_at' => now()->subMinutes(10), 'image_url_expires_at' => now()]);
    $finishedMeanwhile = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(2);

    postPixelforgeWebhook(pixelforgeEvent('generation.succeeded', pixelforgeGenerationOf($finishedMeanwhile, 'succeeded')))->assertOk();
    ProcessWebhookEventJob::dispatchSync(WebhookEvent::sole());
    runQueue();

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'GET');
});

test('a webhook event that was stored but never processed is processed by the command within the hour', function (): void {
    $tooOld = pixelforgeEvent('generation.succeeded', pixelforgeGeneration('succeeded'));
    postPixelforgeWebhook($tooOld)->assertOk();
    $this->travel(61)->minutes();

    $generation = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()]);

    postPixelforgeWebhook(pixelforgeEvent('generation.failed', pixelforgeGenerationOf($generation, 'failed')))->assertOk();
    DB::table('jobs')->delete();

    $this->travel(1)->minutes();
    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'failed',
        'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
    ])
        ->and(WebhookEvent::query()->firstWhere('event_id', $tooOld['id'])->processed_at)->toBeNull();
});

test('a waiting generation whose dispatch was lost goes out when the command runs', function (): void {
    $waiting = Generation::factory()->for($this->user)->create();

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(idempotencyKeysSent())->toBe([$waiting->reference])
        ->and(generationsOnPage()[0]['canBeCancelled'])->toBeFalse();
});

test('a rate limit answer to a sync pauses sending but not syncing, and sending resumes after the pause', function (): void {
    $this->travelTo('2026-11-25 22:00:00');
    $stuck = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);
    $waiting = Generation::factory()->for($this->user)->create();
    $this->retrieveAnswers[$stuck->provider_id] = [
        pixelforgeError('rate_limit_exceeded', 429, retryAfter: 30),
        Http::response(pixelforgeGenerationOf($stuck, 'queued', ['status' => 'processing', 'started_at' => '2026-11-25T21:57:10Z'])),
    ];

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'waitingLine' => 'Queued, resumes in 30 seconds',
        'waitingReason' => 'Pixelforge is at its per-minute limit.',
    ])
        ->and(idempotencyKeysSent())->toBe([]);

    $this->travel(10)->seconds();
    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[1]['status'])->toBe('processing')
        ->and(idempotencyKeysSent())->toBe([]);

    $this->travel(20)->seconds();
    runQueue();

    expect(idempotencyKeysSent())->toBe([$waiting->reference]);
});
