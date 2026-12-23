<?php

namespace Tests\Feature;

use App\Actions\Votes\CastVote;
use App\Models\Channel;
use App\Models\Comment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\Vote;
use App\Models\WatchLater;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tekrar etmemesi gereken kayıtlar uygulama kodundan bağımsız olarak veritabanında da
 * engellenir; aynı anda gelen iki istek bile ikinci kaydı oluşturamaz.
 */
class DatabaseConstraintsTest extends TestCase
{
    use RefreshDatabase;

    /** DeleteUser yalnızca polimorfik kayıtları elle siler; gerisini yabancı anahtarlar (cascade) temizler */
    public function test_deleting_an_account_removes_related_rows_through_cascades(): void
    {
        $user = User::factory()->create(['password' => 'gizli-parola-123']);
        $channel = Channel::factory()->for($user)->create();
        $ownVideo = Video::factory()->for($channel)->create();
        $otherVideo = Video::factory()->create();

        $channel->subscriptions()->create(['user_id' => User::factory()->create()->id]);
        Subscription::create(['user_id' => $user->id, 'channel_id' => $otherVideo->channel_id]);
        $otherVideo->votes()->create(['user_id' => $user->id, 'type' => 'up']);
        $otherVideo->watchHistory()->create(['user_id' => $user->id]);
        WatchLater::create(['user_id' => $user->id, 'video_id' => $otherVideo->id]);
        $user->playlists()->create(['title' => 'Liste'])->items()->create(['video_id' => $otherVideo->id]);

        $comment = Comment::factory()->for($otherVideo)->for($user)->create();
        $reply = Comment::factory()->for($otherVideo)->create(['comment_id' => $comment->id]);
        $reply->votes()->create(['user_id' => User::factory()->create()->id, 'type' => 'up']);

        $this->actingAs($user)
            ->delete(route('settings.account.destroy'), ['password' => 'gizli-parola-123'])
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($user);
        $this->assertModelMissing($ownVideo);
        $this->assertModelExists($otherVideo);
        $this->assertSame(0, Subscription::count());
        $this->assertSame(0, Vote::count());
        $this->assertDatabaseCount('watch_histories', 0);
        $this->assertDatabaseCount('watch_later', 0);
        $this->assertDatabaseCount('playlists', 0);
        $this->assertDatabaseCount('playlist_items', 0);
        $this->assertSame(0, Comment::withHidden()->count());
    }

    public function test_a_user_subscribes_to_a_channel_only_once(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        Subscription::create(['user_id' => $user->id, 'channel_id' => $channel->id]);

        $this->expectException(UniqueConstraintViolationException::class);
        Subscription::create(['user_id' => $user->id, 'channel_id' => $channel->id]);
    }

    public function test_a_user_votes_on_an_item_only_once(): void
    {
        $user = User::factory()->create();
        $video = Video::factory()->create();
        $video->votes()->create(['user_id' => $user->id, 'type' => 'up']);

        $this->expectException(UniqueConstraintViolationException::class);
        $video->votes()->create(['user_id' => $user->id, 'type' => 'down']);
    }

    public function test_vote_toggle_uses_the_existing_row_instead_of_failing(): void
    {
        $user = User::factory()->create();
        $video = Video::factory()->create();

        app(CastVote::class)->toggle($user, $video, 'up');
        app(CastVote::class)->toggle($user, $video, 'down');

        $this->assertSame(1, Vote::count());
        $this->assertSame('down', Vote::first()->type);
    }

    public function test_channel_identifier_and_owner_are_unique(): void
    {
        $channel = Channel::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);
        Channel::factory()->create(['identifier' => $channel->identifier]);
    }
}
