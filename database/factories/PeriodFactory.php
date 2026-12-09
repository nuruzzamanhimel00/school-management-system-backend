<?php

namespace Database\Factories;

use App\Models\Period;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Period>
 */
class PeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $order = fake()->unique()->numberBetween(1, 99999);

        return [
            'shift_id' => Shift::factory(),
            'name' => 'Period '.$order,
            'start_time' => '08:00:00',
            'end_time' => '08:45:00',
            'sort_order' => $order,
            'is_break' => false,
        ];
    }
}
