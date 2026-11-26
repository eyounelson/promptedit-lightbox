<?php

namespace App\Services\Webhooks;

use App\Actions\Generation\HandleGenerationResponseAction;
use App\Data\Generation\GenerationData;
use App\Enums\WebhookEventType;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;

class PixelforgeWebhook extends AbstractWebhook
{
    private const int SignatureToleranceSeconds = 300;

    public function __construct(private HandleGenerationResponseAction $handleGenerationResponse) {}

    public function verify(Request $request): bool
    {
        $secret = config('services.pixelforge.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $signature = $this->signatureParts((string) $request->header('Pixelforge-Signature'));
        $timestamp = $signature['t'] ?? '';

        if (! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > self::SignatureToleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$request->getContent()}", $secret);

        return hash_equals($expected, $signature['v1'] ?? '');
    }

    public function eventType(array $payload): WebhookEventType
    {
        return match ($payload['type'] ?? null) {
            'generation.processing', 'generation.succeeded', 'generation.failed' => WebhookEventType::Generation,
            default => WebhookEventType::Unknown,
        };
    }

    public function create(string $provider, Request $request): WebhookEvent
    {
        $payload = $request->json()->all();

        return WebhookEvent::query()->createOrFirst(
            ['provider' => $provider, 'event_id' => $payload['id']],
            [
                'name' => $payload['type'],
                'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt', '1'),
                'headers' => $this->storedHeaders($request),
                'payload' => $payload,
            ],
        );
    }

    public function handle(WebhookEvent $event): void
    {
        $this->handleGenerationResponse->execute($event->provider, GenerationData::fromArray($event->payload['data']['object']));
    }

    /** @return array<string, string> */
    private function signatureParts(string $header): array
    {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key] = $value;
        }

        return $parts;
    }

    /** @return array<string, string> */
    private function storedHeaders(Request $request): array
    {
        return collect($request->headers->all())
            ->filter(fn (array $values, string $name): bool => $name === 'user-agent' || str_starts_with($name, 'pixelforge-'))
            ->map(fn (array $values): string => (string) $values[0])
            ->all();
    }
}
