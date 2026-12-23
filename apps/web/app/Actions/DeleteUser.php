<?php

namespace App\Actions;

use App\Actions\Uploads\CancelUpload;
use App\Actions\Videos\DeleteVideo;
use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Models\Vote;
use App\Support\Disks;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/**
 * Hesabı ve kullanıcıya ait her şeyi kalıcı olarak siler.
 *
 * Kullanıcıya ve kanala yabancı anahtarla bağlı kayıtlar (abonelikler, oylar, izleme geçmişi,
 * daha sonra izle, listeler, yorumlar ve yanıtları) cascade ile silinir. Elle temizlenenler
 * yalnızca yabancı anahtarı olmayanlar: polimorfik oylar, bildirimler, oturumlar.
 * Videolar DeleteVideo ile silinir ki dosyaları ve serviste süren işleri de temizlensin.
 */
class DeleteUser
{
    public function __invoke(User $user): void
    {
        $channel = $user->channel;

        DB::transaction(function () use ($user, $channel) {
            if ($channel) {
                // Kanal silinince kayıtları cascade ile gider; yarım parçalar ise ancak buradan temizlenir
                $channel->uploads()->each(fn (VideoUpload $upload) => app(CancelUpload::class)($upload));
                $channel->videos()->each(fn (Video $video) => app(DeleteVideo::class)($video));

                $channel->delete();
            }

            // Başka videolara yazdığı yorumlar ve onlara gelen yanıtlar (gizlenenler dahil) cascade ile
            // gider; bu yorumlara verilen oylar polimorfik olduğu için sahipsiz kalmasın diye burada silinir
            $commentIds = Comment::withHidden()->where('user_id', $user->id)->pluck('id');
            $commentIds = $commentIds->merge(Comment::withHidden()->whereIn('comment_id', $commentIds)->pluck('id'));

            Vote::where('voteable_type', Comment::class)->whereIn('voteable_id', $commentIds)->delete();

            // Kendi bildirimleri ve başkalarının zilinde adıyla görünen bildirimler
            $user->notifications()->delete();
            DatabaseNotification::where('actor_id', $user->id)->delete();

            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            // Token'lar polimorfik (yabancı anahtar yok)
            $user->tokens()->delete();

            $user->delete();
        });

        // Kanal fotoğrafları ve kalan medya klasörü (videoların klasörleri yukarıda silindi)
        if ($channel) {
            Disks::deleteDirectoryQuietly(Disks::media(), "channels/channel-{$channel->id}");
            Disks::deleteDirectoryQuietly(Disks::videos(), "channels/channel-{$channel->id}");
        }
    }
}
