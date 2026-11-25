<?php

use App\Data\Generation\UsageData;

test('a token count that is not a whole number of zero or more is rejected', function (mixed $count): void {
    $usage = [
        'input_text_tokens' => 12,
        'input_image_tokens' => 765,
        'output_tokens' => 6_450,
        'reasoning_tokens' => $count,
    ];

    expect(fn () => UsageData::fromArray($usage))->toThrow(UnexpectedValueException::class);
})->with([
    'negative' => [-1],
    'a string' => ['3184'],
    'a float' => [3184.0],
    'missing' => [null],
]);

test('zero token counts are valid usage', function (): void {
    $usage = UsageData::fromArray([
        'input_text_tokens' => 12,
        'input_image_tokens' => 0,
        'output_tokens' => 280,
        'reasoning_tokens' => 0,
        'total_tokens' => 292,
    ]);

    expect($usage->inputImageTokens)->toBe(0)
        ->and($usage->reasoningTokens)->toBe(0);
});
