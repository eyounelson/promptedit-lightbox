<?php

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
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

function pixelforgeError(string $code, int $status, ?int $retryAfter = null): PromiseInterface
{
    return Http::response(pixelforgeFixture('errors')[$code], $status, array_filter(['Retry-After' => $retryAfter]));
}
