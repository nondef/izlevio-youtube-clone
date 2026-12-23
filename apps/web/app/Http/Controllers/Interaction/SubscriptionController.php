<?php

namespace App\Http\Controllers\Interaction;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Subscription;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function store(Request $request, Channel $channel)
    {
        abort_if($channel->user_id === $request->user()->id, 403, __('Kendi kanalınıza abone olamazsınız.'));

        // createOrFirst: aynı anda gelen iki istekte ikinci kayıt benzersizlik kuralına
        // takılır ve mevcut abonelik döner (firstOrCreate bu durumda hata verirdi)
        $subscription = $channel->subscriptions()->createOrFirst([
            'user_id' => $request->user()->id,
        ]);

        return response()->json($subscription);
    }

    public function destroy(Request $request, Channel $channel, Subscription $subscription)
    {
        abort_unless(
            $subscription->user_id === $request->user()->id && $subscription->channel_id === $channel->id,
            403
        );

        $subscription->delete();

        return response()->noContent();
    }
}
