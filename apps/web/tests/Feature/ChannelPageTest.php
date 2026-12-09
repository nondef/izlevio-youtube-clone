<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelPageTest extends TestCase
{
    use RefreshDatabase;

    private function channel(): Channel
    {
        return Channel::factory()->for(User::factory()->create(['email' => 'gizli@example.com']))->create();
    }

    public function test_every_tab_renders_without_leaking_private_data(): void
    {
        $channel = $this->channel();
        $channel->subscriptions()->create(['user_id' => User::factory()->create()->id]);

        foreach (['channel.home', 'channel.videos', 'channel.about'] as $route) {
            $response = $this->get(route($route, ['identifier' => $channel->identifier]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('channel.subscriptions_count', 1)
                    ->missing('channel.user')
                    ->missing('channel.subscriptions'));

            $this->assertStringNotContainsString('gizli@example.com', $response->getContent());
        }
    }

    public function test_only_published_and_processed_videos_are_listed(): void
    {
        $channel = $this->channel();
        $public = Video::factory()->for($channel)->create();
        Video::factory()->for($channel)->unpublished()->create();
        Video::factory()->for($channel)->processing()->create();

        $this->get(route('channel.videos', ['identifier' => $channel->identifier]))
            ->assertInertia(fn ($page) => $page
                ->has('videos.data', 1)
                ->where('videos.data.0.id', $public->id)
                ->where('channel.videos_count', 1));

        $this->get(route('channel.home', ['identifier' => $channel->identifier]))
            ->assertInertia(fn ($page) => $page
                ->where('featured.id', $public->id)
                ->has('latest', 0)
                ->has('popular', 0));
    }

    public function test_videos_can_be_sorted_by_popularity(): void
    {
        $channel = $this->channel();
        Video::factory()->for($channel)->create(['view_count' => 10]);
        $top = Video::factory()->for($channel)->create(['view_count' => 500]);

        $this->get(route('channel.videos', ['identifier' => $channel->identifier, 'sort' => 'popular']))
            ->assertInertia(fn ($page) => $page->where('sort', 'popular')->where('videos.data.0.id', $top->id));

        $this->get(route('channel.videos', ['identifier' => $channel->identifier, 'sort' => 'hack']))
            ->assertSessionHasErrors('sort');
    }

    public function test_viewer_subscription_is_included(): void
    {
        $channel = $this->channel();
        $viewer = User::factory()->create();
        $subscription = $channel->subscriptions()->create(['user_id' => $viewer->id]);

        $this->actingAs($viewer)
            ->get(route('channel.home', ['identifier' => $channel->identifier]))
            ->assertInertia(fn ($page) => $page->where('channel.user_subscription.id', $subscription->id));
    }
}
