<?php

namespace App\Http\Requests\Playlist;

use Illuminate\Foundation\Http\FormRequest;

/** Liste oluşturma ve düzenleme */
class PlaylistRequest extends FormRequest
{
    /** Düzenlemede liste başkasınınsa 404: varlığı belli olmasın */
    public function authorize(): bool
    {
        if ($playlist = $this->route('playlist')) {
            abort_unless($this->user()->can('manage', $playlist), 404);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'boolean'],
            // Yalnızca oluştururken: liste yaratılınca video da eklenir (Kaydet penceresi)
            'video_id' => ['nullable', 'string'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('başlık'),
            'description' => __('açıklama'),
        ];
    }
}
