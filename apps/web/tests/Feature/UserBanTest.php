<?php

namespace Tests\Feature;

use App\Actions\Videos\DeleteVideo;
use App\Models\Channel;
use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use App\Notifications\LikedNotification;
use App\Notifications\NewCommentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Yasaklama kararı yönetim panelinde (apps/admin) verilir; site girişte ve her istekte uygular.
 */
class UserBanTest extends TestCase
{
    use RefreshDatabase;

    /** Paneldeki gibi bir yasak kaydı açar (bkz. apps/admin Site\User::ban) */
    private function bannedUser(array $attributes = []): User
    {
        return tap(User::factory()->create(['password' => 'gizli-parola-123']), fn (User $user) => $user->bans()->create([
            'reason' => 'Spam yorumlar',
            ...$attributes,
        ]));
    }

    public function test_ban_state_and_message(): void
    {
        $this->assertFalse(User::factory()->create()->isBanned());

        $permanent = $this->bannedUser();
        $this->assertTrue($permanent->isBanned());
        $this->assertSame('Hesabınız askıya alındı. Yasak süresiz. Neden: Spam yorumlar', $permanent->banMessage());

        $this->travelTo(now()->setDate(2026, 10, 12)->setTime(9, 0));
        $temporary = $this->bannedUser(['expires_at' => now()->addDays(7)]);
        $this->assertTrue($temporary->isBanned());
        // UTC 09:00 → Türkiye 12:00
        $this->assertStringContainsString('Yasak 19 Ekim 2026 12:00 tarihinde kalkacak.', $temporary->banMessage());

        // Süresi dolan yasak kendiliğinden kalkar
        $this->travel(8)->days();
        $this->assertFalse($temporary->fresh()->isBanned());
    }

    public function test_banned_user_cannot_log_in_and_sees_why(): void
    {
        $user = $this->bannedUser();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'gizli-parola-123'])
            ->assertSessionHasErrors(['email' => 'Hesabınız askıya alındı. Yasak süresiz. Neden: Spam yorumlar']);
        $this->assertGuest();
    }

    public function test_wrong_password_does_not_reveal_the_ban(): void
    {
        $user = $this->bannedUser();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'yanlis'])->assertSessionHasErrors('email');

        $this->assertStringNotContainsString('askıya', session('errors')->first('email'));
    }

    public function test_user_can_log_in_after_ban_expires(): void
    {
        $user = $this->bannedUser(['expires_at' => now()->subMinute()]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'gizli-parola-123']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_logged_in_user_is_logged_out_on_next_request_after_ban(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('home'))->assertOk();

        $user->bans()->create(['reason' => 'Taciz']);

        $this->get(route('feed.you.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'Neden: Taciz'));
        $this->assertGuest();
    }

    public function test_hidden_comments_disappear_everywhere_but_are_cleaned_up_with_their_video(): void
    {
        $owner = User::factory()->create();
        Channel::factory()->for($owner)->create();
        $video = Video::factory()->for($owner->channel)->create();
        $author = User::factory()->create();
        Channel::factory()->for($author)->create();

        $visible = Comment::factory()->for($video)->for($owner)->create(['content' => 'Görünür']);
        $hidden = Comment::factory()->for($video)->for($author)->create(['content' => 'Gizli yorum']);
        $hiddenReply = Comment::factory()->for($video)->for($author)->create(['comment_id' => $visible->id, 'content' => 'Gizli yanıt']);
        Comment::query()->whereKey([$hidden->id, $hiddenReply->id])->update(['hidden_at' => now()]);

        // Yorum akışı, sayılar, yanıtlar
        $this->getJson(route('comments.index', $video))
            ->assertOk()
            ->assertJsonMissing(['content' => 'Gizli yorum'])
            ->assertJsonPath('data.0.replies_count', 0);
        $this->assertSame(1, $video->fresh()->loadCount('comments')->comments_count);
        $this->getJson(route('replies.show', $visible))->assertOk()->assertJsonMissing(['content' => 'Gizli yanıt']);

        // Sahibi stüdyoda da görmez; gizli yoruma oy verilemez
        $this->actingAs($owner)
            ->get(route('channel-dashboard.comments.index', $owner->channel))
            ->assertOk()
            ->assertDontSee('Gizli yorum');
        $this->actingAs($owner)->postJson(route('votes.store', [$hidden->id, 'up']))->assertNotFound();

        // Video silinince gizli yorumlar da gider
        app(DeleteVideo::class)($video);
        $this->assertSame(0, Comment::withHidden()->count());
    }

    public function test_notifications_previewing_hidden_comments_are_not_shown_until_restored(): void
    {
        $owner = User::factory()->create();
        Channel::factory()->for($owner)->create();
        $video = Video::factory()->for($owner->channel)->create();
        $author = User::factory()->create();
        Channel::factory()->for($author)->create();
        $comment = Comment::factory()->for($video)->for($author)->create(['content' => 'Gizlenecek yorum']);

        $owner->notify(new NewCommentNotification($comment));
        $owner->notify(new LikedNotification($comment, $author));
        // Yorumla ilgisi olmayan bildirim (video beğenisi) etkilenmez
        $owner->notify(new LikedNotification($video, $author));

        $this->actingAs($owner)->getJson(route('notifications.index'))
            ->assertJsonCount(3, 'notifications.data')
            ->assertJsonPath('unread', 3);

        $comment->forceFill(['hidden_at' => now()])->saveQuietly();

        $this->actingAs($owner)->getJson(route('notifications.index'))
            ->assertJsonCount(1, 'notifications.data')
            ->assertJsonPath('notifications.data.0.data.subject', 'video')
            ->assertJsonPath('unread', 1)
            ->assertDontSee('Gizlenecek yorum');
        // Üst bardaki zil rozeti de
        $this->actingAs($owner)->get(route('home'))
            ->assertInertia(fn ($page) => $page->where('auth.unreadNotifications', 1));

        // Yorum geri getirilince bildirimleri de geri gelir
        Comment::withHidden()->whereKey($comment->id)->update(['hidden_at' => null]);

        $this->actingAs($owner)->getJson(route('notifications.index'))
            ->assertJsonCount(3, 'notifications.data')
            ->assertJsonPath('unread', 3);
    }

    public function test_deleting_an_account_removes_its_hidden_comments(): void
    {
        $author = User::factory()->create(['password' => 'gizli-parola-123']);
        $video = Video::factory()->for(Channel::factory()->for(User::factory()))->create();
        Comment::factory()->for($video)->for($author)->create(['hidden_at' => now()]);

        $this->actingAs($author)
            ->delete(route('settings.account.destroy'), ['password' => 'gizli-parola-123'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertModelMissing($author);
        $this->assertSame(0, Comment::withHidden()->count());
    }

    public function test_banned_user_gets_403_on_axios_requests(): void
    {
        $owner = User::factory()->create();
        $video = Video::factory()->for(Channel::factory()->for($owner))->create();
        $user = $this->bannedUser();

        $this->actingAs($user)
            ->postJson(route('comments.store', $video), ['text' => 'Merhaba'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Hesabınız askıya alındı. Yasak süresiz. Neden: Spam yorumlar');

        $this->assertGuest();
        $this->assertSame(0, $video->comments()->count());
    }
}
