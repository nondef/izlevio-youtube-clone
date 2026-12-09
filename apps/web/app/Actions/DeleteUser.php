<?php

namespace App\Actions;

use App\Models\Comment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Models\Vote;
use App\Models\WatchHistory;
use App\Models\WatchLater;
use App\Support\Disks;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/**
 * Hesabı ve kullanıcıya ait her şeyi kalıcı olarak siler.
 *
 * Veritabanında yabancı anahtar olmadığı için bağlı kayıtlar tek tek temizlenir.
 * Videolar model üzerinden silinir ki yorumları, oyları ve dosyaları da gitsin
 * (bkz. Video::booted).
 */
class DeleteUser
{
    public function __invoke(User $user): void
    {
        $channel = $user->channel;

        DB::transaction(function () use ($user, $channel) {
            if ($channel) {
                // Kanal silinince kayıtları cascade ile gider; yarım parçalar ise ancak buradan temizlenir
                $channel->uploads()->each(fn (VideoUpload $upload) => $upload->discard());
                $channel->videos()->each(fn (Video $video) => $video->delete());

                Subscription::where('channel_id', $channel->id)->delete();
                $channel->delete();
            }

            // Başka videolara yazdığı yorumlar, onlara gelen yanıtlar ve oylar (gizlenenler dahil)
            $commentIds = Comment::withHidden()->where('user_id', $user->id)->pluck('id');
            $commentIds = $commentIds->merge(Comment::withHidden()->whereIn('comment_id', $commentIds)->pluck('id'));

            Vote::where('voteable_type', Comment::class)->whereIn('voteable_id', $commentIds)->delete();
            Comment::withHidden()->whereIn('id', $commentIds)->delete();

            Vote::where('user_id', $user->id)->delete();
            WatchHistory::where('user_id', $user->id)->delete();
            Subscription::where('user_id', $user->id)->delete();
            WatchLater::where('user_id', $user->id)->delete();
            $user->playlists()->each(fn ($playlist) => $playlist->delete());

            // Kendi bildirimleri ve başkalarının zilinde adıyla görünen bildirimler
            $user->notifications()->delete();
            DatabaseNotification::where('data->actor->id', $user->id)->delete();

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            // personal_access_tokens.tokenable_id sayı tipinde; ULID kullanıcıların tokenı olamaz

            $user->delete();
        });

        // Kanal fotoğrafları ve kalan medya klasörü (videoların klasörleri yukarıda silindi)
        if ($channel) {
            Disks::deleteDirectoryQuietly(Disks::media(), "channels/channel-{$channel->id}");
            Disks::deleteDirectoryQuietly(Disks::videos(), "channels/channel-{$channel->id}");
        }
    }
}
