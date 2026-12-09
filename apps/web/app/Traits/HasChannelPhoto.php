<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Http\UploadedFile;
use App\Support\Disks;
use Illuminate\Support\Str;

trait HasChannelPhoto
{
    use HasColors;

    /**
     * Kanal sahibi kendi fotoğrafını yüklediyse true; otomatik avatar ise false.
     */
    public function hasCustomPhoto(): Attribute
    {
        return Attribute::get(fn () => $this->photo && ! self::isRemote($this->photo));
    }

    public function deleteChannelPhoto(): void
    {
        if (! $this->has_custom_photo) {
            return;
        }

        Disks::deleteQuietly(Disks::media(), $this->photo);

        $this->forceFill(['photo' => $this->avatar($this->name)])->save();
    }

    /**
     * Otomatik avatarın rengini değiştirir; yüklenmiş bir fotoğrafın üzerine yazmaz.
     */
    public function avatarChangeColor(): void
    {
        if ($this->has_custom_photo) {
            return;
        }

        $this->update(['photo' => $this->avatar($this->name)]);
    }

    public function channelPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => self::publicUrl($this->photo));
    }

    public function channelCoverPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => self::publicUrl($this->cover_photo));
    }

    public function updateChannelPhoto(UploadedFile $uploadedFile): void
    {
        $this->replaceStoredImage('photo', $uploadedFile);
    }

    public function updateChannelCoverPhoto(UploadedFile $uploadedFile): void
    {
        $this->replaceStoredImage('cover_photo', $uploadedFile);
    }

    private function replaceStoredImage(string $column, UploadedFile $uploadedFile): void
    {
        $previous = $this->{$column};

        $this->forceFill([
            $column => Disks::media()->putFile("channels/channel-{$this->id}", $uploadedFile),
        ])->save();

        if ($previous && ! self::isRemote($previous)) {
            Disks::deleteQuietly(Disks::media(), $previous);
        }
    }

    private static function isRemote(?string $path): bool
    {
        return Str::startsWith((string) $path, ['http://', 'https://']);
    }

    private static function publicUrl(?string $path): ?string
    {
        if (! $path || self::isRemote($path)) {
            return $path;
        }

        return Disks::media()->url($path);
    }
}
