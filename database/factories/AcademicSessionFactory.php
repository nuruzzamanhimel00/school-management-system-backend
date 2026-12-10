<?php

namespace Database\Factories;

use App\Models\AcademicSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicSession>
 */
class AcademicSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Starts above the years tests name explicitly (2030, 2031), which would otherwise collide at random.
            'name' => (string) fake()->unique()->numberBetween(2040, 2099),
            'start_date' => '2030-01-01',
            'end_date' => '2030-12-31',
            'is_current' => false,
            'status' => 'upcoming',
        ];
    }
}
