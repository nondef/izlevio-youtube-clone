<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Geliştirme verisi kurulabiliyor ve tutarlı mı? */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_consistent(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertNotNull(User::firstWhere('email', DatabaseSeeder::DEMO_EMAIL));
        $this->assertSame(12, Channel::count());
        $this->assertSame(72, Video::count());

        // Yorum videodan, yanıt ana yorumdan önce yazılmış olamaz
        Comment::withHidden()->with('video', 'parent')->get()->each(function (Comment $comment) {
            $this->assertTrue($comment->created_at->gte($comment->video->created_at));

            if ($comment->parent) {
                $this->assertTrue($comment->created_at->gte($comment->parent->created_at));
            }
        });

        // İkinci çalıştırma veriyi çoğaltmaz
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(72, Video::count());
    }
}
