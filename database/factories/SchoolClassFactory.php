<?php

namespace Database\Factories;

use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolClass>
 */
class SchoolClassFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $level = fake()->unique()->numberBetween(1, 120);

        return [
            'name' => 'Class '.$level,
            'level' => $level,
            'stage' => 'school',
            'sort_order' => $level,
            'is_active' => true,
        ];
    }
}
