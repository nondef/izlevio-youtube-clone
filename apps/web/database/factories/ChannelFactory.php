<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\User;
use App\Traits\HasChannelPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Channel>
 */
class ChannelFactory extends Factory
{
    use HasChannelPhoto;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */

    protected $model = Channel::class;

    public function definition(): array
    {
        $name = $this->faker->firstName().' '.$this->faker->randomElement(['TV', 'Vlog', 'Studio', 'Oyun', 'Mutfak', 'Teknoloji', 'Gezi', 'Müzik']);

        return [
            'name' => $name,
            'user_id' => User::factory(),
            'identifier' => Str::slug($name).Str::lower(Str::random(3)),
            'photo' => $this->avatar($name),
            'cover_photo' => 'https://images.unsplash.com/photo-1550293038-06c7e135fcc8?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1171&q=80'
        ];
    }
}
