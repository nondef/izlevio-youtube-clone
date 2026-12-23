<?php

namespace App\Http\Requests\Comment;

use App\Support\CommentFeed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Videonun yorum listesi (sonraki sayfalar, sıralama) */
class CommentFeedRequest extends FormRequest
{
    /** Gizli videonun yorumları başkasına okunmaz; 404 ki videonun varlığı belli olmasın */
    public function authorize(): bool
    {
        abort_unless(Gate::allows('view', $this->route('video')), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'sort' => ['nullable', Rule::in(CommentFeed::SORTS)],
        ];
    }

    public function sort(): string
    {
        return $this->validated('sort') ?? 'top';
    }
}
