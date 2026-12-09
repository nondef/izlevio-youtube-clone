<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use App\Support\StartTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShareEmbedTest extends TestCase
{
    use RefreshDatabase;

    private function video(array $attributes = []): Video
    {
        $channel = Channel::factory()->for(User::factory())->create();

        return Video::factory()->for($channel)->create(['duration' => 600, ...$attributes]);
    }

    public function test_start_time_accepts_youtube_formats(): void
    {
        foreach (['90' => 90, '90s' => 90, '1m30s' => 90, '1h2m3s' => 3723, '1:30' => 90, '1:02:03' => 3723, '2M' => 120] as $value => $seconds) {
            $this->assertSame($seconds, StartTime::parse((string) $value), "t={$value}");
        }

        foreach (['', 'abc', '0', '-5', '1:5', ['x'], null] as $value) {
            $this->assertNull(StartTime::parse($value));
        }

        // Videonun sonunu aşan zaman baştan başlar
        $this->assertNull(StartTime::parse('500', 300));
    }

    public function test_watch_page_starts_at_shared_time(): void
    {
        $video = $this->video();

        $this->get(route('view', ['v' => $video->id, 't' => '1m30s']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('startAt', 90));
    }

    public function test_embed_page_renders_public_video_and_can_be_framed(): void
    {
        $video = $this->video();

        $this->get(route('embed', ['video' => $video->id, 'start' => '1:30']))
            ->assertOk()
            ->assertHeader('Content-Security-Policy', 'frame-ancestors *')
            ->assertHeaderMissing('X-Frame-Options')
            ->assertSee('data-start="90"', false)
            ->assertSee(e($video->title), false);
    }

    public function test_embed_page_hides_private_and_missing_videos(): void
    {
        $this->get(route('embed', ['video' => $this->video(['is_published' => false])->id]))
            ->assertNotFound()
            ->assertHeader('Content-Security-Policy', 'frame-ancestors *')
            ->assertSee('Video kullanılamıyor');

        $this->get(route('embed', ['video' => '01jxxxxxxxxxxxxxxxxxxxxxxx']))->assertNotFound();
    }

    public function test_other_pages_cannot_be_framed_by_other_sites(): void
    {
        $this->get(route('view', ['v' => $this->video()->id]))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
    }
}
