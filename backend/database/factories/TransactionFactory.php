<?php

namespace Database\Factories;

use App\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Transaction>
 */
class TransactionFactory extends Factory
{
    public function definition(): array
    {
        $type   = $this->faker->randomElement(['credit', 'debit']);
        $amount = $this->faker->randomFloat(2, 10, 5_000);

        return [
            'account_id'    => Account::factory(),
            'type'          => $type,
            'amount'        => $amount,
            'balance_after' => $this->faker->randomFloat(2, 0, 100_000),
            'description'   => $this->faker->sentence(4, true),
            'reference'     => 'TXN-' . strtoupper($this->faker->unique()->bothify('??######')),
            'currency'      => 'USD',
        ];
    }
}
