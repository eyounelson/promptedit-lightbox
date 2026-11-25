<?php

namespace App\Data\Generation;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;

final readonly class GenerationData
{
    public function __construct(
        public string $providerId,
        public ?string $reference,
        public GenerationStatus $status,
        public RatesData $rates,
        public ?UsageData $usage,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /** @param  array<string, mixed>  $generation */
    public static function fromArray(array $generation): self
    {
        $status = $generation['status'] === 'succeeded'
            ? GenerationStatus::Successful
            : GenerationStatus::from($generation['status']);

        return new self(
            providerId: $generation['id'],
            reference: $generation['metadata']['reference'] ?? null,
            status: $status,
            rates: RatesData::fromArray($generation['rates']),
            usage: $status === GenerationStatus::Successful ? UsageData::fromArray($generation['usage']) : null,
            imageUrl: $generation['image_url'],
            imageUrlExpiresAt: self::date($generation['image_url_expires_at']),
            errorCode: $generation['error']['code'] ?? null,
            errorMessage: $generation['error']['message'] ?? null,
            startedAt: self::date($generation['started_at']),
            completedAt: self::date($generation['completed_at']),
        );
    }

    private static function date(?string $date): ?CarbonImmutable
    {
        return $date === null ? null : CarbonImmutable::parse($date);
    }
}
