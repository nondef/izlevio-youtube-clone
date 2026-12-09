<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Comment>
 */
class CommentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $createdAt = $this->faker->dateTimeBetween('-2 months');

        return [
            'user_id' => User::factory(),
            'video_id' => Video::factory(),
            'content' => $this->faker->realText(rand(30, 240)),
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }
}
