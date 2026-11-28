<?php

namespace App\Exceptions;

use App\Support\Money;
use RuntimeException;

class InsufficientCreditsException extends RuntimeException
{
    public function __construct(public readonly Money $amount)
    {
        parent::__construct("The available credits are {$amount->toDollars()} short of the estimate.");
    }
}
