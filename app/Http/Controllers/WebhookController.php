<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookEventJob;
use App\Services\Webhooks\WebhookFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $provider): JsonResponse
    {
        try {
            $webhook = WebhookFactory::make($provider);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        if (! $webhook->verify($request)) {
            return response()->json(['message' => 'The signature is not valid.'], 400);
        }

        if (! $webhook->isAllowed($request->json()->all())) {
            return $webhook->response();
        }

        $event = $webhook->create($provider, $request);

        if ($event->wasRecentlyCreated) {
            ProcessWebhookEventJob::dispatch($event);
        }

        return $webhook->response();
    }
}
