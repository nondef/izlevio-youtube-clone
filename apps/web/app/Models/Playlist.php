<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Playlist extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    /**
     * Veritabanında yabancı anahtar olmadığı için listedeki kayıtlar burada temizlenir.
     */
    protected static function booted(): void
    {
        static::deleting(fn (Playlist $playlist) => $playlist->items()->delete());
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items()
    {
        return $this->hasMany(PlaylistItem::class, 'playlist_id');
    }

    /** Liste kartı için: video sayısı ve kapak görseli olacak ilk video (bkz. PlaylistCards) */
    public function scopeWithCardData(Builder $query): void
    {
        $query->withCount('visibleItems as videos_count')
            ->with(['visibleItems' => fn ($query) => $query->oldest()->limit(1)->with('video')]);
    }

    /** İzleyicilere açık videoları içeren kayıtlar (gizlenen video listede görünmez) */
    public function visibleItems()
    {
        return $this->items()->whereHas('video', fn (Builder $query) => $query->published());
    }
}
