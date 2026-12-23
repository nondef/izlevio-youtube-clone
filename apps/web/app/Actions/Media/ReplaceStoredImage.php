<?php

namespace App\Actions\Media;

use App\Support\Disks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Bir modelin görsel sütununu (kanal fotoğrafı, kapak, video küçük resmi) yeni yüklenen
 * dosyayla değiştirir; önceki dosya medya diskindeyse silinir. Uzak adresler (ör. otomatik
 * avatar) diskte olmadığı için dokunulmaz.
 */
class ReplaceStoredImage
{
    public function __invoke(Model $model, string $column, UploadedFile $file, string $directory): void
    {
        $previous = $model->{$column};

        $model->forceFill([$column => Disks::media()->putFile($directory, $file)])->save();

        if ($previous && ! self::isRemote($previous)) {
            Disks::deleteQuietly(Disks::media(), $previous);
        }
    }

    public static function isRemote(?string $path): bool
    {
        return Str::startsWith((string) $path, ['http://', 'https://']);
    }
}
