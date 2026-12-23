<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Beklenmeyen girdilerin 500 yerine doğrulama hatası vermesi ve paylaşılan verinin sınırı */
class RequestHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_suggestions_reject_non_string_query(): void
    {
        $this->getJson(route('search', ['q' => ['a']]))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson(route('search', ['q' => str_repeat('a', 101)]))->assertUnprocessable();
        $this->getJson(route('search'))->assertOk()->assertExactJson([]);
    }

    public function test_playlist_store_validates_video_id_and_adds_the_video(): void
    {
        $user = User::factory()->create();
        $video = Video::factory()->create();

        $this->actingAs($user)
            ->postJson(route('playlist.store'), ['title' => 'Liste', 'video_id' => ['x']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('video_id');

        $id = $this->actingAs($user)
            ->postJson(route('playlist.store'), ['title' => 'Liste', 'video_id' => $video->id])
            ->assertCreated()
            ->json('id');

        $this->assertDatabaseHas('playlist_items', ['playlist_id' => $id, 'video_id' => $video->id]);
    }

    public function test_playlist_update_ignores_video_id(): void
    {
        $user = User::factory()->create();
        $playlist = $user->playlists()->create(['title' => 'Eski']);

        $this->actingAs($user)
            ->patchJson(route('playlist.update', $playlist), ['title' => 'Yeni', 'video_id' => 'abc'])
            ->assertOk()
            ->assertJsonPath('title', 'Yeni');
    }

    public function test_login_limiter_ignores_email_case(): void
    {
        $user = User::factory()->create(['email' => 'ali@example.com']);

        foreach (['ali@example.com', 'ALI@example.com', 'Ali@Example.com', 'aLi@example.com', 'ali@EXAMPLE.com'] as $email) {
            $this->post(route('login.store'), ['email' => $email, 'password' => 'yanlis']);
        }

        // Altıncı deneme, harfleri farklı yazılsa da sınıra takılır
        $this->post(route('login.store'), ['email' => 'ALI@EXAMPLE.COM', 'password' => 'yanlis'])->assertTooManyRequests();
    }

    public function test_shared_subscriptions_contain_only_sidebar_fields(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->subscriptions()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('home'))->assertInertia(fn ($page) => $page
            ->has('auth.subscriptions', 1)
            ->where('auth.subscriptions.0', [
                'id' => $channel->id,
                'name' => $channel->name,
                'identifier' => $channel->identifier,
                'channel_photo_url' => $channel->channel_photo_url,
            ])
        );
    }

    public function test_video_lists_do_not_expose_storage_details(): void
    {
        $user = User::factory()->create();
        Video::factory()->create([
            'raw_file_path' => 'raw-video-files/a.mp4',
            'processed_file_path' => 'channels/x/videos/y/hls/job/master.m3u8',
            'storage_bytes' => 123,
            'subscribers_notified_at' => now(),
        ]);

        $video = $this->actingAs($user)->getJson(route('home'))->assertOk()->json('data.0');

        $this->assertArrayHasKey('video_url', $video);
        foreach (['raw_file_path', 'processed_file_path', 'storage_bytes', 'subscribers_notified_at'] as $field) {
            $this->assertArrayNotHasKey($field, $video);
        }
    }
}
