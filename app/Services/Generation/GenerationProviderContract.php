<?php

namespace App\Services\Generation;

use App\Data\Generation\GenerationData;
use App\Data\Generation\PricingData;
use App\Models\Generation;
use Illuminate\Queue\Middleware\RateLimited;

interface GenerationProviderContract
{
    public function pricing(): PricingData;

    public function create(Generation $generation): GenerationData;

    public function retrieve(Generation $generation): GenerationData;

    public function concurrentGenerations(): int;

    public function apiRateLimiter(): ?RateLimited;
}
