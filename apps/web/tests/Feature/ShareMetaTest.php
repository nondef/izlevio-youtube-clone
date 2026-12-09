<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bağlantı önizlemeleri (WhatsApp, X, Discord...) ve arama motorları için sayfanın ilk
 * HTML'inde sunucuda yazılan etiketler.
 */
class ShareMetaTest extends TestCase
{
    use RefreshDatabase;

    public function test_video_page_has_preview_tags_with_its_title_and_thumbnail(): void
    {
        $video = Video::factory()->create([
            'title' => 'Ege kıyıları',
            'description' => "Bodrum'dan Kaş'a <b>bir hafta</b>\n\nyol günlüğü",
            'thumbnail' => 'https://cdn.test/kapak.jpg',
        ]);

        $html = $this->get(route('view', ['v' => $video->id]))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:title" content="Ege kıyıları">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="video.other">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://cdn.test/kapak.jpg">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.e(route('view', ['v' => $video->id])).'">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        // Açıklama HTML'den arındırılır, tek satıra indirilir
        $this->assertStringContainsString('content="Bodrum&#039;dan Kaş&#039;a bir hafta yol günlüğü"', $html);
        $this->assertStringContainsString('<title data-inertia>Ege kıyıları · '.config('app.name').'</title>', $html);
    }

    public function test_titles_cannot_break_out_of_the_tags(): void
    {
        $video = Video::factory()->create(['title' => '"><script>alert(1)</script>']);

        $html = $this->get(route('view', ['v' => $video->id]))->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('content="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);
    }

    public function test_private_video_is_hidden_from_others_and_not_indexed_for_its_owner(): void
    {
        $owner = User::factory()->create();
        $channel = Channel::factory()->for($owner)->create();
        $video = Video::factory()->unpublished()->create(['channel_id' => $channel->id, 'title' => 'Gizli taslak']);

        // "Gizli: yalnızca siz görebilirsiniz": başkası için video yokmuş gibi
        $this->get(route('view', ['v' => $video->id]))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('view', ['v' => $video->id]))->assertNotFound();

        // Sahibi izleyebilir; ama sayfa önizlemelere ve aramaya içerik vermez
        $html = $this->actingAs($owner)->get(route('view', ['v' => $video->id]))->assertOk()->getContent();

        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="'.e(config('app.name')).'">', $html);
        $this->assertStringNotContainsString('content="Gizli taslak"', $html);
        $this->assertStringNotContainsString('<meta property="og:image"', $html);
    }

    public function test_video_still_processing_is_only_visible_to_its_owner(): void
    {
        $video = Video::factory()->processing()->create();

        $this->get(route('view', ['v' => $video->id]))->assertNotFound();
    }

    public function test_channel_pages_share_the_channel_name_and_photo(): void
    {
        $channel = Channel::factory()->create(['name' => 'Gezgin Kamera', 'description' => 'Haftada bir yeni rota.']);

        foreach (['channel.home', 'channel.videos', 'channel.about'] as $route) {
            $html = $this->get(route($route, ['identifier' => $channel->identifier]))->assertOk()->getContent();

            $this->assertStringContainsString('<meta property="og:title" content="Gezgin Kamera">', $html, $route);
            $this->assertStringContainsString('<meta property="og:type" content="profile">', $html, $route);
            $this->assertStringContainsString('<meta property="og:description" content="Haftada bir yeni rota.">', $html, $route);
            $this->assertStringContainsString('<meta property="og:image" content="'.e($channel->channel_photo_url).'">', $html, $route);
        }
    }

    public function test_other_pages_get_the_site_defaults(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:site_name" content="'.e(config('app.name')).'">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="'.e(config('app.name')).'">', $html);
        $this->assertStringContainsString('<meta name="description" content="Videolar izleyin', $html);
        $this->assertStringNotContainsString('noindex', $html);
    }
}
