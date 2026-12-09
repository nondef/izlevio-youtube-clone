<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class WatchLater extends Model
{
    use HasUlids;

    protected $table = 'watch_later';

    protected $guarded = [];

    public function video()
    {
        return $this->belongsTo(Video::class, 'video_id');
    }
}
