<?php

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'admission_no' => 'ADM-'.fake()->unique()->numerify('######'),
            'student_uid' => 'STD-'.fake()->unique()->numerify('######'),
            'name' => fake()->name(),
            'date_of_birth' => '2014-05-10',
            'gender' => 'male',
            'nationality' => 'Bangladeshi',
            'father_name' => fake()->name('male'),
            'mother_name' => fake()->name('female'),
            'present_address' => 'Dhaka',
            'permanent_address' => 'Dhaka',
            'emergency_contact_name' => fake()->name(),
            'emergency_contact_phone' => '017'.fake()->numerify('########'),
            'admission_date' => '2030-01-01',
            'status' => 'active',
        ];
    }
}
