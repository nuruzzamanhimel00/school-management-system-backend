<?php

namespace Database\Factories;

use App\Enums\SystemRole;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Teacher>
 */
class TeacherFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withRole(SystemRole::Teacher),
            'employee_id' => 'TCH-'.fake()->unique()->numerify('######'),
            'gender' => 'female',
            'phone' => '017'.fake()->numerify('########'),
            'joining_date' => '2020-01-01',
            'designation' => 'Assistant Teacher',
            'teacher_type' => 'full_time',
            'employment_status' => 'active',
        ];
    }
}
