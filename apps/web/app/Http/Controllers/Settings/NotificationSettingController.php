<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class NotificationSettingController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(
            collect(User::NOTIFICATION_TYPES)->mapWithKeys(fn ($type) => [$type => ['required', 'boolean']])->all()
        );

        $request->user()->forceFill(['notification_preferences' => array_map('boolval', $data)])->save();

        return back();
    }
}
