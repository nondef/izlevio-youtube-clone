<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoInteractionsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithChannel(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    private function commentBy(User $user, Video $video): Comment
    {
        return $user->comments()->create(['content' => 'Merhaba', 'video_id' => $video->id]);
    }

    public function test_video_page_renders_with_vote_and_subscription_summary(): void
    {
        $video = Video::factory()->create();

        $this->get(route('view', ['v' => $video->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Video/Index')
                ->where('video.up_votes_count', 0)
                ->where('video.channel.subscriptions_count', 0)
                ->where('watched', false)
                ->missing('video.watch_history'));
    }

    public function test_comment_requires_text(): void
    {
        $video = Video::factory()->create();

        $this->actingAs($this->userWithChannel())
            ->postJson(route('comments.store', $video), ['text' => ''])
            ->assertUnprocessable();
    }

    public function test_replies_go_only_to_visible_top_level_comments(): void
    {
        $video = Video::factory()->create();
        $author = $this->userWithChannel();
        $replier = $this->userWithChannel();
        $parent = $this->commentBy($author, $video);
        $reply = $author->comments()->create(['content' => 'Yanıt', 'video_id' => $video->id, 'comment_id' => $parent->id]);
        $hidden = $this->commentBy($author, $video);
        Comment::whereKey($hidden->id)->update(['hidden_at' => now()]);

        // Gizli yoruma yanıt 500 veriyordu (kayıt oluşup ana yorum bulunamıyordu); yanıta yanıt görünmez kalıyordu
        foreach ([$hidden->id, $reply->id] as $target) {
            $this->actingAs($replier)
                ->postJson(route('comments.store', $video), ['text' => 'Katılıyorum', 'comment_id' => $target])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('comment_id');
        }
        $this->assertSame(0, Comment::withHidden()->where('user_id', $replier->id)->count());

        $this->actingAs($replier)
            ->postJson(route('comments.store', $video), ['text' => 'Katılıyorum', 'comment_id' => $parent->id])
            ->assertCreated();
    }

    public function test_user_cannot_edit_or_delete_someone_elses_comment(): void
    {
        $video = Video::factory()->create();
        $comment = $this->commentBy($this->userWithChannel(), $video);
        $stranger = $this->userWithChannel();

        $this->actingAs($stranger)
            ->patchJson(route('comments.update', $comment), ['content' => 'Hacklendi'])
            ->assertForbidden();

        $this->actingAs($stranger)
            ->deleteJson(route('comments.destroy', $comment))
            ->assertForbidden();

        $this->assertSame('Merhaba', $comment->fresh()->content);
    }

    public function test_author_can_edit_and_video_owner_can_delete_comment(): void
    {
        $video = Video::factory()->create();
        $author = $this->userWithChannel();
        $comment = $this->commentBy($author, $video);

        $this->actingAs($author)
            ->patchJson(route('comments.update', $comment), ['content' => 'Düzenlendi'])
            ->assertOk()
            ->assertJsonPath('content', 'Düzenlendi');

        $this->actingAs($video->channel->user)
            ->deleteJson(route('comments.destroy', $comment))
            ->assertNoContent();

        $this->assertModelMissing($comment);
    }

    public function test_deleting_a_comment_removes_votes_and_like_notifications_of_it_and_its_replies(): void
    {
        $video = Video::factory()->create();
        $author = $this->userWithChannel();
        $voter = $this->userWithChannel();
        $comment = $this->commentBy($author, $video);
        $reply = $author->comments()->create(['video_id' => $video->id, 'comment_id' => $comment->id, 'content' => 'Yanıt']);

        $this->actingAs($voter);
        foreach ([$comment, $reply, $video] as $entity) {
            $this->postJson(route('votes.store', ['entityId' => $entity->id, 'type' => 'up']))->assertOk();
        }
        $this->assertSame(2, $author->notifications()->where('type', 'like')->count());

        $this->actingAs($author)->deleteJson(route('comments.destroy', $comment))->assertNoContent();

        $this->assertDatabaseMissing('votes', ['voteable_id' => $comment->id]);
        $this->assertDatabaseMissing('votes', ['voteable_id' => $reply->id]);
        // Videonun oyu ve bildirimi kalır
        $this->assertDatabaseHas('votes', ['voteable_id' => $video->id]);
        $this->assertSame(0, $author->notifications()->where('type', 'like')->count());
        $this->assertSame(1, $video->channel->user->notifications()->where('type', 'like')->count());
    }

    public function test_voting_twice_with_same_type_removes_the_vote(): void
    {
        $video = Video::factory()->create();
        $this->actingAs($this->userWithChannel());

        $this->postJson(route('votes.store', ['entityId' => $video->id, 'type' => 'up']))
            ->assertJson(['up_votes_count' => 1, 'down_votes_count' => 0, 'user_vote' => ['type' => 'up']]);

        $this->postJson(route('votes.store', ['entityId' => $video->id, 'type' => 'down']))
            ->assertJson(['up_votes_count' => 0, 'down_votes_count' => 1]);

        $this->postJson(route('votes.store', ['entityId' => $video->id, 'type' => 'down']))
            ->assertJson(['up_votes_count' => 0, 'down_votes_count' => 0, 'user_vote' => null]);
    }

    public function test_invalid_vote_type_is_rejected(): void
    {
        $video = Video::factory()->create();

        $this->actingAs($this->userWithChannel())
            ->postJson("/votes/{$video->id}/hack")
            ->assertNotFound();
    }

    public function test_cannot_subscribe_to_own_channel_or_twice(): void
    {
        $owner = $this->userWithChannel();
        $viewer = $this->userWithChannel();

        $this->actingAs($owner)
            ->postJson(route('subscription.store', $owner->channel))
            ->assertForbidden();

        $this->actingAs($viewer)->postJson(route('subscription.store', $owner->channel))->assertOk();
        $this->actingAs($viewer)->postJson(route('subscription.store', $owner->channel))->assertOk();

        $this->assertSame(1, $owner->channel->subscriptions()->count());
    }

    public function test_cannot_delete_someone_elses_subscription(): void
    {
        $owner = $this->userWithChannel();
        $subscriber = $this->userWithChannel();
        $subscription = $owner->channel->subscriptions()->create(['user_id' => $subscriber->id]);

        $this->actingAs($this->userWithChannel())
            ->deleteJson(route('subscription.destroy', [$owner->channel, $subscription]))
            ->assertForbidden();

        $this->assertModelExists($subscription);
    }

    public function test_view_is_counted_once_per_channel_and_ignores_request_channel_id(): void
    {
        $video = Video::factory()->create(['view_count' => 0]);
        $this->actingAs($this->userWithChannel());

        $this->putJson(route('watch.history.update', $video), ['channelId' => 'sahte'])->assertNoContent();
        $this->putJson(route('watch.history.update', $video), ['channelId' => 'baska-sahte'])->assertNoContent();

        $this->assertSame(1, $video->fresh()->view_count);
    }
}
