<?php

namespace Tests;

use App\Contracts\MultipartUploads;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakeMultipartUploads;

abstract class TestCase extends BaseTestCase
{
    protected FakeMultipartUploads $multipart;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Symfony test istekleri "Accept-Language: en-us" gönderir; testler Türkçe arayüzü bekler
        // (dil seçimi: SetLocale, tests/Feature/LocaleTest)
        $this->withHeader('Accept-Language', 'tr');

        // Testler gerçek depolama servisine (SeaweedFS) bağlanmaz
        Storage::fake('media');
        Storage::fake('uploads');
        // HLS videoların diski (MEDIA_DISK=public ile çalışan bir .env'de videos-local olur)
        Storage::fake(config('filesystems.videos_disk'));

        $this->multipart = new FakeMultipartUploads(Storage::disk('uploads'));
        $this->app->instance(MultipartUploads::class, $this->multipart);
    }
}
