<?php

use App\Enums\ProviderError;
use App\Exceptions\ProviderException;
use App\Jobs\ProcessWebhookEventJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config([
        'queue.default' => 'database',
        'services.pixelforge.base_url' => 'https://pixelforge.promptedit.dev/v1',
        'services.pixelforge.api_key' => 'pf_test_key',
        'services.pixelforge.webhook_secret' => 'whsec_test',
    ]);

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

function referencesSent(): array
{
    return Http::recorded(fn (Request $request): bool => $request->method() === 'POST')
        ->map(fn (array $exchange): string => $exchange[0]->header('Idempotency-Key')[0])
        ->values()
        ->all();
}

function providerIdsAskedAbout(): array
{
    return Http::recorded(fn (Request $request): bool => $request->method() === 'GET')
        ->map(fn (array $exchange): string => Str::afterLast($exchange[0]->url(), '/'))
        ->values()
        ->all();
}

function queuedJobNames(): array
{
    return DB::table('jobs')
        ->orderBy('id')
        ->pluck('payload')
        ->map(fn (string $payload): string => class_basename(json_decode($payload, true)['displayName']))
        ->all();
}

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
    $this->retrieveAnswers[$stuck->provider_id] = [Http::response(pixelforgeGenerationOf($stuck, 'succeeded', [
        'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 0, 'output_tokens' => 1_100, 'reasoning_tokens' => 1_000, 'total_tokens' => 2_112],
    ]))];

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    [$next, $finished] = generationsOnPage();

    expect($finished)->toMatchArray([
        'status' => 'successful',
        'price' => ['display' => '$0.0707', 'exact' => '0.070700000'],
    ])
        ->and($stuck->fresh()->only(['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens']))->toBe([
            'input_text_tokens' => 12,
            'input_image_tokens' => 0,
            'output_tokens' => 1_100,
            'reasoning_tokens' => 1_000,
        ])
        ->and($stuck->fresh()->provider_cost->toDollars())->toBe('0.056560000')
        ->and(referencesSent())->toBe([$waiting->reference])
        ->and($next)->toMatchArray(['status' => 'queued', 'canBeCancelled' => false]);
});

test('a generation synced less than two minutes ago is not asked about, and a final one never is', function (): void {
    Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subSeconds(119)]);
    Generation::factory()->for($this->user)->successful()->create(['synced_at' => now()->subMinutes(10), 'image_url_expires_at' => now()]);
    $finishedMeanwhile = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect(queuedJobNames())->toBe(['SyncGenerationJob', 'SendGenerationsJob']);

    postPixelforgeWebhook(pixelforgeEvent('generation.succeeded', pixelforgeGenerationOf($finishedMeanwhile, 'succeeded')))->assertOk();
    ProcessWebhookEventJob::dispatchSync(WebhookEvent::sole());
    runQueue();

    expect(providerIdsAskedAbout())->toBe([]);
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

    expect(referencesSent())->toBe([$waiting->reference])
        ->and(generationsOnPage()[0]['canBeCancelled'])->toBeFalse();
});

test('a generation Pixelforge has no record of fails without a price and frees its slot', function (): void {
    Exceptions::fake();
    config(['services.pixelforge.concurrency' => 1]);
    $lost = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);
    $waiting = Generation::factory()->for($this->user)->create();
    $this->retrieveAnswers[$lost->provider_id] = [pixelforgeError('not_found', 404)];

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    [, $failed] = generationsOnPage();

    expect($failed)->toMatchArray([
        'status' => 'failed',
        'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
        'errorMessage' => 'Pixelforge has no record of this generation. It costs nothing; try submitting it again.',
    ])
        ->and(referencesSent())->toBe([$waiting->reference]);

    Exceptions::assertReported(fn (ProviderException $exception): bool => $exception->error === ProviderError::NotFound);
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
        ->and(referencesSent())->toBe([]);

    $this->travel(10)->seconds();
    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[1]['status'])->toBe('processing')
        ->and(referencesSent())->toBe([]);

    $this->travel(20)->seconds();
    runQueue();

    expect(referencesSent())->toBe([$waiting->reference]);
});
