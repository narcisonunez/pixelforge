<?php

use App\Billing\Nanodollars;
use App\Billing\TransactionType;
use App\Models\User;

it('adds a credit pack to the balance and the ledger', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/credits', ['dollars' => 10])->assertRedirect();

    expect($user->refresh()->balance_nanos)->toBe(Nanodollars::fromDollars(10))
        ->and($user->creditTransactions()->sole()->type)->toBe(TransactionType::Purchase);
});

it('only sells the advertised packs', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/credits', ['dollars' => 1000])->assertSessionHasErrors('dollars');

    expect($user->refresh()->balance_nanos)->toBe(0);
});
