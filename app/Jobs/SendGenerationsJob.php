<?php

namespace App\Jobs;

use App\Actions\Generation\ApplyGenerationDataAction;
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

    public function handle(ApplyGenerationDataAction $applyGenerationData): void
    {
        Cache::lock('generations.sender', self::SenderLockSeconds)
            ->get(fn () => $this->sendWaitingGenerations($applyGenerationData));
    }

    private function sendWaitingGenerations(ApplyGenerationDataAction $applyGenerationData): void
    {
        while (SendingPause::current() === null) {
            $unanswered = $this->unansweredGeneration();
            $generation = $unanswered ?? $this->claimNextWaitingGeneration();

            if ($generation === null) {
                return;
            }

            $this->send($generation, $applyGenerationData, keepClaim: $unanswered !== null);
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

    private function send(Generation $generation, ApplyGenerationDataAction $applyGenerationData, bool $keepClaim): void
    {
        try {
            $data = GenerationProviderFactory::make($generation->provider)->create($generation);
        } catch (ProviderException $exception) {
            $this->handleRefusal($generation, $exception, $keepClaim);

            return;
        }

        $generation->update(['send_attempts' => 0]);

        DB::transaction(fn () => $applyGenerationData->execute($generation->provider, $data));
    }

    private function handleRefusal(Generation $generation, ProviderException $exception, bool $keepClaim): void
    {
        match ($exception->error) {
            ProviderError::ConcurrencyLimitExceeded => $this->unclaimAndPause($generation, $keepClaim, $exception->retryAt(), 'Pixelforge is busy with other images.'),
            ProviderError::RateLimitExceeded => $this->unclaimAndPause($generation, $keepClaim, $exception->retryAt(), 'Pixelforge is getting too many requests.'),
            ProviderError::DailyLimitExceeded => $this->unclaimAndPause($generation, $keepClaim, CarbonImmutable::tomorrow('UTC'), "Pixelforge's daily limit is used up."),
            ProviderError::Overloaded => $this->handleOverloaded($generation, $exception, $keepClaim),
            ProviderError::ContentPolicyViolation => $generation->markAsFailed($exception->error->value, "Pixelforge rejected this prompt. You weren't charged."),
            ProviderError::InvalidApiKey, ProviderError::NotFound => $this->reportAndPause($generation, $exception, $keepClaim),
            ProviderError::Unreachable => SendingPause::start($exception->retryAt(), "Pixelforge isn't answering."),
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
            $generation->markAsFailed($exception->error->value, "Pixelforge is overloaded. You weren't charged.");

            return;
        }

        SendingPause::start($exception->retryAt(), 'Pixelforge is overloaded.');
    }

    private function reportAndPause(Generation $generation, ProviderException $exception, bool $keepClaim): void
    {
        report($exception);

        $this->unclaimAndPause($generation, $keepClaim, now()->addMinutes(self::SetupProblemPauseMinutes), "Lightbox can't connect to Pixelforge.");
    }

    private function reportAndFail(Generation $generation, ProviderException $exception): void
    {
        report($exception);

        $generation->markAsFailed($exception->error->value, "Lightbox couldn't send this generation. You weren't charged.");
    }

    private function unclaimAndPause(Generation $generation, bool $keepClaim, CarbonInterface $until, string $reason): void
    {
        if (! $keepClaim) {
            $generation->update(['submitted_at' => null]);
        }

        SendingPause::start($until, $reason);
    }
}
