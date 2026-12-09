<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kişisel verilerin sızmaması ve izleyicilere kapalı videoların (gizli, işlenmemiş,
 * yönetimce kaldırılmış) başkalarına hiç yokmuş gibi davranması.
 */
class PrivacyAndVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET_EMAIL = 'gizli-adres@example.com';

    private function userWithChannel(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Channel::factory()->for($user)->create();

        return $user;
    }

    // ---- Yorumlar yazarın e-postasını göstermez ----

    /** Yorum yazan (e-postası gizli kalmalı) ve yorumunun olduğu herkese açık video */
    private function commentedVideo(): array
    {
        $owner = $this->userWithChannel();
        $video = Video::factory()->for($owner->channel)->create();
        $author = $this->userWithChannel(['email' => self::SECRET_EMAIL]);

        $comment = Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'content' => 'ana yorum']);
        Comment::create(['user_id' => $author->id, 'video_id' => $video->id, 'content' => 'yanıt', 'comment_id' => $comment->id]);

        return [$owner, $video, $author, $comment];
    }

    public function test_comment_feed_and_replies_do_not_expose_author_email(): void
    {
        [, $video, $author, $comment] = $this->commentedVideo();

        foreach ([
            route('comments.index', $video),
            route('replies.show', $comment),
            route('view', ['v' => $video->id]),
        ] as $url) {
            $this->get($url)->assertOk()->assertDontSee(self::SECRET_EMAIL, false);
        }

        // Arayüzün kullandığı alanlar duruyor
        $this->getJson(route('comments.index', $video))
            ->assertJsonPath('data.0.user_id', $author->id)
            ->assertJsonPath('data.0.user.channel.name', $author->channel->name);
    }

    public function test_posted_comment_and_reply_do_not_expose_emails(): void
    {
        [, $video, , $comment] = $this->commentedVideo();
        $writer = $this->userWithChannel(['email' => 'yazan@example.com']);

        // Yeni ana yorum: yazanın kendi e-postası da dönmez (yanıt başkalarına da yayınlanabilir)
        $this->actingAs($writer)
            ->postJson(route('comments.store', $video), ['text' => 'merhaba'])
            ->assertCreated()
            ->assertDontSee('yazan@example.com', false)
            ->assertJsonPath('user.channel.name', $writer->channel->name);

        // Yanıt: bildirim için yüklenen ana yorumun yazarı yanıtta görünmez
        $this->actingAs($writer)
            ->postJson(route('comments.store', $video), ['text' => 'yanıtım', 'comment_id' => $comment->id])
            ->assertCreated()
            ->assertDontSee(self::SECRET_EMAIL, false)
            ->assertDontSee('yazan@example.com', false);
    }

    public function test_studio_pages_do_not_expose_commenter_email(): void
    {
        [$owner] = $this->commentedVideo();

        $this->actingAs($owner)->get(route('channel-dashboard.comments.index', $owner->channel))
            ->assertOk()->assertDontSee(self::SECRET_EMAIL, false);

        $this->actingAs($owner)->get(route('channel-dashboard.index', $owner->channel))
            ->assertOk()->assertDontSee(self::SECRET_EMAIL, false);
    }

    public function test_email_is_hidden_when_a_user_model_is_serialized(): void
    {
        $user = User::factory()->create(['email' => self::SECRET_EMAIL]);

        $this->assertArrayNotHasKey('email', $user->toArray());
        // Oturumdaki kullanıcıya kendi e-postası gösterilir (HandleInertiaRequests: only())
        $this->assertSame(self::SECRET_EMAIL, $user->only('email')['email']);
    }

    // ---- Arama önerileri yalnızca izleyicilere açık videoları gösterir ----

    public function test_search_suggestions_only_list_public_videos(): void
    {
        $channel = $this->userWithChannel()->channel;

        Video::factory()->for($channel)->create(['title' => 'Kelebek görünür']);
        Video::factory()->for($channel)->unpublished()->create(['title' => 'Kelebek taslak']);
        Video::factory()->for($channel)->create(['title' => 'Kelebek işleniyor', 'playable_at' => null]);
        Video::factory()->for($channel)->create(['title' => 'Kelebek kaldırıldı', 'blocked_at' => now()]);

        $titles = collect($this->getJson(route('search', ['q' => 'Kelebek']))->assertOk()->json('videos'))->pluck('title');

        $this->assertSame(['Kelebek görünür'], $titles->all());
    }

    // ---- İzleyicilere kapalı videoyla etkileşim ----

    /** Sahibinin gizli videosu ve üzerindeki bir yorum */
    private function hiddenVideo(): array
    {
        $owner = $this->userWithChannel();
        $video = Video::factory()->for($owner->channel)->unpublished()->create();
        $comment = Comment::create(['user_id' => $owner->id, 'video_id' => $video->id, 'content' => 'sahibin notu']);

        return [$owner, $video, $comment];
    }

    public function test_others_cannot_interact_with_a_hidden_video(): void
    {
        [, $video, $comment] = $this->hiddenVideo();
        $stranger = $this->userWithChannel();
        $views = $video->view_count;

        $this->actingAs($stranger)->postJson(route('comments.store', $video), ['text' => 'merhaba'])->assertNotFound();
        $this->actingAs($stranger)->postJson(route('votes.store', ['entityId' => $video->id, 'type' => 'up']))->assertNotFound();
        $this->actingAs($stranger)->postJson(route('votes.store', ['entityId' => $comment->id, 'type' => 'up']))->assertNotFound();
        $this->actingAs($stranger)->putJson(route('watch.history.update', $video))->assertNotFound();
        $this->actingAs($stranger)->getJson(route('replies.show', $comment))->assertNotFound();

        $this->assertSame(1, Comment::count());
        $this->assertSame(0, $video->votes()->count() + $comment->votes()->count());
        $this->assertSame($views, $video->fresh()->view_count);
        $this->assertSame(0, $video->watchHistory()->count());
    }

    public function test_guest_cannot_read_replies_of_a_hidden_video(): void
    {
        [, , $comment] = $this->hiddenVideo();

        $this->getJson(route('replies.show', $comment))->assertNotFound();
    }

    public function test_owner_can_still_use_their_own_hidden_video(): void
    {
        [$owner, $video, $comment] = $this->hiddenVideo();

        $this->actingAs($owner)->postJson(route('comments.store', $video), ['text' => 'not'])->assertCreated();
        $this->actingAs($owner)->postJson(route('votes.store', ['entityId' => $comment->id, 'type' => 'up']))->assertOk();
        $this->actingAs($owner)->putJson(route('watch.history.update', $video))->assertNoContent();
        $this->actingAs($owner)->getJson(route('replies.show', $comment))->assertOk();
        $this->actingAs($owner)->getJson(route('comments.index', $video))->assertOk();
        $this->actingAs($owner)->get(route('view', ['v' => $video->id]))->assertOk();
    }

    public function test_public_video_is_unaffected(): void
    {
        $video = Video::factory()->for($this->userWithChannel()->channel)->create();
        $viewer = $this->userWithChannel();

        $this->actingAs($viewer)->postJson(route('comments.store', $video), ['text' => 'güzel'])->assertCreated();
        $this->actingAs($viewer)->postJson(route('votes.store', ['entityId' => $video->id, 'type' => 'up']))->assertOk();
        $this->actingAs($viewer)->putJson(route('watch.history.update', $video))->assertNoContent();
        $this->get(route('view', ['v' => $video->id]))->assertOk();
    }
}
