<?php

namespace App\Actions\Generation;

use App\Data\Generation\GenerationData;
use App\Data\Generation\RatesData;
use App\Enums\GenerationStatus;
use App\Jobs\SendGenerationsJob;
use App\Jobs\StoreGenerationImageJob;
use App\Models\Generation;
use App\Services\Generation\GenerationProviderFactory;
use App\Services\Pricing\PriceCalculator;
use App\Support\Money;
use Illuminate\Support\Facades\Log;

class ApplyGenerationDataAction
{
    public function __construct(private PriceCalculator $calculator) {}

    public function execute(string $provider, GenerationData $data): void
    {
        $generation = $this->findAndLock($provider, $data);

        if ($generation === null) {
            return;
        }

        if ($generation->status->isFinal()) {
            return;
        }

        $generation->provider_id ??= $data->providerId;

        if ($data->rates != RatesData::fromArray($generation->rates)) {
            $this->replaceEstimate($generation, $data->rates);
        }

        if ($data->status->rank() < $generation->status->rank()) {
            $generation->save();

            return;
        }

        match ($data->status) {
            GenerationStatus::Queued => null,
            GenerationStatus::Processing => $this->applyProcessing($generation, $data),
            GenerationStatus::Successful => $this->applySuccessful($generation, $data),
            GenerationStatus::Failed => $this->applyFailed($generation, $data),
        };

        $generation->synced_at = now();
        $generation->save();

        if ($generation->status->isFinal()) {
            SendGenerationsJob::dispatch()->afterCommit();
        }

        if ($generation->status === GenerationStatus::Successful) {
            StoreGenerationImageJob::dispatch($generation)->afterCommit();
        }
    }

    private function findAndLock(string $provider, GenerationData $data): ?Generation
    {
        $generation = Generation::query()
            ->where('provider', $provider)
            ->where('provider_id', $data->providerId)
            ->lockForUpdate()
            ->first();

        return $generation ?? Generation::query()
            ->where('provider', $provider)
            ->where('reference', $data->reference)
            ->lockForUpdate()
            ->first();
    }

    private function replaceEstimate(Generation $generation, RatesData $rates): void
    {
        $pricing = GenerationProviderFactory::make($generation->provider)
            ->pricing()
            ->withRates($rates);

        $estimate = $this->calculator->estimate(
            $generation->prompt,
            $generation->size,
            $generation->quality,
            count($generation->reference_images),
            $pricing,
            $generation->markup_bps,
        );

        $generation->fill([
            'metadata' => [
                'original_estimate' => $generation->estimate->nanodollars,
                'original_rates' => $generation->rates,
            ],
            'rates' => $rates->toArray(),
            'estimate' => $estimate->highest,
        ]);
    }

    private function applyProcessing(Generation $generation, GenerationData $data): void
    {
        $generation->fill([
            'status' => GenerationStatus::Processing,
            'started_at' => $data->startedAt,
        ]);
    }

    private function applySuccessful(Generation $generation, GenerationData $data): void
    {
        $providerCost = $this->calculator->providerCost($data->usage, RatesData::fromArray($generation->rates));
        $price = $this->calculator->price($providerCost, $generation->markup_bps);

        if ($price->isGreaterThan($generation->estimate)) {
            Log::warning('A generation cost more than its estimate.', [
                'reference' => $generation->reference,
                'estimate' => $generation->estimate->toDollars(),
                'price' => $price->toDollars(),
            ]);
        }

        $generation->fill([
            'status' => GenerationStatus::Successful,
            'input_text_tokens' => $data->usage->inputTextTokens,
            'input_image_tokens' => $data->usage->inputImageTokens,
            'output_tokens' => $data->usage->outputTokens,
            'reasoning_tokens' => $data->usage->reasoningTokens,
            'provider_cost' => $providerCost,
            'price' => $price,
            'image_url' => $data->imageUrl,
            'image_url_expires_at' => $data->imageUrlExpiresAt,
            'started_at' => $data->startedAt,
            'completed_at' => $data->completedAt,
        ]);
    }

    private function applyFailed(Generation $generation, GenerationData $data): void
    {
        $generation->fill([
            'status' => GenerationStatus::Failed,
            'error_code' => $data->errorCode,
            'error_message' => $data->errorMessage,
            'provider_cost' => Money::zero(),
            'price' => Money::zero(),
            'started_at' => $data->startedAt,
            'completed_at' => $data->completedAt,
        ]);
    }
}
