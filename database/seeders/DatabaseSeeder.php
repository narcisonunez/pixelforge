<?php

namespace Database\Seeders;

use App\Billing\CreditLedger;
use App\Billing\Nanodollars;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(CreditLedger $ledger): void
    {
        $admin = User::factory()->create([
            'name' => 'Operator',
            'email' => 'admin@example.com',
            'is_admin' => true,
        ]);

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $ledger->purchase($admin, Nanodollars::fromDollars(10));
        $ledger->purchase($user, Nanodollars::fromDollars(10));
    }
}
