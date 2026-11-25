<?php

use Illuminate\Support\Facades\File;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');

function pixelforgeFixture(string $name): array
{
    return File::json(__DIR__."/Fixtures/pixelforge/{$name}.json", JSON_THROW_ON_ERROR);
}
