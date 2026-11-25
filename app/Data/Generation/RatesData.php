<?php

namespace App\Data\Generation;

use UnexpectedValueException;

final readonly class RatesData
{
    public function __construct(
        public string $inputTextTokens,
        public string $inputImageTokens,
        public string $outputTokens,
        public string $reasoningTokens,
    ) {}

    /** @param  array<string, mixed>  $rates */
    public static function fromArray(array $rates): self
    {
        return new self(
            inputTextTokens: self::rate($rates, 'input_text_tokens'),
            inputImageTokens: self::rate($rates, 'input_image_tokens'),
            outputTokens: self::rate($rates, 'output_tokens'),
            reasoningTokens: self::rate($rates, 'reasoning_tokens'),
        );
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }

    /** @param  array<string, mixed>  $rates */
    private static function rate(array $rates, string $key): string
    {
        $rate = $rates[$key] ?? null;

        if (! is_string($rate) || preg_match('/\A\d+(\.\d+)?\z/', $rate) !== 1) {
            throw new UnexpectedValueException("The {$key} rate must be a decimal string such as \"5.00\".");
        }

        return $rate;
    }
}
