<?php

namespace App\Actions\Credit;

use App\Enums\CreditTransactionType;
use App\Models\User;
use App\Support\Money;

class PurchaseCreditsAction
{
    public function execute(User $user, Money $amount): void
    {
        $lockedUser = User::query()
            ->lockForUpdate()
            ->findOrFail($user->id);

        $balance = $lockedUser->balance->plus($amount);

        $lockedUser->creditTransactions()->create([
            'type' => CreditTransactionType::Purchase,
            'amount' => $amount,
            'balance_after' => $balance,
        ]);

        $lockedUser->balance = $balance;
        $lockedUser->save();
    }
}
