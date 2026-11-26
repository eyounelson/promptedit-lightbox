<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Webhooks\WebhookFactory;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\DB;

#[Tries(5)]
#[Backoff(10, 30, 60, 300)]
class ProcessWebhookEventJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public WebhookEvent $event)
    {
        $this->onQueue('generations');
    }

    public function handle(): void
    {
        DB::transaction(function (): void {
            $event = WebhookEvent::query()
                ->lockForUpdate()
                ->findOrFail($this->event->id);

            if ($event->processed_at !== null) {
                return;
            }

            WebhookFactory::make($event->provider)->handle($event);

            $event->update(['processed_at' => now()]);
        });
    }
}
