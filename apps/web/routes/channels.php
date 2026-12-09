<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id) {
    return (string) $user->id === $id;
});

// Kanal sahibinin Stüdyo'su: video işleme durumu ve yüzdesi (bkz. App\Events\StudioVideoChanged)
Broadcast::channel('studio.{channelId}', function (User $user, string $channelId) {
    return $user->channel?->id === $channelId;
});
