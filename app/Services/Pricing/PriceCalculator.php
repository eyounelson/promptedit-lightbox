<?php

namespace App\Services\Pricing;

use App\Data\Generation\EstimateData;
use App\Data\Generation\PricingData;
use App\Data\Generation\RatesData;
use App\Data\Generation\UsageData;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;

final class PriceCalculator
{
    private const int TokensPerRate = 1_000_000;

    private const int BasisPoints = 10_000;

    public function providerCost(UsageData $usage, RatesData $rates): Money
    {
        $dollars = BigDecimal::sum(
            BigDecimal::of($rates->inputTextTokens)->multipliedBy($usage->inputTextTokens),
            BigDecimal::of($rates->inputImageTokens)->multipliedBy($usage->inputImageTokens),
            BigDecimal::of($rates->outputTokens)->multipliedBy($usage->outputTokens),
            BigDecimal::of($rates->reasoningTokens)->multipliedBy($usage->reasoningTokens),
        )->dividedBy(self::TokensPerRate, Money::Decimals, RoundingMode::Unnecessary);

        return Money::fromDollars($dollars->toString());
    }

    public function price(Money $providerCost, int $markupBps): Money
    {
        $nanodollars = BigInteger::of($providerCost->nanodollars)
            ->multipliedBy(self::BasisPoints + $markupBps)
            ->dividedBy(self::BasisPoints, RoundingMode::Ceiling);

        return Money::fromNanodollars($nanodollars->toInt());
    }

    public function estimate(
        string $prompt,
        GenerationSize $size,
        GenerationQuality $quality,
        int $referenceImages,
        PricingData $pricing,
        int $markupBps,
    ): EstimateData {
        $baseTextTokens = BigDecimal::of(mb_strlen($prompt))
            ->dividedBy($pricing->charactersPerTextToken, scale: 0, roundingMode: RoundingMode::Ceiling);
        $variance = BigDecimal::of($pricing->textTokenVariance);

        $fewestTextTokens = $baseTextTokens->multipliedBy(BigDecimal::one()->minus($variance))->toScale(0, RoundingMode::Floor);
        $mostTextTokens = $baseTextTokens->multipliedBy(BigDecimal::one()->plus($variance))->toScale(0, RoundingMode::Ceiling);
        $imageTokens = $pricing->tokensPerReferenceImage * $referenceImages;
        $outputTokens = $pricing->outputTokens($quality, $size);

        $fewest = new UsageData(
            inputTextTokens: $fewestTextTokens->toInt(),
            inputImageTokens: $imageTokens,
            outputTokens: $outputTokens,
            reasoningTokens: $pricing->minReasoningTokens($quality),
        );

        $most = new UsageData(
            inputTextTokens: $mostTextTokens->toInt(),
            inputImageTokens: $imageTokens,
            outputTokens: $outputTokens,
            reasoningTokens: $pricing->maxReasoningTokens($quality),
        );

        return new EstimateData(
            lowest: $this->price($this->providerCost($fewest, $pricing->rates), $markupBps),
            highest: $this->price($this->providerCost($most, $pricing->rates), $markupBps),
        );
    }
}
