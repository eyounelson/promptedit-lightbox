<?php

namespace App\Services\Generation;

use InvalidArgumentException;

class GenerationProviderFactory
{
    public static function make(string $provider): GenerationProviderContract
    {
        return match ($provider) {
            'pixelforge' => new PixelforgeProvider,
            default => throw new InvalidArgumentException("Unsupported generation provider [{$provider}]."),
        };
    }
}
