<?php

namespace App\Http\Requests\Comment;

use App\Rules\NoBannedWords;
use Illuminate\Foundation\Http\FormRequest;

/** Yorumu yalnızca yazarı düzenler (CommentPolicy::update) */
class UpdateCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('comment'));
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:5000', new NoBannedWords],
        ];
    }
}
