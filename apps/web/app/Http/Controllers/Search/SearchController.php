<?php

namespace App\Http\Controllers\Search;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    /** Öneri kutusunda gösterilen en fazla kayıt; sınırsız sorgu tek harfle bütün tabloyu döndürürdü */
    private const LIMIT = 8;

    public function __invoke(Request $request, Channel $channel)
    {
        // Dizi gibi beklenmeyen değerler 500 yerine 422 döner (ör. ?q[]=a)
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        if ($q === null) {
            return [];
        }

        // Scout yalnızca son query() geri çağrısını çalıştırır; ek filtreler aynı geri çağrıda olmalı
        $channel = Channel::search($q)
            ->query(fn (Builder $query) => $query->select(['name', 'identifier', 'id']))
            ->take(self::LIMIT)
            ->get();

        // Gizli, işlenmemiş ya da kaldırılmış videolar önerilmez
        $video = \App\Models\Video::search($q)
            ->query(fn (Builder $query) => $query->published()->select(['title', 'id']))
            ->take(self::LIMIT)
            ->get();

        return [
            'channels' => $channel,
            'videos' => $video
        ];
    }
}
