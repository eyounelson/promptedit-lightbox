<?php

namespace App\Data\Generation;

use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use Brick\Math\BigDecimal;
use UnexpectedValueException;

final readonly class PricingData
{
    /**
     * @param  array<string, array<string, int>>  $outputTokensByQualityAndSize
     * @param  array<string, array{min: int, max: int}>  $reasoningTokensByQuality
     */
    public function __construct(
        public RatesData $rates,
        public int $charactersPerTextToken,
        public string $textTokenVariance,
        public int $tokensPerReferenceImage,
        private array $outputTokensByQualityAndSize,
        private array $reasoningTokensByQuality,
    ) {}

    /** @param  array<string, mixed>  $pricing */
    public static function fromArray(array $pricing): self
    {
        $tokens = $pricing['tokens'];

        return new self(
            rates: RatesData::fromArray($pricing['rates']),
            charactersPerTextToken: self::charactersPerTextToken($tokens['characters_per_text_token'] ?? null),
            textTokenVariance: self::textTokenVariance($tokens['text_token_variance'] ?? null),
            tokensPerReferenceImage: self::tokenCount($tokens['per_reference_image'] ?? null, 'per_reference_image'),
            outputTokensByQualityAndSize: self::outputTokensByQualityAndSize($tokens['output'] ?? null),
            reasoningTokensByQuality: self::reasoningTokensByQuality($tokens['reasoning'] ?? null),
        );
    }

    public function withRates(RatesData $rates): self
    {
        return new self(
            $rates,
            $this->charactersPerTextToken,
            $this->textTokenVariance,
            $this->tokensPerReferenceImage,
            $this->outputTokensByQualityAndSize,
            $this->reasoningTokensByQuality,
        );
    }

    public function outputTokens(GenerationQuality $quality, GenerationSize $size): int
    {
        return $this->outputTokensByQualityAndSize[$quality->value][$size->value];
    }

    public function minReasoningTokens(GenerationQuality $quality): int
    {
        return $this->reasoningTokensByQuality[$quality->value]['min'];
    }

    public function maxReasoningTokens(GenerationQuality $quality): int
    {
        return $this->reasoningTokensByQuality[$quality->value]['max'];
    }

    private static function charactersPerTextToken(mixed $characters): int
    {
        if (! is_int($characters) || $characters < 1) {
            throw new UnexpectedValueException('The pricing characters_per_text_token must be a whole number of one or more.');
        }

        return $characters;
    }

    private static function textTokenVariance(mixed $variance): string
    {
        if (! is_int($variance) && ! is_float($variance)) {
            throw new UnexpectedValueException('The pricing text_token_variance must be a number.');
        }

        $exactVariance = BigDecimal::fromFloatShortest($variance);

        if ($exactVariance->isNegative() || $exactVariance->isGreaterThan(1)) {
            throw new UnexpectedValueException("The pricing text_token_variance must be between 0 and 1, not {$exactVariance}.");
        }

        return $exactVariance->toString();
    }

    /** @return array<string, array<string, int>> */
    private static function outputTokensByQualityAndSize(mixed $output): array
    {
        $outputTokens = [];

        foreach (GenerationQuality::cases() as $quality) {
            foreach (GenerationSize::cases() as $size) {
                $outputTokens[$quality->value][$size->value] = self::tokenCount(
                    $output[$quality->value][$size->value] ?? null,
                    "output.{$quality->value}.{$size->value}",
                );
            }
        }

        return $outputTokens;
    }

    /** @return array<string, array{min: int, max: int}> */
    private static function reasoningTokensByQuality(mixed $reasoning): array
    {
        $reasoningTokens = [];

        foreach (GenerationQuality::cases() as $quality) {
            $min = self::tokenCount($reasoning[$quality->value]['min'] ?? null, "reasoning.{$quality->value}.min");
            $max = self::tokenCount($reasoning[$quality->value]['max'] ?? null, "reasoning.{$quality->value}.max");

            if ($min > $max) {
                throw new UnexpectedValueException("The pricing reasoning.{$quality->value}.min is above its max.");
            }

            $reasoningTokens[$quality->value] = ['min' => $min, 'max' => $max];
        }

        return $reasoningTokens;
    }

    private static function tokenCount(mixed $count, string $key): int
    {
        if (! is_int($count) || $count < 0) {
            throw new UnexpectedValueException("The pricing {$key} must be a whole number of zero or more.");
        }

        return $count;
    }
}
