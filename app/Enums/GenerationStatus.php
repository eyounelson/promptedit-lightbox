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

    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Processing => 1,
            self::Successful, self::Failed => 2,
        };
    }
}
