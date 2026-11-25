<?php

use App\Data\Generation\RatesData;

test('a rate that is not an exact decimal string is rejected', function (mixed $rate): void {
    $rates = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => $rate,
    ];

    expect(fn () => RatesData::fromArray($rates))->toThrow(UnexpectedValueException::class);
})->with([
    'a JSON number' => [12.5],
    'missing' => [null],
    'negative' => ['-12.50'],
    'an exponent' => ['1.25e1'],
]);
