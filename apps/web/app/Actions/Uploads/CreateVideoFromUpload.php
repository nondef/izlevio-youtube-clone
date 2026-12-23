<?php

namespace App\Actions\Uploads;

use App\Jobs\SubmitVideoForTranscoding;
use App\Models\Video;
use App\Models\VideoUpload;
use App\Support\WordFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Tamamlanan yüklemeden videoyu oluşturur ve dönüştürmeye gönderir */
class CreateVideoFromUpload
{
    public function __invoke(VideoUpload $upload, string $rawPath): Video
    {
        // Video, ilk dönüştürme denemesi ve yüklemenin silinmesi birlikte olur: arada hata çıkarsa
        // ne yarım video ne de videosu oluşmuş bir yükleme kalır
        $video = DB::transaction(function () use ($upload, $rawPath) {
            $video = $upload->channel->videos()->create([
                // Başlık dosya adından üretilir; kullanıcı yazmadığı için "Engelle" kelimeleri reddedilmez,
                // yıldızlanır (yoksa başlık düzenlenmeden yayınlanınca sitede görünürdü)
                'title' => WordFilter::mask(Str::limit(pathinfo($upload->file_name, PATHINFO_FILENAME), 100, ''), includeBlocked: true),
                'is_published' => false,
                'raw_file_path' => $rawPath,
            ]);

            $video->transcodes()->create();

            $upload->delete();

            return $video;
        });

        // Laravel'in kuyruğu üzerinden servise iletilir; bundan sonrası tarayıcıdan bağımsızdır
        SubmitVideoForTranscoding::dispatch($video->channel_id);

        return $video;
    }
}
