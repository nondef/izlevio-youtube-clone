<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Actions\Media\ReplaceStoredImage;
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

    public function update(SettingRequest $request, Channel $channel, ReplaceStoredImage $replaceImage)
    {
        foreach (['photo', 'cover_photo'] as $column) {
            if ($request->hasFile($column)) {
                $replaceImage($channel, $column, $request->file($column), $channel->photoDirectory());
            }
        }

        $channel->update($request->safe()->only('name', 'identifier', 'description'));

        return back(303);
    }
}
