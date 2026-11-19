<?php

namespace App\Http\Controllers;

use App\Billing\CreditLedger;
use App\Billing\Nanodollars;
use App\Models\CreditTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    public function index(Request $request): Response
    {
        $transactions = $request->user()->creditTransactions()
            ->with('generation:id,uuid,prompt')
            ->latest('id')
            ->paginate(20)
            ->through(fn (CreditTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type->value,
                'label' => $transaction->type->label(),
                'amount' => Nanodollars::toDecimal($transaction->amount_nanos),
                'balance_after' => Nanodollars::toDecimal($transaction->balance_after_nanos),
                'generation' => $transaction->generation?->only(['uuid', 'prompt']),
                'created_at' => $transaction->created_at->toIso8601String(),
            ]);

        return Inertia::render('credits/Index', [
            'packs' => config('billing.credit_packs_usd'),
            'transactions' => $transactions,
        ]);
    }

    public function store(Request $request, CreditLedger $ledger): RedirectResponse
    {
        $input = $request->validate([
            'dollars' => ['required', 'integer', Rule::in(config('billing.credit_packs_usd'))],
        ]);

        $ledger->purchase($request->user(), Nanodollars::fromDollars($input['dollars']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added \${$input['dollars']} in credits."]);

        return back();
    }
}
