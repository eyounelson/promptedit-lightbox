<?php

namespace App\Data\Generation;

use App\Support\Money;

final readonly class EstimateData
{
    public function __construct(
        public Money $lowest,
        public Money $highest,
    ) {}
}
