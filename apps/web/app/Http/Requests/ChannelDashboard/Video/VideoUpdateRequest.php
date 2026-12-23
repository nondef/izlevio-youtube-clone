<?php

namespace App\Http\Requests\ChannelDashboard\Video;

use App\Enums\VideoCategory;
use App\Models\Video;
use App\Rules\NoBannedWords;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VideoUpdateRequest extends FormRequest
{
    /**
     * Yetki kontrolü rotadaki "can:manage,video" middleware'inde yapılıyor.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:100', new NoBannedWords],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000', new NoBannedWords],
            'is_published' => ['sometimes', 'boolean', function (string $attribute, mixed $value, Closure $fail) {
                // Yönetimce kaldırılan video yeniden yayınlanamaz (bkz. VideoPublishedController).
                // Yalnızca gizliden yayına geçiş reddedilir: form mevcut değeri de gönderdiği için
                // yayındayken kaldırılan videonun başlığı vb. yine düzenlenebilmeli.
                $video = $this->route('video');
                if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && $video?->blocked_at && ! $video->is_published) {
                    $fail(__('Bu video topluluk kuralları nedeniyle kaldırıldı; yayınlanamaz.'));
                }
            }],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'category' => ['sometimes', 'nullable', Rule::enum(VideoCategory::class)],
            // FormData boş dizi gönderemez; tüm etiketler silinince alan boş gelir (null)
            'tags' => ['sometimes', 'nullable', 'array', 'max:'.Video::MAX_TAGS],
            'tags.*' => ['string', 'max:30'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('başlık'),
            'description' => __('açıklama'),
            'thumbnail' => __('küçük resim'),
            'category' => 'kategori',
            'tags' => 'etiketler',
            'tags.*' => 'etiket',
        ];
    }
}
