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
        'pixelforge.promptedit.dev/v1/generations/*' => fn (Request $request) => array_shift($this->retrieveAnswers[Str::afterLast($request->url(), '/')]),
    ]);
});

test('the reconcile command is scheduled every minute without overlapping itself', function (): void {
    $reconcile = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'generations:reconcile'));

    expect($reconcile->expression)->toBe('* * * * *')
        ->and($reconcile->withoutOverlapping)->toBeTrue();
});

test('a generation whose webhooks never arrive is finished by the scheduled command', function (): void {
    $stuck = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);
    $this->retrieveAnswers[$stuck->provider_id] = [Http::response(pixelforgeGenerationOf($stuck, 'succeeded'))];

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'successful',
        'price' => ['display' => '$0.3819', 'exact' => '0.381887500'],
    ]);
});

test('a generation synced less than two minutes ago is not asked about, and a final one never is', function (): void {
    Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subSeconds(119)]);
    Generation::factory()->for($this->user)->successful()->create(['synced_at' => now()->subMinutes(10), 'image_url_expires_at' => now()]);
    $finishedMeanwhile = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(1);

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

test('a poll beyond the provider rate limit is dropped without failing and succeeds on a later run', function (): void {
    config(['services.pixelforge.requests_per_minute' => 1]);
    $first = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);
    $second = Generation::factory()->for($this->user)->sent()->create(['synced_at' => now()->subMinutes(3)]);
    $this->retrieveAnswers[$first->provider_id] = [Http::response(pixelforgeGenerationOf($first, 'succeeded'))];
    $this->retrieveAnswers[$second->provider_id] = [Http::response(pixelforgeGenerationOf($second, 'succeeded'))];

    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    [$secondOnPage, $firstOnPage] = generationsOnPage();

    expect($firstOnPage['status'])->toBe('successful')
        ->and($secondOnPage['status'])->toBe('queued')
        ->and(DB::table('jobs')->count())->toBe(0);

    $this->travel(61)->seconds();
    $this->artisan('generations:reconcile')->assertSuccessful();
    runQueue();

    expect(generationsOnPage()[0]['status'])->toBe('successful');
});
