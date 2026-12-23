<?php

namespace Tests\Feature;

use App\Enums\BannedWordAction;
use App\Jobs\SubmitVideoForTranscoding;
use App\Models\BannedWord;
use App\Models\Channel;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\UploadsVideosInChunks;
use Tests\TestCase;

/**
 * direct yolu: tarayıcı parçaları imzalı adreslerle doğrudan nesne depolamaya gönderir,
 * Laravel yalnızca yüklemeyi açar, adres imzalar ve sonunda birleştirir.
 */
class DirectUploadTest extends TestCase
{
    use RefreshDatabase, UploadsVideosInChunks;

    private const MB = 1024 * 1024;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Bus::fake();
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        Channel::factory()->for($user)->create();

        return $user;
    }

    public function test_title_from_file_name_masks_banned_words_of_both_actions(): void
    {
        BannedWord::create(['word' => 'yasak', 'action' => BannedWordAction::Block]);
        BannedWord::create(['word' => 'aptal*', 'action' => BannedWordAction::Mask]);
        $owner = $this->owner();

        // Dosya adı yüzünden yükleme reddedilmez; yasaklı kelimeler başlıkta yıldızlanır
        $this->uploadVideo($owner, 'YASAK aptallar videosu.mp4')
            ->assertCreated()
            ->assertJsonPath('video.title', '***** ******** videosu');

        $this->assertSame('***** ******** videosu', Video::sole()->title);
    }

    public function test_a_long_file_name_is_cut_to_the_title_limit(): void
    {
        $this->uploadVideo($this->owner(), str_repeat('ğ', 150).'.mp4')->assertCreated();

        // videos.title en fazla 100 karakter (VideoUpdateRequest ile aynı)
        $this->assertSame(str_repeat('ğ', 100), Video::sole()->title);
    }

    public function test_upload_goes_straight_to_storage_and_resumes_from_the_parts_it_has(): void
    {
        $owner = $this->owner();
        // 8 MB'lık parçalarla iki parça
        $content = $this->mp4Bytes(8 * self::MB + 1000);

        $start = $this->startUpload($owner, 'tatil.mp4', strlen($content))
            ->assertCreated()
            ->assertJson(['mode' => 'direct', 'part_size' => 8 * self::MB, 'parts_total' => 2]);
        $id = $start->json('id');

        $this->sendPart($owner, $id, 1, substr($content, 0, 8 * self::MB))
            ->assertOk()
            ->assertJsonStructure(['url', 'expires_at']);

        // Sayfa yenilendi: tarayıcı depolamada hangi parçaların olduğunu sorar
        $this->actingAs($owner)
            ->getJson(route('channel-dashboard.video.upload.session', $id))
            ->assertOk()
            ->assertJson(['mode' => 'direct', 'uploaded_parts' => [1 => 8 * self::MB]]);

        // Eksik parça varken birleştirilmez; hangi parçaların geldiği döner
        $this->completeUpload($owner, $id)->assertConflict()->assertJsonPath('uploaded_parts.1', 8 * self::MB);

        $this->sendPart($owner, $id, 2, substr($content, 8 * self::MB))->assertOk();
        $this->completeUpload($owner, $id)->assertCreated()->assertJsonPath('video.title', 'tatil');

        $video = Video::firstWhere('title', 'tatil');
        $this->assertSame($content, Storage::disk('uploads')->get($video->raw_file_path));
        $this->assertSame(0, VideoUpload::count());
        // Dosya sunucunun diskine hiç yazılmadı
        $this->assertSame([], Storage::disk('local')->allFiles());
        Bus::assertDispatched(SubmitVideoForTranscoding::class, 1);
    }

    public function test_part_numbers_must_be_within_the_upload(): void
    {
        $owner = $this->owner();
        $id = $this->startUpload($owner, 'tatil.mp4', 3000)->json('id');

        $this->sendPart($owner, $id, 0, 'x')->assertUnprocessable();
        $this->sendPart($owner, $id, 2, 'x')->assertUnprocessable();
    }

    public function test_a_part_larger_than_the_part_size_is_rejected_and_the_upload_aborted(): void
    {
        $owner = $this->owner();
        $content = $this->mp4Bytes(8 * self::MB + 1000);
        $id = $this->startUpload($owner, 'tatil.mp4', strlen($content))->json('id');
        $uploadId = VideoUpload::find($id)->storage_upload_id;

        // Toplam boyut ve parça sayısı tutuyor, ama ilk parça imzalı adrese fazladan bayt gönderilerek şişirildi
        $this->sendPart($owner, $id, 1, substr($content, 0, 8 * self::MB + 999))->assertOk();
        $this->sendPart($owner, $id, 2, substr($content, 8 * self::MB + 999))->assertOk();

        $this->completeUpload($owner, $id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, Video::count());
        $this->assertSame(0, VideoUpload::count());
        $this->assertSame([$uploadId], $this->multipart->aborted);
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        Bus::assertNothingDispatched();
    }

    public function test_a_merged_file_whose_size_differs_from_the_upload_is_rejected_and_removed(): void
    {
        $owner = $this->owner();
        $id = $this->mergedUploadWithoutVideo($owner, $this->mp4Bytes(1000));
        $key = VideoUpload::find($id)->storage_key;

        // Parça, boyut denetiminden sonra ama birleştirmeden önce değiştirilmiş gibi
        Storage::disk('uploads')->put($key, $this->mp4Bytes(5000));

        $this->completeUpload($owner, $id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertSame(0, Video::count());
        $this->assertSame(0, VideoUpload::count());
        Storage::disk('uploads')->assertMissing($key);
    }

    public function test_content_that_is_not_mp4_is_rejected_and_removed_from_storage(): void
    {
        $owner = $this->owner();

        $this->uploadVideo($owner, 'sahte.mp4', 'MZ'.str_repeat('x', 1500))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Yalnızca MP4 videolar yüklenebilir.');

        $this->assertSame(0, Video::count());
        $this->assertSame(0, VideoUpload::count());
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        Bus::assertNothingDispatched();
    }

    public function test_only_the_uploader_can_get_part_urls_or_complete(): void
    {
        $owner = $this->owner();
        $stranger = $this->owner();
        $id = $this->startUpload($owner, 'tatil.mp4', 3000)->json('id');

        $this->sendPart($stranger, $id, 1, 'x')->assertForbidden();
        $this->completeUpload($stranger, $id)->assertForbidden();
        $this->actingAs($stranger)->getJson(route('channel-dashboard.video.upload.session', $id))->assertForbidden();
    }

    public function test_unreachable_storage_is_reported_when_starting(): void
    {
        $this->multipart->unavailable = true;

        $this->startUpload($this->owner(), 'tatil.mp4', 3000)
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Depolama servisine ulaşılamadı. Biraz sonra tekrar deneyin.');

        $this->assertSame(0, VideoUpload::count());
    }

    public function test_cancel_and_prune_abort_the_upload_in_storage(): void
    {
        $owner = $this->owner();

        $canceled = VideoUpload::find($this->startUpload($owner, 'iptal.mp4', 3000)->json('id'));
        $this->actingAs($owner)->deleteJson(route('channel-dashboard.video.upload.cancel', $canceled->id))->assertNoContent();

        $stale = VideoUpload::find($this->startUpload($owner, 'eski.mp4', 3000)->json('id'));
        $stale->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();
        Artisan::call('model:prune', ['--model' => [VideoUpload::class]]);

        $this->assertSame([$canceled->storage_upload_id, $stale->storage_upload_id], $this->multipart->aborted);
        $this->assertSame(0, VideoUpload::count());
    }

    /** Video kaydı yalnızca ilk denemede hata verir (ör. kısa bir veritabanı kesintisi) */
    private function failSavingTheVideoOnce(): void
    {
        $fail = true;

        Video::creating(function () use (&$fail) {
            if ($fail) {
                $fail = false;

                throw new RuntimeException('veritabanı kapalı');
            }
        });
    }

    /** Parçaları birleştirilmiş ama videosu oluşturulamamış yükleme */
    private function mergedUploadWithoutVideo(User $owner, string $content): string
    {
        $id = $this->startUpload($owner, 'tatil.mp4', strlen($content))->assertCreated()->json('id');
        $this->sendPart($owner, $id, 1, $content)->assertOk();

        $this->failSavingTheVideoOnce();
        $this->completeUpload($owner, $id)->assertStatus(500);

        $this->assertSame(0, Video::count());
        $this->assertSame(1, VideoUpload::count());
        Storage::disk('uploads')->assertExists(VideoUpload::find($id)->storage_key);

        return $id;
    }

    public function test_upload_can_be_resumed_after_saving_the_video_failed(): void
    {
        $owner = $this->owner();
        $content = $this->mp4Bytes(1000);
        $id = $this->mergedUploadWithoutVideo($owner, $content);

        // "Devam et": tarayıcı önce durumu sorar; parçalar zaten birleştirildiği için hepsi ulaşmış görünür
        $this->actingAs($owner)
            ->getJson(route('channel-dashboard.video.upload.session', $id))
            ->assertOk()
            ->assertJsonPath('uploaded_parts.1', strlen($content));

        // Eksik parça olmadığı için tarayıcı doğrudan bitirir: birleştirme atlanır, video oluşur
        $this->completeUpload($owner, $id)->assertCreated();

        $this->assertSame(1, Video::count());
        $this->assertSame(0, VideoUpload::count());
    }

    public function test_pruning_removes_a_merged_file_that_never_became_a_video(): void
    {
        $owner = $this->owner();
        $id = $this->mergedUploadWithoutVideo($owner, $this->mp4Bytes(1000));
        $key = VideoUpload::find($id)->storage_key;

        // Kullanıcı hiç dönmedi
        VideoUpload::whereKey($id)->toBase()->update(['updated_at' => now()->subDays(2)]);
        Artisan::call('model:prune', ['--model' => [VideoUpload::class]]);

        Storage::disk('uploads')->assertMissing($key);
        $this->assertSame(0, VideoUpload::count());
    }

    public function test_pruning_keeps_the_raw_file_of_a_video(): void
    {
        $owner = $this->owner();
        $id = $this->mergedUploadWithoutVideo($owner, $this->mp4Bytes(1000));
        $key = VideoUpload::find($id)->storage_key;

        // Video aynı ham dosyayla oluşmuş ama yükleme kaydı bir sebeple kalmış
        Video::factory()->for($owner->channel)->create(['raw_file_path' => $key]);
        VideoUpload::whereKey($id)->toBase()->update(['updated_at' => now()->subDays(2)]);
        Artisan::call('model:prune', ['--model' => [VideoUpload::class]]);

        Storage::disk('uploads')->assertExists($key);
    }
}
