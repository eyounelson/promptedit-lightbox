<?php

namespace App\Jobs;

use App\Actions\Generation\ApplyGenerationDataAction;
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

    public function handle(ApplyGenerationDataAction $applyGenerationData): void
    {
        if ($this->generation->status->isFinal()) {
            return;
        }

        if ($this->generation->provider_id === null) {
            return;
        }

        try {
            $data = GenerationProviderFactory::make($this->generation->provider)->retrieve($this->generation);
        } catch (ProviderException $exception) {
            $this->handleRefusal($exception);

            return;
        }

        DB::transaction(fn () => $applyGenerationData->execute($this->generation->provider, $data));
    }

    private function handleRefusal(ProviderException $exception): void
    {
        match ($exception->error) {
            ProviderError::RateLimitExceeded => SendingPause::start($exception->retryAt(), 'Pixelforge is at its per-minute limit.'),
            ProviderError::NotFound => $this->failAsUnknownToProvider($exception),
            ProviderError::InvalidApiKey => report($exception),
            default => null,
        };
    }

    private function failAsUnknownToProvider(ProviderException $exception): void
    {
        report($exception);

        DB::transaction(function (): void {
            $generation = Generation::query()
                ->lockForUpdate()
                ->findOrFail($this->generation->id);

            if ($generation->status->isFinal()) {
                return;
            }

            $generation->markAsFailed(ProviderError::NotFound->value, 'Pixelforge has no record of this generation. It costs nothing; try submitting it again.');
        });

        SendGenerationsJob::dispatch();
    }
}
