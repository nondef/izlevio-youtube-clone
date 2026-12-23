<?php

namespace Tests\Feature;

use App\Actions\Videos\DeleteVideo;
use App\Enums\TranscodeStatus;
use App\Events\PublicVideosChanged;
use App\Events\StudioVideoChanged;
use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RealtimeTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    public function test_studio_receives_created_progress_and_deleted_events_on_its_private_channel(): void
    {
        Event::fake([StudioVideoChanged::class, PublicVideosChanged::class]);
        $channel = $this->owner()->channel;

        $video = Video::factory()->unpublished()->processing(10)->create(['channel_id' => $channel->id]);

        Event::assertDispatched(StudioVideoChanged::class, fn ($event) => $event->payload['type'] === 'created'
            && $event->broadcastOn()->name === "private-studio.{$channel->id}");

        $video->latestTranscode->update(['progress' => 40]);

        Event::assertDispatched(StudioVideoChanged::class, fn ($event) => $event->payload['type'] === 'updated'
            && $event->payload['changes'] === ['processing_percentage']
            && $event->payload['processing_percentage'] === 40);

        // İzlenmeyen alanlar (ör. görüntülenme) yayın yapmaz
        Event::fake([StudioVideoChanged::class]);
        $video->update(['view_count' => 5]);
        Event::assertNotDispatched(StudioVideoChanged::class);

        // İşlenmekte olan video silinince iş serviste de iptal edilir (bkz. TranscodingTest)
        Http::fake();
        app(DeleteVideo::class)($video);
        Event::assertDispatched(StudioVideoChanged::class, fn ($event) => $event->payload['type'] === 'deleted');
    }

    public function test_public_pages_are_notified_only_when_site_visibility_changes(): void
    {
        Event::fake([StudioVideoChanged::class, PublicVideosChanged::class]);
        $channel = $this->owner()->channel;

        // Yayınlanmak üzere işaretli, henüz işleniyor: sitede görünmez
        $video = Video::factory()->processing(50)->create([
            'channel_id' => $channel->id,
            'is_published' => true,
        ]);
        $video->latestTranscode->update(['progress' => 60]);
        Event::assertNotDispatched(PublicVideosChanged::class);

        // İlk kalite hazır: diğerleri işlenirken sitede görünür oldu
        $video->latestTranscode->update(['progress' => 70]);
        $video->update(['playable_at' => now()]);
        Event::assertDispatchedTimes(PublicVideosChanged::class, 1);
        Event::assertDispatched(PublicVideosChanged::class, fn ($event) => $event->broadcastOn()->name === 'videos'
            && $event->broadcastWith() === ['video_id' => $video->id, 'channel_id' => $channel->id]);

        // İşleme bitti: zaten görünüyordu, site yeniden bildirilmez
        $video->latestTranscode->update(['status' => TranscodeStatus::Ready, 'progress' => 100]);
        Event::assertDispatchedTimes(PublicVideosChanged::class, 1);

        // Gizlendi: sitede görünmez oldu
        Event::fake([PublicVideosChanged::class]);
        $video->update(['is_published' => false]);
        Event::assertDispatchedTimes(PublicVideosChanged::class, 1);

        // Gizli video izlenebilir olunca site etkilenmez
        Event::fake([PublicVideosChanged::class]);
        $hidden = Video::factory()->unpublished()->processing()->create(['channel_id' => $channel->id]);
        $hidden->update(['playable_at' => now()]);
        Event::assertNotDispatched(PublicVideosChanged::class);
    }

    public function test_only_the_channel_owner_can_listen_to_its_studio_channel(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);

        // Kanal tanımları açılışta o anki sürücüye (testlerde "null") kaydedilir; Reverb'e yeniden kaydet
        require base_path('routes/channels.php');

        $owner = $this->owner();
        $stranger = $this->owner();
        $request = ['channel_name' => "private-studio.{$owner->channel->id}", 'socket_id' => '1234.5678'];

        $this->actingAs($owner)->post('/broadcasting/auth', $request)->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($stranger)->post('/broadcasting/auth', $request)->assertForbidden();
    }

    public function test_unreachable_reverb_does_not_break_the_update(): void
    {
        // Reverb kapalı: yayın başarısız olur ama kayıt güncellenir
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
        ]);

        $video = Video::factory()->unpublished()->create(['channel_id' => $this->owner()->channel->id]);
        $video->update(['title' => 'Yeni başlık']);

        $this->assertSame('Yeni başlık', $video->fresh()->title);
    }
}
