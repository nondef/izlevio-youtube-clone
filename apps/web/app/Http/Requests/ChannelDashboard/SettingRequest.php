<?php

namespace App\Http\Requests\ChannelDashboard;

use App\Rules\NoBannedWords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingRequest extends FormRequest
{
    /**
     * Yetki kontrolü rotadaki "can:manage,channel" middleware'inde yapılıyor.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Kullanıcı "@kanal" ya da "kanal" yazabilir; "@" saklanmaz
        if ($this->filled('identifier')) {
            $this->merge(['identifier' => Str::of($this->input('identifier'))->trim()->ltrim('@')->lower()->toString()]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:60',
                new NoBannedWords,
                Rule::unique('channels', 'name')->ignore($this->route('channel')->id, 'id'),
            ],
            'identifier' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'alpha_dash:ascii',
                Rule::unique('channels', 'identifier')->ignore($this->route('channel')->id, 'id'),
            ],
            'description' => ['nullable', 'string', 'max:1000', new NoBannedWords],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => __('kanal adı'),
            'identifier' => __('kullanıcı adı'),
            'description' => __('açıklama'),
            'photo' => __('profil fotoğrafı'),
            'cover_photo' => __('kapak fotoğrafı'),
        ];
    }
}
