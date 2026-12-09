<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Http\Controllers\Controller;
use App\Models\Channel;

class SubscriptionController extends Controller
{
    /**
     * Kanala abone olan kullanıcılar (en yeni önce).
     */
    public function index(Channel $channel)
    {
        $subscribers = $channel->subscriptions()
            ->with('user.channel', fn ($query) => $query->withCount('subscriptions'))
            ->latest()
            ->paginate(24)
            ->through(fn ($subscription) => [
                'id' => $subscription->id,
                'subscribed_at' => $subscription->created_at,
                'subscribed_at_human' => $subscription->created_at->diffForHumans(),
                'channel' => $subscription->user?->channel?->only('id', 'name', 'identifier', 'channel_photo_url', 'subscriptions_count'),
            ]);

        return inertia('ChannelDashboard/Subscriptions', [
            'channel' => $channel->only('id', 'name'),
            'subscribers' => $subscribers,
            'total' => $subscribers->total(),
        ]);
    }
}
