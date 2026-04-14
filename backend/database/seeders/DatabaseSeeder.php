<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Creates roles, permissions, and 3 named test users (admin, manager, client)
        $this->call(RolesAndPermissionsSeeder::class);

        // Give the seeded client user a realistic account with many transactions
        $client = User::where('email', 'client@example.com')->first();
        $this->seedAccount($client);

        // Give the manager and admin accounts too (useful for manager-access tests)
        foreach (['admin@example.com', 'manager@example.com'] as $email) {
            $this->seedAccount(User::where('email', $email)->first(), txCount: 10);
        }

        // 2 additional factory client users, each with 55 transactions
        User::factory()->count(2)->create()->each(function (User $user) {
            $user->assignRole('client');
            $this->seedAccount($user);
        });
    }

    /**
     * Create an Account with transactions for the given user.
     */
    private function seedAccount(User $user, int $txCount = 55): void
    {
        $account = Account::factory()->create(['user_id' => $user->id]);
        Transaction::factory()->count($txCount)->create(['account_id' => $account->id]);
    }
}
