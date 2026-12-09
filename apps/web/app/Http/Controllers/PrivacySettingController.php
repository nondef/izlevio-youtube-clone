<?php

namespace App\Http\Controllers;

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
