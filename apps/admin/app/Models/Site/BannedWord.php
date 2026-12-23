<?php

namespace App\Models\Site;

use App\Enums\AuditAction;
use App\Enums\BannedWordAction;
use App\Support\Audit;

/**
 * Yasaklı kelime. Site listeyi her istekte okur ve içerik değişince filtreyi yeniden derler;
 * buradan yapılan değişiklik sitede hemen geçerli olur (bkz. sitede App\Support\WordFilter).
 */
class BannedWord extends SiteModel
{
    protected $table = 'banned_words';

    protected function casts(): array
    {
        return [
            'action' => BannedWordAction::class,
        ];
    }

    protected static function booted(): void
    {
        // Sitedeki WordFilter::normalize ile aynı: "Aptal*" ve "aptal*" aynı kayıt
        static::saving(fn (BannedWord $word) => $word->word = static::normalize($word->word));

        // İşlem geçmişi: panelden ekleme, düzenleme, silme (toplu silme de tek tek düşer)
        static::created(fn (BannedWord $word) => Audit::log(AuditAction::BannedWordCreated, $word, ['action' => Audit::inSourceLanguage(fn () => $word->action?->getLabel())]));
        static::deleted(fn (BannedWord $word) => Audit::log(AuditAction::BannedWordDeleted, $word, ['action' => Audit::inSourceLanguage(fn () => $word->action?->getLabel())]));
        static::updated(function (BannedWord $word) {
            $labels = ['word' => 'Kelime', 'action' => 'Eylem'];
            $display = fn ($value) => $value instanceof BannedWordAction ? $value->getLabel() : (BannedWordAction::tryFrom((string) $value)?->getLabel() ?? $value);

            $changes = Audit::inSourceLanguage(fn () => collect($word->getChanges())
                ->only(array_keys($labels))
                ->mapWithKeys(fn ($new, string $field) => [$labels[$field] => ['old' => $display($word->getOriginal($field)), 'new' => $display($new)]])
                ->all());

            if ($changes) {
                Audit::log(AuditAction::BannedWordUpdated, $word, ['changes' => $changes]);
            }
        });
    }

    /** Türkçe küçük harf ve tek boşluk: "  Aptal   KIZ " → "aptal kız" */
    public static function normalize(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim(str_replace(['I', 'İ'], ['ı', 'i'], $text))));
    }
}
