<?php

use App\Data\Generation\PricingData;
use App\Data\Generation\RatesData;
use App\Data\Generation\UsageData;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Services\Pricing\PriceCalculator;
use App\Support\Money;
use Brick\Math\Exception\RoundingNecessaryException;

test('the provider cost and price match the docs examples', function (array $usage, string $expectedProviderCost, string $expectedPrice): void {
    $rates = PricingData::fromArray(pixelforgeFixture('pricing'))->rates;
    $calculator = new PriceCalculator;

    $providerCost = $calculator->providerCost(UsageData::fromArray($usage), $rates);

    expect($providerCost->toDollars())->toBe($expectedProviderCost)
        ->and($calculator->price($providerCost, 2_500)->toDollars())->toBe($expectedPrice);
})->with([
    'worked example' => [
        [
            'input_text_tokens' => 115,
            'input_image_tokens' => 1_530,
            'output_tokens' => 6_450,
            'reasoning_tokens' => 8_000,
            'total_tokens' => 16_095,
        ],
        '0.373875000',
        '0.467343750',
    ],
    'succeeded generation' => [
        [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6_450,
            'reasoning_tokens' => 3_184,
            'total_tokens' => 10_411,
        ],
        '0.305510000',
        '0.381887500',
    ],
]);

test('the markup is 25%', function (): void {
    expect(config('lightbox.markup_bps'))->toBe(2_500);
});

test('the price rounds the markup up to the next whole nanodollar', function (int $providerCost, int $price): void {
    expect((new PriceCalculator)->price(Money::fromNanodollars($providerCost), 2_500)->nanodollars)->toBe($price);
})->with([
    '1 nanodollar plus 0.25' => [1, 2],
    '4 nanodollars plus exactly 1' => [4, 5],
    'zero' => [0, 0],
]);

test('a rate that does not give a whole nanodollar makes the provider cost throw instead of rounding', function (): void {
    $rates = new RatesData(
        inputTextTokens: '0.0005',
        inputImageTokens: '10.00',
        outputTokens: '40.00',
        reasoningTokens: '12.50',
    );
    $usage = new UsageData(inputTextTokens: 1, inputImageTokens: 0, outputTokens: 0, reasoningTokens: 0);

    expect(fn () => (new PriceCalculator)->providerCost($usage, $rates))->toThrow(RoundingNecessaryException::class);
});

test('the highest estimate matches the docs example of the most a generation can cost', function (): void {
    $pricing = PricingData::fromArray(pixelforgeFixture('pricing'));

    $estimate = (new PriceCalculator)->estimate(
        prompt: str_repeat('a', 400),
        size: GenerationSize::Landscape,
        quality: GenerationQuality::High,
        referenceImages: 2,
        pricing: $pricing,
        markupBps: 2_500,
    );

    expect($estimate->highest->toDollars())->toBe('0.467343750')
        ->and($estimate->lowest->toDollars())->toBe('0.357781250');
});

test('the estimate takes its token rules, rates and markup from what it is given', function (): void {
    $payload = pixelforgeFixture('pricing');
    $payload['rates'] = [
        'input_text_tokens' => '2.00',
        'input_image_tokens' => '3.00',
        'output_tokens' => '20.00',
        'reasoning_tokens' => '8.00',
    ];
    $payload['tokens']['characters_per_text_token'] = 5;
    $payload['tokens']['text_token_variance'] = 0.2;
    $payload['tokens']['per_reference_image'] = 1_000;
    $payload['tokens']['output']['high']['1536x1024'] = 7_000;
    $payload['tokens']['reasoning']['high'] = ['min' => 500, 'max' => 3_000];

    $estimate = (new PriceCalculator)->estimate(
        prompt: str_repeat('a', 100),
        size: GenerationSize::Landscape,
        quality: GenerationQuality::High,
        referenceImages: 2,
        pricing: PricingData::fromArray($payload),
        markupBps: 1_000,
    );

    expect($estimate->lowest)->toEqual(Money::fromDollars('0.165035200'))
        ->and($estimate->highest)->toEqual(Money::fromDollars('0.187052800'));
});

test('the estimate counts text tokens from the prompt characters, 15% either way', function (string $prompt, int $fewestTextTokens, int $mostTextTokens): void {
    $payload = pixelforgeFixture('pricing');
    $payload['rates'] = [
        'input_text_tokens' => '1000000',
        'input_image_tokens' => '0',
        'output_tokens' => '0',
        'reasoning_tokens' => '0',
    ];

    $estimate = (new PriceCalculator)->estimate($prompt, GenerationSize::Square, GenerationQuality::Low, 0, PricingData::fromArray($payload), 0);

    expect($estimate->lowest)->toEqual(Money::fromDollars((string) $fewestTextTokens))
        ->and($estimate->highest)->toEqual(Money::fromDollars((string) $mostTextTokens));
})->with([
    '1 character' => ['a', 0, 2],
    '80 characters, where 15% is a whole number of tokens' => [str_repeat('a', 80), 17, 23],
    '5 emoji in 20 bytes' => ['🎨🎨🎨🎨🎨', 1, 3],
    '4,000 characters' => [str_repeat('a', 4_000), 850, 1_150],
]);

test('the estimate prices the fewest and most tokens for every quality and size', function (GenerationQuality $quality, GenerationSize $size, int $referenceImages): void {
    $payload = pixelforgeFixture('pricing');
    $nanodollarsPerToken = fn (string $type): int => intdiv(Money::fromDollars($payload['rates'][$type])->nanodollars, 1_000_000);
    $priceInNanodollars = function (int $textTokens, int $reasoningTokens) use ($payload, $nanodollarsPerToken, $quality, $size, $referenceImages): int {
        $providerCost = $textTokens * $nanodollarsPerToken('input_text_tokens')
            + $referenceImages * $payload['tokens']['per_reference_image'] * $nanodollarsPerToken('input_image_tokens')
            + $payload['tokens']['output'][$quality->value][$size->value] * $nanodollarsPerToken('output_tokens')
            + $reasoningTokens * $nanodollarsPerToken('reasoning_tokens');

        return intdiv($providerCost * 12_500 + 9_999, 10_000);
    };
    $reasoning = $payload['tokens']['reasoning'][$quality->value];

    $estimate = (new PriceCalculator)->estimate(
        prompt: 'A lighthouse on a cliff at dawn, oil painting',
        size: $size,
        quality: $quality,
        referenceImages: $referenceImages,
        pricing: PricingData::fromArray($payload),
        markupBps: 2_500,
    );

    expect($estimate->lowest->nanodollars)->toBe($priceInNanodollars(10, $reasoning['min']))
        ->and($estimate->highest->nanodollars)->toBe($priceInNanodollars(14, $reasoning['max']));
})->with([
    'low, square, no reference images' => [GenerationQuality::Low, GenerationSize::Square, 0],
    'low, landscape, four reference images' => [GenerationQuality::Low, GenerationSize::Landscape, 4],
    'low, portrait, four reference images' => [GenerationQuality::Low, GenerationSize::Portrait, 4],
    'medium, square, four reference images' => [GenerationQuality::Medium, GenerationSize::Square, 4],
    'medium, landscape, no reference images' => [GenerationQuality::Medium, GenerationSize::Landscape, 0],
    'medium, portrait, four reference images' => [GenerationQuality::Medium, GenerationSize::Portrait, 4],
    'high, square, four reference images' => [GenerationQuality::High, GenerationSize::Square, 4],
    'high, landscape, four reference images' => [GenerationQuality::High, GenerationSize::Landscape, 4],
    'high, portrait, no reference images' => [GenerationQuality::High, GenerationSize::Portrait, 0],
]);
