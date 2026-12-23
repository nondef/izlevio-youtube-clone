<?php

namespace App\Http\Requests\Search;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Arama sonuçları sayfasının (/results) filtreleri */
class SearchRequest extends FormRequest
{
    public const TYPES = ['all', 'videos', 'channels', 'playlists'];

    public const DATES = ['today', 'week', 'month', 'year'];

    public const DURATIONS = ['short', 'medium', 'long'];

    public const SORTS = ['relevance', 'date', 'views'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'date' => ['nullable', Rule::in(self::DATES)],
            'duration' => ['nullable', Rule::in(self::DURATIONS)],
            'sort' => ['nullable', Rule::in(self::SORTS)],
        ];
    }
}
