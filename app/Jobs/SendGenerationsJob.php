<?php

namespace App\Jobs;

use App\Actions\Generation\HandleGenerationResponseAction;
use App\Enums\GenerationStatus;
use App\Enums\ProviderError;
use App\Exceptions\ProviderException;
use App\Models\Generation;
use App\Services\Generation\GenerationProviderFactory;
use App\Services\Generation\SendingPause;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SendGenerationsJob implements ShouldQueue
{
    use Queueable;

    private const int SenderLockSeconds = 120;

    private const int MaxOverloadedAnswers = 5;

    private const int SetupProblemPauseMinutes = 5;

    public function __construct()
    {
        $this->onQueue('generations');
    }

    public function handle(HandleGenerationResponseAction $handleGenerationResponse): void
    {
        Cache::lock('generations.sender', self::SenderLockSeconds)
            ->get(fn () => $this->sendWaitingGenerations($handleGenerationResponse));
    }

    private function sendWaitingGenerations(HandleGenerationResponseAction $handleGenerationResponse): void
    {
        while (SendingPause::current() === null) {
            $unanswered = $this->unansweredGeneration();
            $generation = $unanswered ?? $this->claimNextWaitingGeneration();

            if ($generation === null) {
                return;
            }

            $this->send($generation, $handleGenerationResponse, keepClaim: $unanswered !== null);
        }
    }

    private function unansweredGeneration(): ?Generation
    {
        return Generation::query()
            ->where('status', GenerationStatus::Queued)
            ->whereNotNull('submitted_at')
            ->whereNull('provider_id')
            ->oldest('id')
            ->first();
    }

    private function claimNextWaitingGeneration(): ?Generation
    {
        if ($this->providerSlotsAreFull()) {
            return null;
        }

        return DB::transaction(function (): ?Generation {
            $generation = Generation::query()
                ->where('status', GenerationStatus::Queued)
                ->whereNull('submitted_at')
                ->oldest('id')
                ->lockForUpdate()
                ->first();

            $generation?->update(['submitted_at' => now()]);

            return $generation;
        });
    }

    private function providerSlotsAreFull(): bool
    {
        $generationsAtProvider = Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('submitted_at')
            ->count();

        return $generationsAtProvider >= config('services.pixelforge.concurrency');
    }

    private function send(Generation $generation, HandleGenerationResponseAction $handleGenerationResponse, bool $keepClaim): void
    {
        try {
            $data = GenerationProviderFactory::make($generation->provider)->create($generation);
        } catch (ProviderException $exception) {
            $this->handleRefusal($generation, $exception, $keepClaim);

            return;
        }

        $generation->update(['send_attempts' => 0]);

        DB::transaction(fn () => $handleGenerationResponse->execute($generation->provider, $data));
    }

    private function handleRefusal(Generation $generation, ProviderException $exception, bool $keepClaim): void
    {
        match ($exception->error) {
            ProviderError::ConcurrencyLimitExceeded => $this->unclaimAndPause($generation, $keepClaim, $exception->retryAt(), 'Pixelforge is at its limit for generations running at once.'),
            ProviderError::RateLimitExceeded => $this->unclaimAndPause($generation, $keepClaim, $exception->retryAt(), 'Pixelforge is at its per-minute limit.'),
            ProviderError::DailyLimitExceeded => $this->unclaimAndPause($generation, $keepClaim, CarbonImmutable::tomorrow('UTC'), 'Pixelforge is at its daily limit until 00:00 UTC.'),
            ProviderError::Overloaded => $this->handleOverloaded($generation, $exception, $keepClaim),
            ProviderError::ContentPolicyViolation => $generation->markAsFailed($exception->error->value, 'Pixelforge rejected this prompt. This generation costs nothing; try a different prompt.'),
            ProviderError::InvalidApiKey, ProviderError::NotFound => $this->reportAndPause($generation, $exception, $keepClaim),
            ProviderError::Unreachable => SendingPause::start($exception->retryAt(), "Pixelforge isn't responding."),
            ProviderError::ValidationFailed, ProviderError::IdempotencyKeyReused, ProviderError::DateRangeTooLong => $this->reportAndFail($generation, $exception),
        };
    }

    private function handleOverloaded(Generation $generation, ProviderException $exception, bool $keepClaim): void
    {
        if ($keepClaim) {
            SendingPause::start($exception->retryAt(), 'Pixelforge is overloaded.');

            return;
        }

        $generation->update([
            'submitted_at' => null,
            'send_attempts' => $generation->send_attempts + 1,
        ]);

        if ($generation->send_attempts >= self::MaxOverloadedAnswers) {
            $generation->markAsFailed($exception->error->value, 'Pixelforge was overloaded five times in a row. This generation costs nothing; try again later.');

            return;
        }

        SendingPause::start($exception->retryAt(), 'Pixelforge is overloaded.');
    }

    private function reportAndPause(Generation $generation, ProviderException $exception, bool $keepClaim): void
    {
        report($exception);

        $this->unclaimAndPause($generation, $keepClaim, now()->addMinutes(self::SetupProblemPauseMinutes), "Lightbox can't connect to Pixelforge because of a setup problem.");
    }

    private function reportAndFail(Generation $generation, ProviderException $exception): void
    {
        report($exception);

        $generation->markAsFailed($exception->error->value, "Lightbox couldn't send this generation. It costs nothing.");
    }

    private function unclaimAndPause(Generation $generation, bool $keepClaim, CarbonInterface $until, string $reason): void
    {
        if (! $keepClaim) {
            $generation->update(['submitted_at' => null]);
        }

        SendingPause::start($until, $reason);
    }
}
