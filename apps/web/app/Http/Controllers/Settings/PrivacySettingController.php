<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class PrivacySettingController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'watch_history_paused' => ['required', 'boolean'],
        ]);

        $request->user()->forceFill($data)->save();

        return back();
    }
}
