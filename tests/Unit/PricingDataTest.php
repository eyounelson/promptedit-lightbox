<?php

use App\Data\Generation\PricingData;

test('the text token variance is kept as an exact decimal string', function (): void {
    expect(PricingData::fromArray(pixelforgeFixture('pricing'))->textTokenVariance)->toBe('0.15');
});

test('a pricing payload that breaks the token rules is rejected', function (string $path, mixed $value): void {
    $payload = pixelforgeFixture('pricing');
    data_set($payload, $path, $value);

    expect(fn () => PricingData::fromArray($payload))->toThrow(UnexpectedValueException::class);
})->with([
    'output tokens missing for a size' => ['tokens.output.high.1024x1536', null],
    'output tokens as a string' => ['tokens.output.low.1024x1024', '280'],
    'a reasoning maximum missing' => ['tokens.reasoning.medium.max', null],
    'a reasoning minimum above its maximum' => ['tokens.reasoning.high.min', 9_000],
    'no characters per text token' => ['tokens.characters_per_text_token', 0],
    'a variance above 100%' => ['tokens.text_token_variance', 1.5],
    'a negative variance' => ['tokens.text_token_variance', -0.15],
    'negative tokens per reference image' => ['tokens.per_reference_image', -765],
    'a rate sent as a number' => ['rates.output_tokens', 40],
]);
