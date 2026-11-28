<?php

namespace App\Actions\Generation;

use App\Data\Generation\PricingData;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Jobs\SendGenerationJob;
use App\Models\User;
use App\Services\Pricing\PriceCalculator;

class CreateGenerationAction
{
    public function __construct(private PriceCalculator $calculator) {}

    /** @param  list<string>  $referenceImages */
    public function execute(
        User $user,
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        array $referenceImages,
        PricingData $pricing,
    ): void {
        $markupBps = config('lightbox.markup_bps');

        $estimate = $this->calculator->estimate($prompt, $size, $quality, count($referenceImages), $pricing, $markupBps);

        $lockedUser = User::query()
            ->lockForUpdate()
            ->findOrFail($user->id);

        $insufficientCredits = $lockedUser->insufficientCreditsFor($estimate->highest);

        if ($insufficientCredits !== null) {
            throw new InsufficientCreditsException($insufficientCredits);
        }

        $generation = $lockedUser->generations()->create([
            'provider' => config('lightbox.provider'),
            'status' => GenerationStatus::Queued,
            'prompt' => $prompt,
            'size' => $size,
            'quality' => $quality,
            'reference_images' => $referenceImages,
            'rates' => $pricing->rates->toArray(),
            'markup_bps' => $markupBps,
            'estimate' => $estimate->highest,
        ]);

        SendGenerationJob::dispatch($generation)->afterCommit();
    }
}
