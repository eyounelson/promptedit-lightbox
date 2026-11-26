<?php

namespace App\Jobs;

use App\Actions\Generation\HandleGenerationResponseAction;
use App\Enums\ProviderError;
use App\Exceptions\ProviderException;
use App\Jobs\Middleware\WaitForProviderSlot;
use App\Models\Generation;
use App\Services\Generation\GenerationProviderFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\DB;

#[Tries(0)]
#[MaxExceptions(3)]
#[Backoff(10)]
class SendGenerationJob implements ShouldQueue
{
    use Queueable;

    private const int SlotWaitSeconds = 5;

    private const int MaxOverloadedAnswers = 5;

    private const int SetupProblemWaitMinutes = 5;

    public function __construct(public Generation $generation)
    {
        $this->onQueue('generations');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        $provider = GenerationProviderFactory::make($this->generation->provider);

        return array_filter([
            new WaitForProviderSlot(
                $this->generation->provider,
                $provider->concurrentGenerations(),
                self::SlotWaitSeconds,
            ),
            $provider->apiRateLimiter(),
        ]);
    }

    public function handle(HandleGenerationResponseAction $handleGenerationResponse): void
    {
        if ($this->generation->status->isFinal() || $this->generation->provider_id !== null) {
            return;
        }

        if (! $this->markSubmitted()) {
            return;
        }

        try {
            $data = GenerationProviderFactory::make($this->generation->provider)->create($this->generation);
        } catch (ProviderException $exception) {
            $this->handleRefusal($exception);

            return;
        }

        $this->generation->update([
            'send_attempts' => 0,
            'waiting_until' => null,
            'waiting_reason' => null,
        ]);

        DB::transaction(fn () => $handleGenerationResponse->execute($this->generation->provider, $data));
    }

    private function markSubmitted(): bool
    {
        return DB::transaction(function (): bool {
            $generation = Generation::query()
                ->lockForUpdate()
                ->findOrFail($this->generation->id);

            if ($generation->status->isFinal() || $generation->provider_id !== null) {
                return false;
            }

            if ($generation->submitted_at === null) {
                $generation->update(['submitted_at' => now()]);
            }

            return true;
        });
    }

    private function handleRefusal(ProviderException $exception): void
    {
        match ($exception->error) {
            ProviderError::ConcurrencyLimitExceeded => $this->waitUntil($exception->retryAt(), 'Pixelforge is at its limit for generations running at once.'),
            ProviderError::RateLimitExceeded => $this->waitUntil($exception->retryAt(), 'Pixelforge is at its per-minute limit.'),
            ProviderError::DailyLimitExceeded => $this->waitUntil(CarbonImmutable::tomorrow('UTC'), 'Pixelforge is at its daily limit until 00:00 UTC.'),
            ProviderError::Overloaded => $this->handleOverloaded($exception),
            ProviderError::ContentPolicyViolation => $this->generation->markAsFailed($exception->error->value, 'Pixelforge rejected this prompt. This generation costs nothing; try a different prompt.'),
            ProviderError::InvalidApiKey, ProviderError::NotFound => $this->reportAndWait($exception),
            ProviderError::Unreachable => $this->waitUntil($exception->retryAt(), "Pixelforge isn't responding."),
            ProviderError::ValidationFailed, ProviderError::IdempotencyKeyReused, ProviderError::DateRangeTooLong => $this->reportAndFail($exception),
        };
    }

    private function handleOverloaded(ProviderException $exception): void
    {
        $attempts = $this->generation->send_attempts + 1;

        $this->generation->update(['send_attempts' => $attempts]);

        if ($attempts >= self::MaxOverloadedAnswers) {
            $this->generation->markAsFailed($exception->error->value, 'Pixelforge was overloaded five times in a row. This generation costs nothing; try again later.');

            return;
        }

        $this->waitUntil($exception->retryAt(), 'Pixelforge is overloaded.');
    }

    private function reportAndWait(ProviderException $exception): void
    {
        report($exception);

        $this->waitUntil(now()->addMinutes(self::SetupProblemWaitMinutes), "Lightbox can't connect to Pixelforge because of a setup problem.");
    }

    private function reportAndFail(ProviderException $exception): void
    {
        report($exception);

        $this->generation->markAsFailed($exception->error->value, "Lightbox couldn't send this generation. It costs nothing.");
    }

    private function waitUntil(CarbonInterface $until, string $reason): void
    {
        $this->generation->update([
            'waiting_until' => $until,
            'waiting_reason' => $reason,
        ]);

        $this->release($until);
    }
}
