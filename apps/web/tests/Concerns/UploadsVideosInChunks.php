<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\VideoUpload;
use Illuminate\Testing\TestResponse;

/**
 * Tarayıcının yaptığı gibi bir videoyu parça parça yükler: varsayılan olarak doğrudan
 * depolamaya (direct), RAW_VIDEO_DISK=local iken Laravel üzerinden (proxy).
 */
trait UploadsVideosInChunks
{
    /** finfo'nun video/mp4 olarak tanıdığı içerik */
    protected function mp4Bytes(int $size = 3000): string
    {
        $header = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

        return $header.str_repeat("\0", max(0, $size - strlen($header)));
    }

    protected function startUpload(User $user, string $fileName, int $size): TestResponse
    {
        return $this->actingAs($user)->postJson(
            route('channel-dashboard.video.upload.store', $user->channel),
            ['file_name' => $fileName, 'size' => $size],
        );
    }

    /** direct: imzalı adresi alır ve parçayı "depolamaya" gönderir */
    protected function sendPart(User $user, string $uploadId, int $partNumber, string $body): TestResponse
    {
        $response = $this->actingAs($user)->postJson(
            route('channel-dashboard.video.upload.part', $uploadId),
            ['part_number' => $partNumber],
        );

        if ($response->isOk()) {
            $this->multipart->put(VideoUpload::find($uploadId)->storage_upload_id, $partNumber, $body);
        }

        return $response;
    }

    protected function completeUpload(User $user, string $uploadId): TestResponse
    {
        return $this->actingAs($user)->postJson(route('channel-dashboard.video.upload.complete', $uploadId));
    }

    /** proxy: parçayı Laravel'e gönderir */
    protected function sendChunk(User $user, string $uploadId, int $offset, string $body): TestResponse
    {
        return $this->actingAs($user)->call('PATCH', route('channel-dashboard.video.upload.chunk', $uploadId), [], [], [], [
            'CONTENT_TYPE' => 'application/octet-stream',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_UPLOAD_OFFSET' => (string) $offset,
            'HTTP_ACCEPT_LANGUAGE' => 'tr',
        ], $body);
    }

    /** Bütün yüklemeyi yapar ve son isteğin yanıtını döner */
    protected function uploadVideo(User $user, string $fileName, ?string $content = null, int $chunkSize = 1000): TestResponse
    {
        $content ??= $this->mp4Bytes();
        $start = $this->startUpload($user, $fileName, strlen($content))->assertCreated();
        $uploadId = $start->json('id');

        if ($start->json('mode') === 'proxy') {
            foreach (str_split($content, $chunkSize) as $index => $chunk) {
                $response = $this->sendChunk($user, $uploadId, $index * $chunkSize, $chunk);
            }

            return $response;
        }

        foreach (str_split($content, $start->json('part_size')) as $index => $part) {
            $this->sendPart($user, $uploadId, $index + 1, $part)->assertOk();
        }

        return $this->completeUpload($user, $uploadId);
    }
}
