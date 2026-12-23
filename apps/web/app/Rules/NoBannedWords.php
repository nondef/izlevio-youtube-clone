<?php

namespace App\Rules;

use App\Support\WordFilter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * "Engelle" olarak işaretlenmiş yasaklı kelimelerden birini içeren metni reddeder.
 * Hangi kelimenin yakalandığı söylenmez; filtreyi aşmak için ipucu olmasın.
 */
class NoBannedWords implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && WordFilter::blocks($value)) {
            $fail(__(':attribute uygunsuz ifadeler içeriyor. Lütfen düzenleyip tekrar deneyin.'));
        }
    }
}
