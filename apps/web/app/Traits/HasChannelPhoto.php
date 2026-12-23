<?php

namespace App\Traits;

use App\Actions\Media\ReplaceStoredImage;
use App\Support\Disks;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Kanal fotoğrafı ve kapağının adresleri. Dosya işlemleri action'larda:
 * Media/ReplaceStoredImage (yükleme), Channels/RemoveChannelPhoto (silme).
 */
trait HasChannelPhoto
{
    use HasColors;

    /**
     * Kanal sahibi kendi fotoğrafını yüklediyse true; otomatik avatar ise false.
     */
    public function hasCustomPhoto(): Attribute
    {
        return Attribute::get(fn () => $this->photo && ! ReplaceStoredImage::isRemote($this->photo));
    }

    /** Kanal adından rastgele renkli otomatik avatar adresi */
    public function generatedAvatar(): string
    {
        return $this->avatar($this->name);
    }

    /** Kanal fotoğraflarının medya diskindeki klasörü */
    public function photoDirectory(): string
    {
        return "channels/channel-{$this->id}";
    }

    /**
     * Otomatik avatarın rengini değiştirir; yüklenmiş bir fotoğrafın üzerine yazmaz.
     */
    public function avatarChangeColor(): void
    {
        if ($this->has_custom_photo) {
            return;
        }

        $this->update(['photo' => $this->generatedAvatar()]);
    }

    public function channelPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => self::publicUrl($this->photo));
    }

    public function channelCoverPhotoUrl(): Attribute
    {
        return Attribute::get(fn () => self::publicUrl($this->cover_photo));
    }

    private static function publicUrl(?string $path): ?string
    {
        if (! $path || ReplaceStoredImage::isRemote($path)) {
            return $path;
        }

        return Disks::media()->url($path);
    }
}
