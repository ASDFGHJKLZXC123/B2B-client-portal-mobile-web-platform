<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id'    => User::factory(),
            'account_id' => null,
            'type'       => 'statement',
            'status'     => 'pending',
            'parameters' => [
                'from' => $this->faker->dateTimeBetween('-6 months', '-1 month')->format('Y-m-d'),
                'to'   => $this->faker->dateTimeBetween('-1 month', 'yesterday')->format('Y-m-d'),
            ],
        ];
    }

    public function ready(): static
    {
        return $this->state([
            'status'          => 'ready',
            'file_disk'       => 'local',
            'file_path'       => 'documents/test.pdf',
            'file_size_bytes' => 12_345,
            'expires_at'      => now()->addDays(30),
        ]);
    }

    public function failed(): static
    {
        return $this->state([
            'status' => 'failed',
            'error'  => 'PDF generation failed.',
        ]);
    }
}
