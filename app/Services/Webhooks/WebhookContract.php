<?php

namespace App\Services\Webhooks;

use App\Enums\WebhookEventType;
use App\Models\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

interface WebhookContract
{
    public function verify(Request $request): bool;

    /** @param  array<string, mixed>  $payload */
    public function isAllowed(array $payload): bool;

    /** @param  array<string, mixed>  $payload */
    public function eventType(array $payload): WebhookEventType;

    public function create(string $provider, Request $request): WebhookEvent;

    public function handle(WebhookEvent $event): void;

    public function response(): JsonResponse;
}
