<?php

namespace App\Http\Requests\Comment;

use App\Rules\NoBannedWords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreCommentRequest extends FormRequest
{
    /**
     * Gizli videoya başkası yorum yazamaz (yoksa sahibine bildirim de giderdi). Doğrulamadan önce
     * denetlenir ve 404 döner: gizli videonun varlığı belli olmasın.
     */
    public function authorize(): bool
    {
        abort_unless(Gate::allows('view', $this->route('video')), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:5000', new NoBannedWords],
            // Yalnızca bu videonun görünür ana yorumuna yanıt verilir (arayüz yanıtın yanıtını da
            // ana yoruma bağlar). Gizli yoruma yazılan yanıt kaydedilip görünmez kalırdı.
            'comment_id' => [
                'nullable',
                Rule::exists('comments', 'id')
                    ->where('video_id', $this->route('video')->id)
                    ->whereNull('comment_id')
                    ->whereNull('hidden_at'),
            ],
        ];
    }
}
