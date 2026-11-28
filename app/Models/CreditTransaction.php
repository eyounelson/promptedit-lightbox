<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\CreditTransactionType;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property CreditTransactionType $type
 * @property Money $amount
 * @property Money $balance_after
 * @property int|null $generation_id
 * @property CarbonImmutable|null $created_at
 */
#[Unguarded]
class CreditTransaction extends Model
{
    public const null UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => CreditTransactionType::class,
            'amount' => MoneyCast::class,
            'balance_after' => MoneyCast::class,
        ];
    }
}
