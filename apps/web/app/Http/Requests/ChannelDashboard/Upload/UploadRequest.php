<?php

namespace App\Http\Requests\ChannelDashboard\Upload;

use App\Support\UploadSizes;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Parça parça yüklemenin başlangıcı: dosyanın kendisi değil adı ve boyutu doğrulanır.
 * İçeriğin gerçekten MP4 olup olmadığı son parça geldiğinde kontrol edilir.
 */
class UploadRequest extends FormRequest
{
    /**
     * Yetki kontrolü rotadaki "can:manage,channel" middleware'inde yapılıyor.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file_name' => ['required', 'string', 'max:255', 'regex:/\.mp4$/i'],
            'size' => ['required', 'integer', 'min:1', 'max:'.(UploadSizes::maxSizeMb() * 1024 * 1024)],
            'videoTitle' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'file_name.required' => __('Lütfen bir video dosyası seçin.'),
            'file_name.regex' => __('Yalnızca .mp4 uzantılı dosyalar yüklenebilir.'),
            'size.max' => 'Video en fazla '.UploadSizes::maxSizeMb().' MB olabilir.',
        ];
    }
}
