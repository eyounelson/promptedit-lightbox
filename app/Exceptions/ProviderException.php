<?php

namespace App\Exceptions;

use App\Enums\ProviderError;
use Carbon\CarbonInterface;
use RuntimeException;

class ProviderException extends RuntimeException
{
    public function __construct(
        public readonly ProviderError $error,
        string $message,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public function retryAt(): CarbonInterface
    {
        return now()->addSeconds($this->retryAfter ?? config('services.pixelforge.retry_after'));
    }
}
