<?php

namespace App\Jobs;

use App\Actions\Generation\HandleGenerationResponseAction;
use App\Enums\ProviderError;
use App\Exceptions\ProviderException;
use App\Models\Generation;
use App\Services\Generation\GenerationProviderFactory;
use App\Services\Generation\SendingPause;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

class SyncGenerationJob implements ShouldQueue
{
    use Queueable;

    private const int OverlapLockSeconds = 120;

    public function __construct(public Generation $generation)
    {
        $this->onQueue('generations');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping((string) $this->generation->id))
                ->dontRelease()
                ->expireAfter(self::OverlapLockSeconds),
        ];
    }

    public function handle(HandleGenerationResponseAction $handleGenerationResponse): void
    {
        if ($this->generation->status->isFinal()) {
            return;
        }

        try {
            $data = GenerationProviderFactory::make($this->generation->provider)->retrieve($this->generation);
        } catch (ProviderException $exception) {
            $this->handleRefusal($exception);

            return;
        }

        DB::transaction(fn () => $handleGenerationResponse->execute($this->generation->provider, $data));
    }

    private function handleRefusal(ProviderException $exception): void
    {
        match ($exception->error) {
            ProviderError::RateLimitExceeded => SendingPause::start($exception->retryAt(), 'Pixelforge is at its per-minute limit.'),
            ProviderError::NotFound, ProviderError::InvalidApiKey => report($exception),
            default => null,
        };
    }
}
