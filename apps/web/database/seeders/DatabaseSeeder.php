<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Models\Comment;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Geliştirme için küçük ama gerçekçi bir demo veri seti oluşturur.
     * Tüm demo kullanıcıların şifresi: "password".
     */
    public function run(): void
    {
        $users = User::factory(12)->create();
        $channels = $users->map(fn (User $user) => Channel::factory()->for($user)->create());

        $videos = Video::factory(72)->recycle($channels)->create();

        // Her videoya 0-4 etiket
        $tags = collect(['laravel', 'vue', 'inertia', 'tailwind', 'php', 'javascript', 'oyun', 'müzik', 'vlog', 'eğitim', 'inceleme', 'canlı'])
            ->map(fn (string $name) => Tag::create(['name' => $name, 'slug' => Str::slug($name)]));

        $videos->each(fn (Video $video) => $video->tags()->attach($tags->random(rand(0, 4))->pluck('id')));

        $users->each(function (User $user) use ($channels) {
            $channels->where('user_id', '!==', $user->id)
                ->random(rand(1, 4))
                ->each(fn (Channel $channel) => Subscription::factory()->for($user)->for($channel)->create());
        });

        // Stüdyo grafiği için son 28 güne yayılmış izlenmeler (her kullanıcı bir videoyu bir kez sayar)
        $videos->each(function (Video $video) use ($channels) {
            $channels->where('id', '!==', $video->channel_id)->random(rand(0, 10))->each(
                fn (Channel $viewer) => $video->watchHistory()->create([
                    'user_id' => $viewer->user_id,
                    'created_at' => now()->subDays(rand(0, 27))->subMinutes(rand(0, 1440)),
                ])
            );
        });

        $videos->each(function (Video $video) use ($users) {
            $users->random(rand(0, 8))->each(
                fn (User $user) => $video->votes()->create(['user_id' => $user->id, 'type' => rand(0, 5) ? 'up' : 'down'])
            );

            Comment::factory(rand(0, 6))->recycle($users)->for($video)->create()
                ->each(function (Comment $comment) use ($users, $video) {
                    Comment::factory(rand(0, 1) ? 0 : rand(1, 4))
                        ->recycle($users)
                        ->for($video)
                        ->create(['comment_id' => $comment->id, 'created_at' => now()->subDays(rand(0, 10))]);
                });
        });

        $this->call(BannedWordSeeder::class);
    }
}
