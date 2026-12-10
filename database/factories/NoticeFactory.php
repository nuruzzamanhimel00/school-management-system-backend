<?php

namespace Database\Factories;

use App\Enums\NoticeAudience;
use App\Enums\NoticeType;
use App\Models\Notice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notice>
 */
class NoticeFactory extends Factory
{
    protected $model = Notice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'type' => NoticeType::General,
            'audience' => NoticeAudience::All,
            'is_public' => false,
            'send_email' => false,
            'is_published' => false,
        ];
    }
}
