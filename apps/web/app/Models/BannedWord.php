<?php

namespace App\Models;

use App\Enums\BannedWordAction;
use App\Support\WordFilter;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Yasaklı kelime; liste yönetim panelinden düzenlenir, site yalnızca okur (bkz. WordFilter).
 */
class BannedWord extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'action' => BannedWordAction::class,
        ];
    }

    protected static function booted(): void
    {
        // "Aptal*" ve "aptal*" aynı kayıt sayılır
        static::saving(fn (BannedWord $word) => $word->word = WordFilter::normalize($word->word));
    }
}
