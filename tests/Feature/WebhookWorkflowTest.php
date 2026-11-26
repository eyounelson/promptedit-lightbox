<?php

use App\Jobs\ProcessWebhookEventJob;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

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
});

function pixelforgeGenerationOf(Generation $generation, string $status, array $attributes = []): array
{
    return pixelforgeGeneration($status, [
        'id' => $generation->provider_id,
        'metadata' => ['reference' => $generation->reference],
        ...$attributes,
    ]);
}

test('a generation goes from queued to processing to successful through signed events', function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();

    postPixelforgeWebhook(pixelforgeEvent('generation.processing', pixelforgeGenerationOf($generation, 'queued', [
        'status' => 'processing',
        'started_at' => '2026-11-25T14:03:13Z',
    ])))->assertOk();
    runQueue();

    expect(generationsOnPage()[0]['status'])->toBe('processing');

    postPixelforgeWebhook(pixelforgeEvent('generation.succeeded', pixelforgeGenerationOf($generation, 'succeeded', [
        'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 0, 'output_tokens' => 1_100, 'reasoning_tokens' => 1_000, 'total_tokens' => 2_112],
        'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
    ])))->assertOk();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'successful',
        'price' => ['display' => '$0.0707', 'exact' => '0.070700000'],
        'imageUrl' => 'https://pixelforge.promptedit.dev/images/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K.png?expires=1762351409&signature=0b1c',
    ])
        ->and($generation->fresh()->only(['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens']))->toBe([
            'input_text_tokens' => 12,
            'input_image_tokens' => 0,
            'output_tokens' => 1_100,
            'reasoning_tokens' => 1_000,
        ])
        ->and($generation->fresh()->provider_cost->toDollars())->toBe('0.056560000');
});

test('a webhook that is not signed by Pixelforge just now is refused and nothing is stored', function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();
    $event = pixelforgeEvent('generation.failed', pixelforgeGenerationOf($generation, 'failed'));
    $body = json_encode($event, JSON_UNESCAPED_SLASHES);

    postPixelforgeWebhook($event, signature: pixelforgeSignature($body, secret: 'whsec_other'))->assertBadRequest();
    postPixelforgeWebhook($event, body: str_replace('internal_error', 'generation_failed', $body), signature: pixelforgeSignature($body))->assertBadRequest();
    postPixelforgeWebhook($event, signature: pixelforgeSignature($body, now()->subSeconds(301)->getTimestamp()))->assertBadRequest();
    postPixelforgeWebhook($event, signature: pixelforgeSignature($body, now()->addSeconds(301)->getTimestamp()))->assertBadRequest();

    config(['services.pixelforge.webhook_secret' => null]);

    postPixelforgeWebhook($event, signature: pixelforgeSignature($body, secret: ''))->assertBadRequest();

    $this->assertDatabaseEmpty('webhook_events');
});

test('a failed event delivered twice is stored once, applied once, and costs nothing', function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();
    $event = pixelforgeEvent('generation.failed', pixelforgeGenerationOf($generation, 'failed'));

    postPixelforgeWebhook($event)->assertOk();
    postPixelforgeWebhook($event, deliveryAttempt: 2)->assertOk();

    expect(DB::table('jobs')->count())->toBe(1);

    runQueue();

    expect(WebhookEvent::sole()->only(['event_id', 'name', 'delivery_attempt']))->toBe([
        'event_id' => $event['id'],
        'name' => 'generation.failed',
        'delivery_attempt' => 1,
    ])
        ->and(array_keys(WebhookEvent::sole()->headers))->toEqualCanonicalizing([
            'user-agent',
            'pixelforge-event-id',
            'pixelforge-event-type',
            'pixelforge-delivery-attempt',
            'pixelforge-signature',
        ])
        ->and(generationsOnPage()[0])->toMatchArray([
            'status' => 'failed',
            'price' => ['display' => '$0.0000', 'exact' => '0.000000000'],
            'errorMessage' => 'Something went wrong on our side while generating. You were not charged; please retry.',
        ]);
});

test('a processing event that arrives after the success does not move the generation back', function (): void {
    $generation = Generation::factory()->for($this->user)->sent()->create();

    postPixelforgeWebhook(pixelforgeEvent('generation.succeeded', pixelforgeGenerationOf($generation, 'succeeded')))->assertOk();
    postPixelforgeWebhook(pixelforgeEvent('generation.processing', pixelforgeGenerationOf($generation, 'queued', [
        'status' => 'processing',
        'started_at' => '2026-11-25T14:03:13Z',
    ])))->assertOk();
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'successful',
        'price' => ['display' => '$0.3819', 'exact' => '0.381887500'],
    ]);
});

test('a webhook that arrives before the create request returns is applied, and the late answer does not undo it', function (): void {
    Http::fake([
        'pixelforge.promptedit.dev/v1/pricing' => Http::response(pixelforgeFixture('pricing')),
        'pixelforge.promptedit.dev/v1/generations' => function (Request $request) {
            $reference = $request['metadata']['reference'];
            $created = pixelforgeGeneration('queued', ['id' => "gen_{$reference}", 'metadata' => ['reference' => $reference]]);

            postPixelforgeWebhook(pixelforgeEvent('generation.processing', [
                ...$created,
                'status' => 'processing',
                'started_at' => '2026-11-25T14:03:13Z',
            ]))->assertOk();
            ProcessWebhookEventJob::dispatchSync(WebhookEvent::sole());

            return Http::response($created, 202);
        },
    ]);

    $this->post(route('generations.store'), ['prompt' => 'A lighthouse on a cliff at dawn, oil painting'])
        ->assertRedirect(route('generations.index'));
    runQueue();

    expect(generationsOnPage()[0])->toMatchArray([
        'status' => 'processing',
        'canBeCancelled' => false,
    ]);
});

test('an event for a generation we do not know and a ping are answered and change nothing', function (): void {
    Generation::factory()->for($this->user)->sent()->create();
    $strangersEvent = pixelforgeEvent('generation.succeeded', pixelforgeGeneration('succeeded'));

    postPixelforgeWebhook($strangersEvent)->assertOk();
    postPixelforgeWebhook(pixelforgeEvent('ping'))->assertOk();
    runQueue();

    expect(WebhookEvent::sole()->event_id)->toBe($strangersEvent['id'])
        ->and(WebhookEvent::sole()->processed_at)->not->toBeNull()
        ->and(generationsOnPage()[0]['status'])->toBe('queued');
});

test('webhooks for a provider we do not use are not found', function (): void {
    $this->postJson(route('webhook.events', 'stripe'), pixelforgeEvent('generation.succeeded'))->assertNotFound();
});
