<?php

namespace App\Data\Generation;

use App\Support\Money;
use UnexpectedValueException;

final readonly class ProviderCostsData
{
    /** @param  array<string, Money>  $daily */
    public function __construct(
        public array $daily,
        public Money $total,
    ) {}

    /** @param  array<string, mixed>  $usage */
    public static function fromArray(array $usage): self
    {
        $daily = [];

        foreach ($usage['data'] ?? [] as $day) {
            $daily[$day['date']] = self::cost($day['cost_usd'] ?? null);
        }

        return new self($daily, self::cost($usage['total']['cost_usd'] ?? null));
    }

    private static function cost(mixed $cost): Money
    {
        if (! is_string($cost)) {
            throw new UnexpectedValueException('A usage cost_usd must be a decimal string such as "0.169080000".');
        }

        return Money::fromDollars($cost);
    }
}
