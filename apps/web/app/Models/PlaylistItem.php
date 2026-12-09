<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class PlaylistItem extends Model
{
    use HasUlids;

    protected $guarded = [];

    // Video eklenip çıkarılınca listenin "güncellendi" zamanı da değişir
    protected $touches = ['playlist'];

    public function playlist()
    {
        return $this->belongsTo(Playlist::class, 'playlist_id');
    }

    public function video()
    {
        return $this->belongsTo(Video::class, 'video_id');
    }
}
