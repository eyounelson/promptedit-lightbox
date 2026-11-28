<?php

namespace App\Http\Requests;

use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreditPurchaseRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', Rule::in(config('lightbox.credit_packs'))],
        ];
    }

    public function amount(): Money
    {
        return Money::fromDollars($this->string('amount')->toString());
    }
}
