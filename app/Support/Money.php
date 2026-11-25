<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

final readonly class Money implements JsonSerializable, Stringable
{
    public const int Decimals = 9;

    private const int DisplayDecimals = 4;

    private function __construct(public int $nanodollars) {}

    public static function fromNanodollars(int $nanodollars): self
    {
        return new self($nanodollars);
    }

    public static function fromDollars(string $dollars): self
    {
        if (preg_match('/\A-?\d+(\.\d{1,9})?\z/', $dollars) !== 1) {
            throw new InvalidArgumentException("[{$dollars}] is not a dollar amount with at most nine decimals.");
        }

        return new self(BigDecimal::of($dollars)->withPointMovedRight(self::Decimals)->toInt());
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function plus(Money $other): self
    {
        return new self($this->nanodollars + $other->nanodollars);
    }

    public function minus(Money $other): self
    {
        return new self($this->nanodollars - $other->nanodollars);
    }

    public function isZero(): bool
    {
        return $this->nanodollars === 0;
    }

    public function isNegative(): bool
    {
        return $this->nanodollars < 0;
    }

    public function isGreaterThan(Money $other): bool
    {
        return $this->nanodollars > $other->nanodollars;
    }

    public function isLessThan(Money $other): bool
    {
        return $this->nanodollars < $other->nanodollars;
    }

    public function equals(Money $other): bool
    {
        return $this->nanodollars === $other->nanodollars;
    }

    public function toDollars(): string
    {
        return $this->dollars()->toString();
    }

    public function toDisplayString(): string
    {
        $dollars = $this->dollars()->toScale(self::DisplayDecimals, RoundingMode::HalfUp);

        $sign = $dollars->isNegative() ? '-' : '';

        return "{$sign}\${$dollars->abs()}";
    }

    /** @return array{display: string, exact: string} */
    public function jsonSerialize(): array
    {
        return [
            'display' => $this->toDisplayString(),
            'exact' => $this->toDollars(),
        ];
    }

    public function __toString(): string
    {
        return $this->toDisplayString();
    }

    private function dollars(): BigDecimal
    {
        return BigDecimal::ofUnscaledValue($this->nanodollars, self::Decimals);
    }
}
