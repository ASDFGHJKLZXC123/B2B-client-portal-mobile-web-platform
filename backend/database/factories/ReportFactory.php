<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Report>
 */
class ReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type'         => $this->faker->randomElement(['daily_transactions', 'monthly_summary']),
            'status'       => 'pending',
            'parameters'   => ['date' => $this->faker->date()],
            'generated_by' => null,
        ];
    }

    public function ready(): static
    {
        return $this->state([
            'status'          => 'ready',
            'file_disk'       => 'local',
            'file_path'       => 'reports/test.csv',
            'file_size_bytes' => 4_096,
            'row_count'       => 42,
        ]);
    }

    public function failed(): static
    {
        return $this->state([
            'status' => 'failed',
            'error'  => 'Report generation failed.',
        ]);
    }
}
