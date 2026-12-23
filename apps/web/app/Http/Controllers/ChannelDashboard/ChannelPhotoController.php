<?php

namespace App\Http\Controllers\ChannelDashboard;

use App\Actions\Channels\RemoveChannelPhoto;
use App\Http\Controllers\Controller;
use App\Models\Channel;

class ChannelPhotoController extends Controller
{
    public function __invoke(Channel $channel, RemoveChannelPhoto $removePhoto)
    {
        $removePhoto($channel);

        return back(303);
    }
}
