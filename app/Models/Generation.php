<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\GenerationQuality;
use App\Enums\GenerationSize;
use App\Enums\GenerationStatus;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property string $reference
 * @property int $user_id
 * @property string $provider
 * @property string|null $provider_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property GenerationSize $size
 * @property GenerationQuality $quality
 * @property list<string> $reference_images
 * @property array<string, string> $rates
 * @property int $markup_bps
 * @property Money $estimate
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property Money|null $provider_cost
 * @property Money|null $price
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $send_attempts
 * @property CarbonImmutable|null $waiting_until
 * @property string|null $waiting_reason
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[RouteKey('reference')]
#[Unguarded]
class Generation extends Model implements HasMedia
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    use HasUlids;
    use InteractsWithMedia;

    public const string ImageCollection = 'image';

    private const int ImageUrlCacheMinutes = 55;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['reference'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::ImageCollection)->singleFile();
    }

    public function canBeCancelled(): bool
    {
        return $this->status === GenerationStatus::Queued && $this->submitted_at === null;
    }

    public function displayImageUrl(): ?string
    {
        $storedImage = $this->getFirstMedia(self::ImageCollection);

        if ($storedImage !== null) {
            return Cache::remember(
                "generation-image-url.{$storedImage->id}",
                now()->addMinutes(self::ImageUrlCacheMinutes),
                fn (): string => $storedImage->getTemporaryUrl(now()->addMinutes(self::ImageUrlCacheMinutes + 5)),
            );
        }

        return $this->image_url_expires_at?->isFuture() ? $this->image_url : null;
    }

    public function markAsFailed(string $errorCode, string $errorMessage): void
    {
        $this->update([
            'status' => GenerationStatus::Failed,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
            'provider_cost' => Money::zero(),
            'price' => Money::zero(),
            'waiting_until' => null,
            'waiting_reason' => null,
            'completed_at' => now(),
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => GenerationSize::class,
            'quality' => GenerationQuality::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'estimate' => MoneyCast::class,
            'provider_cost' => MoneyCast::class,
            'price' => MoneyCast::class,
            'waiting_until' => 'datetime',
            'metadata' => 'array',
            'image_url_expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
