<?php

namespace App\Services\Generation;

use App\Jobs\SendGenerationsJob;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

final readonly class SendingPause
{
    private const string CacheKey = 'generations.sending-pause';

    public function __construct(
        public CarbonImmutable $until,
        public string $reason,
    ) {}

    public static function start(CarbonInterface $until, string $reason): void
    {
        Cache::put(self::CacheKey, ['until' => $until->getTimestamp(), 'reason' => $reason], $until);

        SendGenerationsJob::dispatch()->delay($until);
    }

    public static function current(): ?self
    {
        $pause = Cache::get(self::CacheKey);

        if ($pause === null) {
            return null;
        }

        $until = CarbonImmutable::createFromTimestamp($pause['until']);

        if (! $until->isFuture()) {
            return null;
        }

        return new self($until, $pause['reason']);
    }
}
