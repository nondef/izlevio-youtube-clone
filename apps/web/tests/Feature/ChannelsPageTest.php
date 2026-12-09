<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_channels_with_counts_and_recent_videos_only(): void
    {
        $channel = Channel::factory()->create();
        Video::factory(4)->for($channel)->create();
        Video::factory()->for($channel)->unpublished()->create();
        $channel->subscriptions()->create(['user_id' => User::factory()->create()->id]);

        $this->get(route('channels'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Channels')
                ->has('channels.data', 1)
                ->where('channels.data.0.subscriptions_count', 1)
                ->where('channels.data.0.videos_count', 4)
                ->has('channels.data.0.recent_videos', 3)
                ->missing('channels.data.0.subscriptions')
                ->missing('channels.data.0.user'));
    }

    public function test_excludes_own_channel_for_logged_in_user(): void
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();
        Channel::factory()->create();

        $this->actingAs($user)
            ->get(route('channels'))
            ->assertInertia(fn ($page) => $page->has('channels.data', 1));
    }

    public function test_search_and_sort(): void
    {
        $small = Channel::factory()->create(['name' => 'Mutfak Sırları', 'identifier' => 'mutfak']);
        $big = Channel::factory()->create(['name' => 'Oyun Dünyası', 'identifier' => 'oyun']);
        User::factory(3)->create()->each(fn ($user) => $big->subscriptions()->create(['user_id' => $user->id]));

        $this->get(route('channels', ['q' => 'mutfak']))
            ->assertInertia(fn ($page) => $page
                ->has('channels.data', 1)
                ->where('channels.data.0.id', $small->id)
                ->where('filters.q', 'mutfak'));

        $this->get(route('channels'))
            ->assertInertia(fn ($page) => $page->where('channels.data.0.id', $big->id));

        $this->get(route('channels', ['sort' => 'name']))
            ->assertInertia(fn ($page) => $page->where('channels.data.0.id', $small->id));

        $this->get(route('channels', ['sort' => 'hack']))->assertSessionHasErrors('sort');
    }
}
