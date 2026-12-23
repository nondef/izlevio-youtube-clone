<?php

namespace App\Http\Requests\Interaction;

use App\Enums\ReportReason;
use App\Models\Comment;
use App\Models\Video;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    /** Şikayet edilebilen içerikler: istekteki tür => model */
    public const TYPES = [
        'video' => Video::class,
        'comment' => Comment::class,
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'id' => ['required', 'string'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return [
            'reason' => __('şikayet nedeni'),
            'details' => __('açıklama'),
        ];
    }
}
