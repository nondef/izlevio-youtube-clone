<?php

namespace App\Actions;

use App\Models\Channel;
use App\Models\User;
use App\Traits\HasColors;
use Illuminate\Support\Str;

/**
 * Yeni kullanıcının kanalı (kayıt sırasında, bkz. CreateNewUser). Ad ve kullanıcı adı
 * ayarlardaki sınırlara uyar (bkz. SettingRequest): ad en fazla 60, kullanıcı adı en fazla 30 karakter.
 */
class CreateChannelForUser
{
    use HasColors;

    private const DEFAULT_COVER = 'https://images.unsplash.com/photo-1550293038-06c7e135fcc8?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1171&q=80';

    public function __invoke(User $user): Channel
    {
        return $user->channel()->create([
            'identifier' => $this->identifier($user->name),
            // Kanal adları benzersiz olduğu için sona rastgele ek gelir
            'name' => Str::upper(Str::limit($user->name, 54, '').Str::random(5)),
            'cover_photo' => self::DEFAULT_COVER,
            'photo' => $this->avatar($user->name),
        ]);
    }

    /** "ayse-yilmaz-k3m9x" biçiminde, benzersiz; Latin olmayan adlarda (slug boş kalır) "kanal-k3m9x" */
    private function identifier(string $name): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 24, ''), '-') ?: 'kanal';

        do {
            $identifier = $base.'-'.Str::lower(Str::random(5));
        } while (Channel::where('identifier', $identifier)->exists());

        return $identifier;
    }
}
