<?php

namespace App\Enums;

enum GenerationQuality: string
{
    case Low = 'low';

    case Medium = 'medium';

    case High = 'high';

    public const self Default = self::Medium;
}
