<?php

namespace Tests\Feature;

use App\Actions\Videos\DeleteVideo;
use App\Enums\TranscodeStatus;
use App\Models\Channel;
use App\Models\Comment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Notifications\LikedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithChannel(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    private function ownerOf(Video $video): User
    {
        return $video->channel->user;
    }

    public function test_comment_notifies_video_owner_but_not_the_author_themselves(): void
    {
        $video = Video::factory()->create();
        $owner = $this->ownerOf($video);

        $this->actingAs($this->userWithChannel())
            ->postJson(route('comments.store', $video), ['text' => 'Harika video'])
            ->assertCreated();

        $notification = $owner->notifications()->sole();
        $this->assertSame('comment', $notification->type);
        $this->assertSame($video->id, $notification->data['video']['id']);
        $this->assertSame('Harika video', $notification->data['comment']['excerpt']);

        // Kendi videosuna yorum
        $this->actingAs($owner)->postJson(route('comments.store', $video), ['text' => 'Teşekkürler']);

        $this->assertSame(1, $owner->notifications()->count());
    }

    public function test_reply_notifies_parent_comment_author(): void
    {
        $video = Video::factory()->create();
        $author = $this->userWithChannel();
        $comment = Comment::factory()->for($video)->for($author)->create();

        $this->actingAs($this->userWithChannel())
            ->postJson(route('comments.store', $video), ['text' => 'Katılıyorum', 'comment_id' => $comment->id])
            ->assertCreated();

        $this->assertSame('reply', $author->notifications()->sole()->type);
        // Yanıt video sahibine ayrıca yorum bildirimi olarak gitmez
        $this->assertSame(0, $this->ownerOf($video)->notifications()->count());
    }

    public function test_disabled_notification_type_is_not_sent(): void
    {
        $video = Video::factory()->create();
        $owner = $this->ownerOf($video);
        $owner->forceFill(['notification_preferences' => ['comments' => false]])->save();

        $this->actingAs($this->userWithChannel())
            ->postJson(route('comments.store', $video), ['text' => 'Merhaba']);

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_like_notifies_owner_once_even_if_toggled(): void
    {
        $video = Video::factory()->create();
        $owner = $this->ownerOf($video);
        $liker = $this->userWithChannel();

        $this->actingAs($liker);
        $this->postJson(route('votes.store', [$video->id, 'up']))->assertOk();
        $this->postJson(route('votes.store', [$video->id, 'up']))->assertOk(); // geri aldı
        $this->postJson(route('votes.store', [$video->id, 'up']))->assertOk(); // yeniden beğendi

        $notification = $owner->notifications()->sole();
        $this->assertSame('like', $notification->type);
        $this->assertSame('video', $notification->data['subject']);
    }

    public function test_dislike_and_own_like_do_not_notify(): void
    {
        Notification::fake();

        $video = Video::factory()->create();
        $owner = $this->ownerOf($video);

        $this->actingAs($this->userWithChannel())->postJson(route('votes.store', [$video->id, 'down']));
        $this->actingAs($owner)->postJson(route('votes.store', [$video->id, 'up']));

        Notification::assertNothingSent();
    }

    public function test_comment_like_notifies_comment_author(): void
    {
        $author = $this->userWithChannel();
        $comment = Comment::factory()->for($author)->create();

        $this->actingAs($this->userWithChannel())
            ->postJson(route('votes.store', [$comment->id, 'up']))
            ->assertOk();

        $notification = $author->notifications()->sole();
        $this->assertSame('comment', $notification->data['subject']);
        $this->assertSame($comment->id, $notification->data['comment']['id']);
    }

    public function test_subscribers_are_notified_once_when_video_goes_public(): void
    {
        $video = Video::factory()->unpublished()->create();
        $subscriber = $this->userWithChannel();
        Subscription::factory()->create(['user_id' => $subscriber->id, 'channel_id' => $video->channel_id]);

        $video->update(['is_published' => true]);

        $notification = $subscriber->notifications()->sole();
        $this->assertSame('new_video', $notification->type);
        $this->assertSame($video->channel->name, $notification->data['actor']['name']);

        // Gizlenip yeniden yayınlanınca tekrar bildirilmez
        $video->update(['is_published' => false]);
        $video->update(['is_published' => true]);

        $this->assertSame(1, $subscriber->notifications()->count());
    }

    public function test_video_still_processing_does_not_notify_subscribers(): void
    {
        $video = Video::factory()->unpublished()->processing()->create();
        $subscriber = $this->userWithChannel();
        Subscription::factory()->create(['user_id' => $subscriber->id, 'channel_id' => $video->channel_id]);

        $video->update(['is_published' => true]);
        $this->assertSame(0, $subscriber->notifications()->count());

        // İlk kalite hazır: video izlenebilir, diğer kaliteler işlenirken abonelere bildirilir
        $video->latestTranscode->update(['progress' => 60]);
        $video->update(['playable_at' => now()]);
        $this->assertSame(1, $subscriber->notifications()->count());

        // İşleme bitince ikinci kez bildirilmez
        $video->latestTranscode->update(['status' => TranscodeStatus::Ready, 'progress' => 100]);
        $this->assertSame(1, $subscriber->notifications()->count());
    }

    public function test_user_can_list_read_and_delete_own_notifications(): void
    {
        $user = $this->userWithChannel();
        $liker = $this->userWithChannel();
        $videos = Video::factory()->count(2)->create();
        $videos->each(fn (Video $video) => $user->notify(new LikedNotification($video, $liker)));

        $this->actingAs($user)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread', 2)
            ->assertJsonCount(2, 'notifications.data')
            ->assertJsonPath('notifications.data.0.type', 'like');

        $first = $user->notifications()->first();

        $this->postJson(route('notifications.read', $first->id))->assertNoContent();
        $this->assertSame(1, $user->unreadNotifications()->count());

        $this->postJson(route('notifications.read-all'))->assertNoContent();
        $this->assertSame(0, $user->unreadNotifications()->count());

        $this->deleteJson(route('notifications.destroy', $first->id))->assertNoContent();
        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_notifications_are_listed_newest_first_regardless_of_random_uuid(): void
    {
        $user = $this->userWithChannel();

        // Kimlikler UUIDv4 (rastgele): en yeni bildirim en "küçük" kimliği alır ki kimliğe göre
        // sıralama yanlış sonuç versin. Sıra created_at'ten gelmeli (notifications() ilişkisi latest()).
        foreach (range(0, 19) as $i) {
            $user->notifications()->create([
                'id' => sprintf('%08x-0000-4000-8000-000000000000', 0xFFFFFFFF - (19 - $i)),
                'type' => 'like',
                'data' => ['n' => $i],
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $first = $this->actingAs($user)->getJson(route('notifications.index'))->assertOk();
        $this->assertSame(range(0, 14), array_column(array_column($first->json('notifications.data'), 'data'), 'n'));

        $second = $this->getJson(route('notifications.index', ['cursor' => $first->json('notifications.next_cursor')]))->assertOk();
        $this->assertSame(range(15, 19), array_column(array_column($second->json('notifications.data'), 'data'), 'n'));
    }

    public function test_user_cannot_touch_someone_elses_notification(): void
    {
        $owner = $this->userWithChannel();
        $owner->notify(new LikedNotification(Video::factory()->create(), $this->userWithChannel()));
        $notification = $owner->notifications()->sole();

        $this->actingAs($this->userWithChannel());
        $this->postJson(route('notifications.read', $notification->id))->assertNotFound();
        $this->deleteJson(route('notifications.destroy', $notification->id))->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_notification_preferences_can_be_updated(): void
    {
        $user = $this->userWithChannel();

        $this->actingAs($user)
            ->put(route('settings.notifications.update'), [
                'comments' => true,
                'replies' => false,
                'likes' => false,
                'new_videos' => true,
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertTrue($user->wantsNotification('comments'));
        $this->assertFalse($user->wantsNotification('replies'));
        $this->assertFalse($user->wantsNotification('likes'));

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertInertia(fn ($page) => $page->where('notificationPreferences.likes', false));
    }

    public function test_deleting_video_removes_its_notifications(): void
    {
        $video = Video::factory()->create();
        $owner = $this->ownerOf($video);
        $owner->notify(new LikedNotification($video, $this->userWithChannel()));

        app(DeleteVideo::class)($video);

        $this->assertSame(0, $owner->notifications()->count());
    }
}
