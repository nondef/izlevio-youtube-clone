<?php

namespace App\Support;

use App\Enums\BannedWordAction;
use App\Models\BannedWord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Yasaklı kelime filtresi; liste yönetim panelinden (Moderasyon → Yasaklı kelimeler) düzenlenir.
 *
 * Eşleşme:
 * - Kelimeler bütün olarak eşleşir: "ama" yalnızca "ama"yı yakalar, "tamam"ı ya da "amaç"ı değil.
 * - Sonu "*" olan kelime ekli halleri de yakalar: "aptal*" → "aptalsın", "APTALLAR" (ama "kaptan" değil).
 * - Büyük-küçük harf Türkçe kurallarıyla: I ↔ ı, İ ↔ i ("sik" listedeyken "SIK"/"sık" yakalanmaz);
 *   5 harf ve üstü kelimelerde listedeki "i" büyük "I" ile de eşleşir ("şerefsiz" → "SEREFSIZ"),
 *   ama küçük "ı" ile asla ("sikiş*" listedeyken "sıkışmak" yakalanmaz).
 *
 * Kaçış yazımları da yakalanır:
 * - Harfler arasına işaret: "a.p.t.a.l", "a-p-t-a-l", "a_p_t_a_l"
 * - Harf yerine rakam/simge: "@ptal", "4ptal", "$erefsiz", "s1k"
 * - Uzatma: "aaaptaaal"
 * - Harfleri boşlukla ayırma: "a p t a l" (4 harf ve üstü kelimelerde; kısa kelimelerde masum metni yakalamasın diye)
 * - Türkçe harfsiz yazım: listede "şerefsiz" varken "serefsiz" (tersi değil: "got" listedeyken "göt" yakalanmaz)
 */
final class WordFilter
{
    public const CACHE_KEY = 'banned-words';

    /** Tek düzenli ifadenin en fazla kaynak boyutu (bayt); PCRE sınırının güvenli altında (bkz. compile) */
    private const PATTERN_BUDGET = 20000;

    /** Boşlukla harf ayırmanın (a p t a l) yakalanacağı en kısa kelime */
    private const SPACED_MIN_LENGTH = 4;

    /**
     * Bu uzunluktan itibaren listedeki "i", metindeki büyük "I" ile de eşleşir: Türkçe klavyesi
     * olmayan "ŞEREFSİZ"i "SEREFSIZ" yazar. Tek yönlüdür: listedeki "i" metindeki küçük "ı" ile
     * hiç eşleşmez; ASCII klavyeyle ı yazılamaz, metinde ı varsa başka bir kelimedir
     * ("sikiş*" listedeyken "sıkışmak", "canım sıktı" yakalanmaz). Listedeki "ı" ise metindeki
     * "i"yle her uzunlukta eşleşir (bkz. LOOKALIKES). Kısa kelimelerde "SIK" (sık) korunur.
     */
    private const DOTLESS_I_MIN_LENGTH = 5;

    /** Denetimde aynı karakterin en uzun tekrarı (bkz. collapseRuns) */
    private const MAX_RUN = 5;

    /**
     * "*" ile biten kelimenin ekleri: bitişik harfler ("aptalsın") ya da işaretle tek tek ayrılmış
     * harfler ("a.p.t.a.l.l.a.r"). Ayrılmış ek yalnızca tek harflik parçalardan oluşur; cümle sonu
     * boşluksuz yazıldığında ("aptal.Sonra") sonraki kelime yakalanmaz.
     */
    private const SUFFIX = '[\p{L}\p{N}]*(?:[^\p{L}\p{N}\s][\p{L}\p{N}](?![\p{L}\p{N}]))*';

    /**
     * Harfin metinde yerine geçebilecek yazımları (büyük harfleri ayrıca eklenir).
     * Türkçe harfler ASCII karşılıklarını da kapsar; ASCII harfler Türkçe olanları kapsamaz.
     */
    private const LOOKALIKES = [
        'a' => ['@', '4', 'â', 'á', 'à', 'ä'],
        'b' => ['8'],
        'ç' => ['c'],
        'e' => ['3', '€', 'é', 'è'],
        'g' => ['9'],
        'ğ' => ['g', '9'],
        'i' => ['1', '!', '|', 'í', 'î'],
        'ı' => ['i', '1', '!', '|'],
        'l' => ['1', '|', '!'],
        'o' => ['0', 'ó', 'ô'],
        'ö' => ['o', '0'],
        's' => ['$', '5'],
        'ş' => ['s', '$', '5'],
        't' => ['7', '+'],
        'u' => ['ú', 'û'],
        'ü' => ['u'],
        'z' => ['2'],
    ];

    /** Metinde engellenen bir kelime var mı? (bkz. App\Rules\NoBannedWords) */
    public static function blocks(?string $text): bool
    {
        return self::matches($text, [BannedWordAction::Block]);
    }

    /**
     * Kelimelerden biri metinde geçiyor mu? PCRE geri izleme sınırına takılırsa (preg_match false)
     * eşleşme var sayılır: yoksa uzun bir simge dizisinin arkasına yazılan kelime filtreden geçerdi.
     *
     * @param  list<BannedWordAction>  $actions
     */
    private static function matches(?string $text, array $actions): bool
    {
        if (! $text) {
            return false;
        }

        $subject = self::collapseRuns($text);

        foreach ($actions as $action) {
            foreach (self::patterns()[$action->value] ?? [] as $pattern) {
                $result = preg_match($pattern, $subject);

                if ($result === false) {
                    report(new \RuntimeException('Yasaklı kelime denetimi tamamlanamadı: '.preg_last_error_msg()));
                }

                if ($result !== 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Aynı karakterin uzun tekrarını kısaltır: "$$$$$$$$" → "$$$$$". Kalıplarda harf sınıfları "+",
     * harf arası işaretler "*" olduğu için eşleşen bir şey eşleşmeye devam eder. Ama "$" hem "s" harfi
     * hem ayırıcı sayılabildiğinden uzun dizilerde PCRE'nin geri izleme sınırı aşılırdı.
     */
    private static function collapseRuns(string $text): string
    {
        return preg_replace('/(.)\1{'.self::MAX_RUN.',}/us', str_repeat('$1', self::MAX_RUN), $text) ?? $text;
    }

    /**
     * Yıldızlanacak kelimeleri, karakter sayısınca yıldızla değiştirir: "aptalsın" → "********".
     * $includeBlocked: "Engelle" kelimeleri de yıldızlanır; zaten yayında olan eski içerik
     * reddedilemeyeceği için tarama (moderation:scan) bunu kullanır.
     */
    public static function mask(?string $text, bool $includeBlocked = false): ?string
    {
        if (! $text) {
            return $text;
        }

        $patterns = self::patterns();
        $actions = $includeBlocked ? [BannedWordAction::Mask, BannedWordAction::Block] : [BannedWordAction::Mask];

        $star = fn (array $match) => str_repeat('*', mb_strlen($match[0]));

        foreach ($actions as $action) {
            foreach ($patterns[$action->value] ?? [] as $pattern) {
                $masked = preg_replace_callback($pattern, $star, $text);

                // Geri izleme sınırı (null): uzun tekrarlar kısaltılıp yeniden denenir. Yine olmazsa
                // metin olduğu gibi kalır; null dönülürse içerik (yorum, açıklama) silinmiş olurdu.
                if ($masked === null) {
                    $masked = preg_replace_callback($pattern, $star, self::collapseRuns($text));
                }

                if ($masked === null) {
                    report(new \RuntimeException('Yasaklı kelimeler yıldızlanamadı: '.preg_last_error_msg()));

                    continue;
                }

                $text = $masked;
            }
        }

        return $text;
    }

    /** Metinde herhangi bir yasaklı kelime (iki eylemden biri) var mı? */
    public static function matchesAny(?string $text): bool
    {
        return self::matches($text, [BannedWordAction::Mask, BannedWordAction::Block]);
    }

    /** Türkçe küçük harf ve tek boşluk: "  Aptal   KIZ " → "aptal kız" */
    public static function normalize(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim(str_replace(['I', 'İ'], ['ı', 'i'], $text))));
    }

    /**
     * Listenin parmak izi: liste değişince değişir. Önbellek anahtarı ve eski içerik taramasının
     * "liste değişti mi?" kontrolü bunu kullanır.
     */
    public static function fingerprint(): string
    {
        return md5(self::words()->toJson());
    }

    /** @return Collection<int, object{word: string, action: string}> */
    private static function words(): Collection
    {
        return BannedWord::query()->toBase()->orderBy('word')->get(['word', 'action']);
    }

    /**
     * Eylem başına düzenli ifadeler. Liste ayrı uygulamada (yönetim paneli) değiştiği için
     * önbellek temizlenemez; bunun yerine anahtar listenin içeriğinden üretilir, liste değişince
     * yeni ifadeler derlenir. Liste küçük olduğu için her istekte okunması ucuzdur.
     *
     * @return array<string, list<string>>
     */
    private static function patterns(): array
    {
        $words = self::words();

        if ($words->isEmpty()) {
            return [];
        }

        // v2: değer biçimi tek ifadeden ifade listesine döndü; eski önbellek kayıtları okunmasın
        return Cache::remember(
            self::CACHE_KEY.':v2:'.md5($words->toJson()),
            now()->addDay(),
            fn () => $words
                ->groupBy('action')
                ->map(fn ($rows) => self::compile($rows->pluck('word')->all()))
                ->filter()
                ->all(),
        );
    }

    /**
     * Kelimeleri düzenli ifadelere çevirir. Hepsi tek ifadede birleşirse PCRE'nin boyut sınırı
     * aşılır (yaklaşık 200 kelimede "regular expression is too large"); bu yüzden ifade boyutu
     * PATTERN_BUDGET'ı geçmeyecek şekilde parçalara bölünür. Liste ne kadar büyürse büyüsün çalışır.
     *
     * @param  array<int, string>  $words
     * @return list<string>
     */
    private static function compile(array $words): array
    {
        $alternatives = collect($words)
            ->map(fn (string $word) => self::normalize($word))
            ->filter(fn (string $word) => trim($word, '* ') !== '')
            ->unique()
            // Uzun ifadeler önce denenir ("aptal kız" "aptal"dan önce); parçalar da bu sırayla uygulanır
            ->sortByDesc(fn (string $word) => mb_strlen($word))
            ->map(fn (string $word) => self::compileWord($word));

        $chunks = [];
        $current = [];
        $size = 0;

        foreach ($alternatives as $alternative) {
            if ($current && $size + strlen($alternative) > self::PATTERN_BUDGET) {
                $chunks[] = $current;
                $current = [];
                $size = 0;
            }

            $current[] = $alternative;
            $size += strlen($alternative) + 1;
        }

        if ($current) {
            $chunks[] = $current;
        }

        // Kelime başka bir kelimenin ortasında başlayamaz. /i yok: büyük-küçük harf Türkçe
        // kurallarıyla sınıflara yazılır (PCRE'nin /i'si "I"yı "i" sayar)
        return array_map(fn (array $chunk) => '/(?<![\p{L}\p{N}])(?:'.implode('|', $chunk).')/u', $chunks);
    }

    private static function compileWord(string $word): string
    {
        $withSuffixes = str_ends_with($word, '*');
        $parts = explode(' ', trim($word, '* '));

        // Harfler arasında boşluk dışı işaretler (a.p.t.a.l, a-p-t-a-l) olabilir
        $joined = implode('[\s\p{P}\p{S}]+', array_map(
            fn (string $part) => implode('[^\p{L}\p{N}\s]*', self::letterClasses($part)),
            $parts,
        ));

        // Tek kelimelik uzun ifadelerde harfler boşlukla da ayrılabilir (a p t a l)
        if (count($parts) === 1 && mb_strlen($parts[0]) >= self::SPACED_MIN_LENGTH) {
            $joined = '(?:'.$joined.'|'.implode('[\s\p{P}\p{S}]+', self::letterClasses($parts[0])).')';
        }

        return $joined.($withSuffixes ? self::SUFFIX : '(?![\p{L}\p{N}])');
    }

    /**
     * Her harf için, uzatmaya ("aaa") izin veren karakter sınıfı: "a" → "[aA@4âÂ…]+"
     *
     * @return array<int, string>
     */
    private static function letterClasses(string $part): array
    {
        $looseI = mb_strlen($part) >= self::DOTLESS_I_MIN_LENGTH;

        return array_map(function (string $char) use ($looseI) {
            // Yalnızca büyük "I": küçük "ı" eklenmez (bkz. DOTLESS_I_MIN_LENGTH)
            $extra = $looseI && $char === 'i' ? ['I'] : [];

            $chars = collect([$char, ...(self::LOOKALIKES[$char] ?? []), ...$extra])
                ->flatMap(fn (string $c) => [$c, self::upper($c)])
                ->unique()
                ->map(fn (string $c) => preg_quote($c, '/'))
                ->implode('');

            return '['.$chars.']+';
        }, mb_str_split($part));
    }

    /** Türkçe büyük harf: i → İ, ı → I */
    private static function upper(string $char): string
    {
        return match ($char) {
            'i' => 'İ',
            'ı' => 'I',
            default => mb_strtoupper($char),
        };
    }
}
