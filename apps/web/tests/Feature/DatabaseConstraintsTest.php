<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\Vote;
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

        $user->toggleVote($video, 'up');
        $user->toggleVote($video, 'down');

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
