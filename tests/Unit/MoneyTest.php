<?php

use App\Support\Money;

test('a dollar string becomes nanodollars and prints back exactly', function (string $dollars, int $nanodollars, string $exact): void {
    $money = Money::fromDollars($dollars);

    expect($money->nanodollars)->toBe($nanodollars)
        ->and($money->toDollars())->toBe($exact);
})->with([
    'nine decimals' => ['0.046125000', 46_125_000, '0.046125000'],
    'fewer decimals' => ['12.5', 12_500_000_000, '12.500000000'],
    'whole dollars' => ['5', 5_000_000_000, '5.000000000'],
    'one nanodollar' => ['0.000000001', 1, '0.000000001'],
    'zero' => ['0', 0, '0.000000000'],
    'negative' => ['-0.467343750', -467_343_750, '-0.467343750'],
]);

test('a dollar string that is not a plain decimal with at most nine decimals is rejected', function (string $dollars): void {
    expect(fn () => Money::fromDollars($dollars))->toThrow(InvalidArgumentException::class);
})->with([
    'ten decimals' => ['0.0000000001'],
    'ten decimals ending in zero' => ['0.4673437500'],
    'empty' => [''],
    'a dollar sign' => ['$5.00'],
    'exponent' => ['1e-9'],
]);

test('the display string rounds half up to four decimals', function (int $nanodollars, string $display): void {
    expect(Money::fromNanodollars($nanodollars)->toDisplayString())->toBe($display);
})->with([
    'rounds up at exactly half' => [467_350_000, '$0.4674'],
    'rounds up at exactly half when the digit before is even' => [467_250_000, '$0.4673'],
    'rounds down just below half' => [467_349_999, '$0.4673'],
    'whole dollars' => [25_000_000_000, '$25.0000'],
    'zero' => [0, '$0.0000'],
    'negative rounds away from zero at half' => [-467_350_000, '-$0.4674'],
    'negative that rounds to zero has no sign' => [-40_000, '$0.0000'],
]);

test('casting to a string gives the display string', function (): void {
    expect((string) Money::fromNanodollars(467_343_750))->toBe('$0.4673');
});

test('amounts add and subtract to the nanodollar', function (): void {
    $balance = Money::fromDollars('5');

    expect($balance->plus(Money::fromNanodollars(1))->toDollars())->toBe('5.000000001')
        ->and($balance->minus(Money::fromDollars('5.000000001'))->toDollars())->toBe('-0.000000001');
});

test('zero is zero and not negative', function (): void {
    expect(Money::zero()->isZero())->toBeTrue()
        ->and(Money::zero()->isNegative())->toBeFalse()
        ->and(Money::fromNanodollars(1)->isZero())->toBeFalse()
        ->and(Money::fromNanodollars(-1)->isNegative())->toBeTrue();
});

test('amounts compare by their exact value', function (): void {
    $price = Money::fromDollars('0.467343750');

    expect($price->isGreaterThan(Money::fromNanodollars(467_343_749)))->toBeTrue()
        ->and($price->isGreaterThan(Money::fromNanodollars(467_343_750)))->toBeFalse()
        ->and($price->isLessThan(Money::fromNanodollars(467_343_751)))->toBeTrue()
        ->and($price->isLessThan(Money::fromNanodollars(467_343_750)))->toBeFalse()
        ->and($price->equals(Money::fromDollars('0.46734375')))->toBeTrue()
        ->and($price->equals(Money::fromNanodollars(467_343_751)))->toBeFalse();
});
