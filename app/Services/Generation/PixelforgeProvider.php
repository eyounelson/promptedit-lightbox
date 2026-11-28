<?php

namespace App\Services\Generation;

use App\Data\Generation\GenerationData;
use App\Data\Generation\PricingData;
use App\Data\Generation\ProviderCostsData;
use App\Enums\ProviderError;
use App\Exceptions\ProviderException;
use App\Models\Generation;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PixelforgeProvider implements GenerationProviderContract
{
    private const int PricingCacheSeconds = 60;

    private const int UsageCacheSeconds = 60;

    public function pricing(): PricingData
    {
        $pricing = Cache::remember(
            'pixelforge.pricing',
            self::PricingCacheSeconds,
            fn (): array => $this->send(fn (PendingRequest $request): Response => $request->get('pricing')),
        );

        return PricingData::fromArray($pricing);
    }

    public function create(Generation $generation): GenerationData
    {
        $payload = [
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            'metadata' => ['reference' => $generation->reference],
        ];

        if ($generation->reference_images !== []) {
            $payload['reference_images'] = $generation->reference_images;
        }

        $created = $this->send(fn (PendingRequest $request): Response => $request
            ->withToken(config('services.pixelforge.api_key'))
            ->withHeader('Idempotency-Key', $generation->reference)
            ->post('generations', $payload));

        return GenerationData::fromArray($created);
    }

    public function retrieve(Generation $generation): GenerationData
    {
        $retrieved = $this->send(fn (PendingRequest $request): Response => $request
            ->withToken(config('services.pixelforge.api_key'))
            ->get("generations/{$generation->provider_id}"));

        return GenerationData::fromArray($retrieved);
    }

    public function usage(CarbonInterface $from, CarbonInterface $to): ProviderCostsData
    {
        $range = ['start_date' => $from->toDateString(), 'end_date' => $to->toDateString()];

        $usage = Cache::remember(
            "pixelforge.usage.{$range['start_date']}.{$range['end_date']}",
            self::UsageCacheSeconds,
            fn (): array => $this->send(fn (PendingRequest $request): Response => $request
                ->withToken(config('services.pixelforge.api_key'))
                ->get('usage', $range)),
        );

        return ProviderCostsData::fromArray($usage);
    }

    public function concurrentGenerations(): int
    {
        return config('services.pixelforge.concurrency');
    }

    public function apiRateLimiter(): ?RateLimited
    {
        return new RateLimited('pixelforge-api-limit');
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(Closure $request): array
    {
        $client = Http::baseUrl(config('services.pixelforge.base_url'))
            ->connectTimeout(config('services.pixelforge.connect_timeout'))
            ->timeout(config('services.pixelforge.timeout'))
            ->acceptJson();

        try {
            $response = $request($client);
        } catch (ConnectionException $exception) {
            throw new ProviderException(ProviderError::Unreachable, $exception->getMessage());
        }

        if ($response->failed()) {
            throw new ProviderException(
                ProviderError::tryFrom((string) $response->json('error.code')) ?? ProviderError::Unreachable,
                $response->json('error.message') ?? "Pixelforge answered with status {$response->status()}.",
                is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null,
            );
        }

        return $response->json();
    }
}
