<?php

namespace App\Http\Controllers;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /** Öneri kutusunda gösterilen en fazla kayıt; sınırsız sorgu tek harfle bütün tabloyu döndürürdü */
    private const LIMIT = 8;

    public function __invoke(Request $request, Channel $channel)
    {
        if ($request->q === null) {
            return [];
        }

        $value = mb_substr($request->q, 0, 1);

        $channel = Channel::search($request->q)
            ->query(fn (Builder $query) => $query->where('name', 'like', "{$value}%"))
            ->query(fn (Builder $query) => $query->select(['name', 'identifier', 'id']))
            ->take(self::LIMIT)
            ->get();

        // Scout yalnızca son query() geri çağrısını çalıştırır; filtre bu yüzden sondakinde olmalı.
        // (Üstteki "baş harf" filtresi bu nedenle bugüne kadar hiç çalışmadı; davranış değişmesin diye
        // ona dokunulmadı.) Gizli, işlenmemiş ya da kaldırılmış videolar önerilmez.
        $video = \App\Models\Video::search($request->q)
            ->query(fn (Builder $query) => $query->where('title', 'like', "{$value}%"))
            ->query(fn (Builder $query) => $query->published()->select(['title', 'id']))
            ->take(self::LIMIT)
            ->get();

        return [
            'channels' => $channel,
            'videos' => $video
        ];
    }
}
