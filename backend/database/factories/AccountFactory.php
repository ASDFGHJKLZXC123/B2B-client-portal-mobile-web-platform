<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Account>
 */
class AccountFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'        => User::factory(),
            'account_number' => 'ACC-' . strtoupper($this->faker->unique()->bothify('??######')),
            'balance'        => $this->faker->randomFloat(2, 500, 50_000),
            'currency'       => 'USD',
            'status'         => 'active',
        ];
    }

    public function frozen(): static
    {
        return $this->state(['status' => 'frozen']);
    }

    public function closed(): static
    {
        return $this->state(['status' => 'closed']);
    }
}
