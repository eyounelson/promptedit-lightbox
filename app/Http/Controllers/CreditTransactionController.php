<?php

namespace App\Http\Controllers;

use App\Actions\Credit\PurchaseCreditsAction;
use App\Http\Requests\CreditPurchaseRequest;
use App\Models\CreditTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CreditTransactionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('credits/Index', [
            'packs' => collect(config()->array('lightbox.credit_packs'))
                ->map(fn (string $pack): array => ['amount' => $pack, 'label' => "\${$pack}"]),
            'transactions' => $request->user()
                ->creditTransactions()
                ->with('generation')
                ->latest('id')
                ->paginate(10)
                ->through(fn (CreditTransaction $transaction): array => [
                    'id' => $transaction->id,
                    'type' => $transaction->type,
                    'amount' => $transaction->amount,
                    'balanceAfter' => $transaction->balance_after,
                    'prompt' => $transaction->generation?->prompt,
                    'createdAt' => $transaction->created_at?->format('j M Y, H:i').' UTC',
                ]),
        ]);
    }

    public function store(CreditPurchaseRequest $request, PurchaseCreditsAction $purchaseCredits): RedirectResponse
    {
        DB::transaction(fn () => $purchaseCredits->execute($request->user(), $request->amount()));

        return to_route('credits.index');
    }
}
