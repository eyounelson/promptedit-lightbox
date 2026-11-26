<?php

namespace App\Services\Webhooks;

use App\Enums\WebhookEventType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class AbstractWebhook implements WebhookContract
{
    abstract public function verify(Request $request): bool;

    public function isAllowed(array $payload): bool
    {
        return $this->eventType($payload) !== WebhookEventType::Unknown;
    }

    public function response(): JsonResponse
    {
        return response()->json(['message' => 'Received with thanks']);
    }
}
