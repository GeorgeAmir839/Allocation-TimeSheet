<?php

namespace Database\Factories;

use App\Models\TimesheetEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TimesheetEntry>
 */
class TimesheetEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $project = fake()->randomElement(['OSS-IHF', 'Credit Agricole Portal Revamp']);

        return [
            'upload_id' => null,
            'vsts_id' => fake()->numberBetween(1000000, 1200000),
            'hours' => fake()->randomElement([0.25, 0.5, 1, 1.5, 2, 3, 4, 6, 8]),
            'resource_name' => fake()->name(),
            'project_name' => $project,
            'area_name' => $project.'\\Support 2026',
            'task_name' => fake()->sentence(4),
            'iteration_name' => $project.'\\Support 2026',
            'work_date' => fake()->dateTimeBetween('2026-10-01', '2026-10-29')->format('Y-m-d'),
            'status' => TimesheetEntry::STATUS_APPROVED,
        ];
    }

    /**
     * Mark the entry as rejected in the source system.
     */
    public function rejected(): static
    {
        return $this->state(fn (): array => ['status' => TimesheetEntry::STATUS_REJECTED]);
    }
}
