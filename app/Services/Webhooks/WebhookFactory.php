<?php

namespace App\Services\Webhooks;

use InvalidArgumentException;

class WebhookFactory
{
    public static function make(string $provider): WebhookContract
    {
        return match ($provider) {
            'pixelforge' => app(PixelforgeWebhook::class),
            default => throw new InvalidArgumentException("Unsupported webhook provider [{$provider}]."),
        };
    }
}
