<?php

namespace Database\Factories;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Upload>
 */
class UploadFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'original_name' => fake()->word().'.xlsx',
            'stored_path' => 'uploads/'.fake()->uuid().'.xlsx',
            'status' => Upload::STATUS_COMPLETED,
            'rows_read' => 0,
            'rows_imported' => 0,
            'rows_rejected' => 0,
            'rows_replaced' => 0,
        ];
    }
}
