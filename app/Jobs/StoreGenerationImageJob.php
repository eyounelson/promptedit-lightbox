<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Http;

#[Tries(3)]
#[Backoff(300)]
class StoreGenerationImageJob implements ShouldQueue
{
    use Queueable;

    private const int ConnectTimeoutSeconds = 5;

    private const int DownloadTimeoutSeconds = 30;

    private const int OverlapLockSeconds = 120;

    public function __construct(public Generation $generation)
    {
        $this->onQueue('generations');
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping((string) $this->generation->id))
                ->dontRelease()
                ->expireAfter(self::OverlapLockSeconds),
        ];
    }

    public function handle(): void
    {
        if ($this->generation->status !== GenerationStatus::Successful) {
            return;
        }

        if ($this->generation->image_url === null) {
            return;
        }

        if ($this->generation->hasMedia(Generation::ImageCollection)) {
            return;
        }

        if (! $this->generation->image_url_expires_at?->isFuture()) {
            return;
        }

        $image = Http::connectTimeout(self::ConnectTimeoutSeconds)
            ->timeout(self::DownloadTimeoutSeconds)
            ->get($this->generation->image_url)
            ->throw();

        $this->generation
            ->addMediaFromString($image->body())
            ->usingFileName("{$this->generation->reference}.png")
            ->toMediaCollection(Generation::ImageCollection);
    }
}
