<?php

namespace Database\Factories;

use App\Enums\TranscodeStatus;
use App\Enums\VideoCategory;
use App\Enums\VideoPublished;
use App\Models\Channel;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Video>
 */
class VideoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $id = (string) Str::ulid();
        $createdAt = $this->faker->dateTimeBetween('-1 year');

        return [
            'id' => $id,
            'channel_id' => Channel::factory(),
            'title' => rtrim($this->faker->sentence(rand(3, 9)), '.'),
            'description' => $this->faker->paragraphs(2, true),
            'category' => $this->faker->optional(0.85)->randomElement(VideoCategory::cases()),
            'thumbnail' => "https://picsum.photos/seed/{$id}/640/360",
            'view_count' => $this->faker->numberBetween(0, 250000),
            'duration' => $this->faker->numberBetween(15, 2 * 3600),
            'is_published' => true,
            'playable_at' => $createdAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(['is_published' => false]);
    }

    /** İşlenmekte, henüz hiçbir kalitesi hazır değil (izlenemez) */
    public function processing(int $percentage = 40): static
    {
        return $this->state(['playable_at' => null])
            ->afterCreating(fn (Video $video) => $video->transcodes()->create([
                'status' => TranscodeStatus::Processing,
                'progress' => $percentage,
            ]));
    }
}
