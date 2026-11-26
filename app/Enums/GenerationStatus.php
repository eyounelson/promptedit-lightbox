<?php

namespace App\Enums;

enum GenerationStatus: string
{
    case Queued = 'queued';

    case Processing = 'processing';

    case Successful = 'successful';

    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this === self::Successful || $this === self::Failed;
    }
}
