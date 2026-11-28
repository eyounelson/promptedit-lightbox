<?php

namespace App\Actions\Credit;

use App\Enums\CreditTransactionType;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;

class PayForGenerationAction
{
    public function execute(Generation $generation): void
    {
        $lockedUser = User::query()
            ->lockForUpdate()
            ->findOrFail($generation->user_id);

        $balance = $lockedUser->balance->minus($generation->price);

        $lockedUser->creditTransactions()->create([
            'type' => CreditTransactionType::Payment,
            'amount' => Money::zero()->minus($generation->price),
            'balance_after' => $balance,
            'generation_id' => $generation->id,
        ]);

        $lockedUser->balance = $balance;
        $lockedUser->save();
    }
}
