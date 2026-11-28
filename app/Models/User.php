<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\GenerationStatus;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Money $balance
 * @property bool $is_admin
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'is_admin'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<string, int|bool> */
    protected $attributes = [
        'balance' => 0,
        'is_admin' => false,
    ];

    /** @return HasMany<Generation, $this> */
    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class);
    }

    /** @return HasMany<CreditTransaction, $this> */
    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function reservedCredits(): Money
    {
        $reserved = $this->generations()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->sum('estimate');

        return Money::fromNanodollars((int) $reserved);
    }

    public function availableCredits(): Money
    {
        return $this->balance->minus($this->reservedCredits());
    }

    public function insufficientCreditsFor(Money $estimate): ?Money
    {
        $available = $this->availableCredits();

        if (! $estimate->isGreaterThan($available)) {
            return null;
        }

        return $estimate->minus($available);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'balance' => MoneyCast::class,
            'is_admin' => 'boolean',
        ];
    }
}
