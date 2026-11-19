<?php

namespace App\Billing;

use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreditLedger
{
    public function purchase(User $user, int $amount): CreditTransaction
    {
        return DB::transaction(fn () => $this->record($user->id, null, TransactionType::Purchase, $amount));
    }

    public function hold(Generation $generation, int $amount): CreditTransaction
    {
        return $this->record($generation->user_id, $generation, TransactionType::Hold, -$amount);
    }

    public function charge(Generation $generation, int $price): void
    {
        $this->releaseHold($generation);
        $this->record($generation->user_id, $generation, TransactionType::Charge, -$price);
    }

    public function releaseHold(Generation $generation): void
    {
        $hold = $generation->creditTransactions()->where('type', TransactionType::Hold)->first();

        if ($hold) {
            $this->record($generation->user_id, $generation, TransactionType::HoldRelease, -$hold->amount_nanos);
        }
    }

    private function record(int $userId, ?Generation $generation, TransactionType $type, int $amount): CreditTransaction
    {
        $user = User::query()->lockForUpdate()->findOrFail($userId);
        $user->balance_nanos += $amount;
        $user->save();

        return CreditTransaction::query()->create([
            'user_id' => $user->id,
            'generation_id' => $generation?->id,
            'type' => $type,
            'amount_nanos' => $amount,
            'balance_after_nanos' => $user->balance_nanos,
            'created_at' => now(),
        ]);
    }
}
