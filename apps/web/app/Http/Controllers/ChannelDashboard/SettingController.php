<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChannelDashboard\SettingRequest;
use App\Models\Channel;

class SettingController extends Controller
{
    public function index(Channel $channel)
    {
        return inertia('ChannelDashboard/Settings', [
            'channel' => $channel->withoutRelations()->append('has_custom_photo'),
        ]);
    }

    public function update(SettingRequest $request, Channel $channel)
    {
        if ($request->hasFile('photo')) {
            $channel->updateChannelPhoto($request->file('photo'));
        }

        if ($request->hasFile('cover_photo')) {
            $channel->updateChannelCoverPhoto($request->file('cover_photo'));
        }

        $channel->update($request->safe()->only('name', 'identifier', 'description'));

        return back(303);
    }
}
