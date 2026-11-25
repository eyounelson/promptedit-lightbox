<?php

namespace App\Data\Generation;

use UnexpectedValueException;

final readonly class UsageData
{
    public function __construct(
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
    ) {}

    /** @param  array<string, mixed>  $usage */
    public static function fromArray(array $usage): self
    {
        return new self(
            inputTextTokens: self::tokenCount($usage, 'input_text_tokens'),
            inputImageTokens: self::tokenCount($usage, 'input_image_tokens'),
            outputTokens: self::tokenCount($usage, 'output_tokens'),
            reasoningTokens: self::tokenCount($usage, 'reasoning_tokens'),
        );
    }

    /** @param  array<string, mixed>  $usage */
    private static function tokenCount(array $usage, string $key): int
    {
        $count = $usage[$key] ?? null;

        if (! is_int($count) || $count < 0) {
            throw new UnexpectedValueException("The usage {$key} must be a whole number of zero or more.");
        }

        return $count;
    }
}
