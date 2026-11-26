<?php

namespace App\Jobs\Middleware;

use App\Enums\GenerationStatus;
use App\Jobs\SendGenerationJob;
use App\Models\Generation;
use Closure;

class WaitForProviderSlot
{
    public function __construct(
        private string $provider,
        private int $concurrency,
        private int $releaseAfter,
    ) {}

    public function handle(SendGenerationJob $job, Closure $next): void
    {
        $generationsAtProvider = Generation::query()
            ->where('provider', $this->provider)
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_id')
            ->count();

        if ($generationsAtProvider >= $this->concurrency) {
            $job->release($this->releaseAfter);

            return;
        }

        $next($job);
    }
}
