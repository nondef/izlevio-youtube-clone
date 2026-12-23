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
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Geliştirmede giriş yapılacak hesap (şifre: "password") */
    public const DEMO_EMAIL = 'demo@example.com';

    /**
     * Geliştirme için küçük ama gerçekçi bir demo veri seti oluşturur.
     * Tüm demo kullanıcıların şifresi: "password"; giriş için DEMO_EMAIL.
     */
    public function run(): void
    {
        // İkinci kez çalıştırılırsa demo veri çoğaltılmaz (sıfırdan kurmak için: migrate:fresh --seed)
        if (User::where('email', self::DEMO_EMAIL)->exists()) {
            $this->command?->warn('Demo veri zaten var; atlandı.');

            return;
        }

        $users = User::factory(12)->create()
            ->tap(fn ($users) => $users->first()->update(['email' => self::DEMO_EMAIL]));
        $channels = $users->map(fn (User $user) => Channel::factory()->for($user)->create());

        $videos = Video::factory(72)->recycle($channels)->create();

        // Stüdyoda görünsün diye demo kanalın birkaç videosu gizli
        $videos->where('channel_id', $channels->first()->id)->take(2)
            ->each(fn (Video $video) => $video->update(['is_published' => false]));

        // Her videoya 0-4 etiket (BannedWord gibi başka seeder'ların eklediği etiket varsa yeniden kullanılır)
        $tags = collect(['laravel', 'vue', 'inertia', 'tailwind', 'php', 'javascript', 'oyun', 'müzik', 'vlog', 'eğitim', 'inceleme', 'canlı'])
            ->map(fn (string $name) => Tag::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]));

        $videos->each(fn (Video $video) => $video->tags()->attach($tags->random(rand(0, 4))->pluck('id')));

        $users->each(function (User $user) use ($channels) {
            $channels->where('user_id', '!==', $user->id)
                ->random(rand(1, 4))
                ->each(fn (Channel $channel) => Subscription::factory()->for($user)->for($channel)->create());
        });

        // Stüdyo grafiği için son 28 güne yayılmış izlenmeler (her kullanıcı bir videoyu bir kez sayar)
        $videos->each(function (Video $video) use ($channels) {
            $channels->where('id', '!==', $video->channel_id)->random(rand(0, 10))->each(function (Channel $viewer) use ($video) {
                $watchedAt = self::between($video->created_at->max(now()->subDays(27)), now());

                $video->watchHistory()->create([
                    'user_id' => $viewer->user_id,
                    'created_at' => $watchedAt,
                    'updated_at' => $watchedAt,
                ]);
            });
        });

        $videos->each(function (Video $video) use ($users) {
            $users->random(rand(0, 8))->each(
                fn (User $user) => $video->votes()->create(['user_id' => $user->id, 'type' => rand(0, 5) ? 'up' : 'down'])
            );

            // Yorumlar videodan, yanıtlar yorumdan sonra yazılmış olur
            Comment::factory(rand(0, 6))->recycle($users)->for($video)
                ->state(fn () => self::timestamps($video->created_at))
                ->create()
                ->each(function (Comment $comment) use ($users, $video) {
                    Comment::factory(rand(0, 1) ? 0 : rand(1, 4))
                        ->recycle($users)
                        ->for($video)
                        ->state(fn () => self::timestamps($comment->created_at))
                        ->create(['comment_id' => $comment->id]);
                });
        });

        $this->call(BannedWordSeeder::class);
    }

    /** @return array{created_at: Carbon, updated_at: Carbon} verilen andan sonra rastgele bir zaman */
    private static function timestamps(Carbon $after): array
    {
        $at = self::between($after, now());

        return ['created_at' => $at, 'updated_at' => $at];
    }

    private static function between(Carbon $from, Carbon $to): Carbon
    {
        return Carbon::createFromTimestamp(rand($from->getTimestamp(), max($from->getTimestamp(), $to->getTimestamp())));
    }
}
