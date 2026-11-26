<?php

use App\Models\Generation;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

function pixelforgeFixture(string $name): array
{
    return File::json(__DIR__."/Fixtures/pixelforge/{$name}.json", JSON_THROW_ON_ERROR);
}

function pixelforgeGeneration(string $status, array $attributes = []): array
{
    return [...pixelforgeFixture("generation-{$status}"), ...$attributes];
}

function pixelforgeGenerationOf(Generation $generation, string $status, array $attributes = []): array
{
    return pixelforgeGeneration($status, [
        'id' => $generation->provider_id,
        'metadata' => ['reference' => $generation->reference],
        ...$attributes,
    ]);
}

function pixelforgeError(string $code, int $status, ?int $retryAfter = null): PromiseInterface
{
    return Http::response(
        ['error' => ['code' => $code, 'message' => "Pixelforge refused the request with {$code}."]],
        $status,
        array_filter(['Retry-After' => $retryAfter]),
    );
}

function pixelforgeEvent(string $type, array $generation = []): array
{
    return [
        'id' => 'evt_'.Str::ulid(),
        'object' => 'event',
        'type' => $type,
        'created_at' => now()->toIso8601ZuluString(),
        'data' => ['object' => $generation],
    ];
}

function pixelforgeSignature(string $body, ?int $timestamp = null, ?string $secret = null): string
{
    $timestamp ??= now()->getTimestamp();
    $secret ??= config('services.pixelforge.webhook_secret');

    return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
}

function postPixelforgeWebhook(array $event, int $deliveryAttempt = 1, ?string $body = null, ?string $signature = null): TestResponse
{
    $body ??= json_encode($event, JSON_UNESCAPED_SLASHES);

    return test()->call('POST', route('webhook.events', 'pixelforge'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_USER_AGENT' => 'Pixelforge-Webhooks/1.0',
        'HTTP_PIXELFORGE_EVENT_ID' => $event['id'],
        'HTTP_PIXELFORGE_EVENT_TYPE' => $event['type'],
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => (string) $deliveryAttempt,
        'HTTP_PIXELFORGE_SIGNATURE' => $signature ?? pixelforgeSignature($body),
    ], content: $body);
}

function createRequestsSent(): array
{
    return Http::recorded(fn (Request $request): bool => $request->url() === 'https://pixelforge.promptedit.dev/v1/generations')
        ->map(fn (array $exchange): Request => $exchange[0])
        ->values()
        ->all();
}

function idempotencyKeysSent(): array
{
    return array_map(fn (Request $request): string => $request->header('Idempotency-Key')[0], createRequestsSent());
}

function runQueue(): void
{
    Artisan::call('queue:work', ['--queue' => 'generations', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 4096]);

    expect(DB::table('failed_jobs')->value('exception'))->toBeNull();
}

function generationsOnPage(): array
{
    return test()->get(route('generations.index'))->assertOk()->inertiaProps('generations.data');
}
