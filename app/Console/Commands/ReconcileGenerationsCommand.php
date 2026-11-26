<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Jobs\ProcessWebhookEventJob;
use App\Jobs\SendGenerationsJob;
use App\Jobs\StoreGenerationImageJob;
use App\Jobs\SyncGenerationJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('generations:reconcile')]
#[Description('Finish generations whose webhooks were lost, process stuck webhook events, copy missing images and restart sending.')]
class ReconcileGenerationsCommand extends Command
{
    private const int SyncAfterMinutes = 2;

    private const int RetryWebhookEventsAfterMinutes = 1;

    private const int StopRetryingWebhookEventsAfterMinutes = 60;

    public function handle(): int
    {
        Generation::query()
            ->whereNotNull('provider_id')
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->where(fn (Builder $query) => $query
                ->whereNull('synced_at')
                ->orWhere('synced_at', '<=', now()->subMinutes(self::SyncAfterMinutes)))
            ->each(fn (Generation $generation) => SyncGenerationJob::dispatch($generation));

        WebhookEvent::query()
            ->whereNull('processed_at')
            ->where('created_at', '<=', now()->subMinutes(self::RetryWebhookEventsAfterMinutes))
            ->where('created_at', '>', now()->subMinutes(self::StopRetryingWebhookEventsAfterMinutes))
            ->each(fn (WebhookEvent $event) => ProcessWebhookEventJob::dispatch($event));

        Generation::query()
            ->where('status', GenerationStatus::Successful)
            ->where('image_url_expires_at', '>', now())
            ->whereDoesntHave('media')
            ->each(fn (Generation $generation) => StoreGenerationImageJob::dispatch($generation));

        SendGenerationsJob::dispatch();

        return self::SUCCESS;
    }
}
