<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class WatchHistory extends Model
{
    use HasFactory, HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'hidden_at' => 'datetime',
        ];
    }

    /** Kullanıcının izleme geçmişinde görünen kayıtlar (bkz. hidden_at) */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('hidden_at');
    }

    /**
     * Verilen videolardan kullanıcının izlediklerini döner; listelerde "İzlendi" etiketi için.
     *
     * @return Collection<string, int> video_id anahtarlı (has() ile sorgulanır)
     */
    public static function watchedVideoIds(?User $user, iterable $videoIds): Collection
    {
        if (! $user) {
            return collect();
        }

        return static::query()
            ->where('user_id', $user->id)
            ->whereIn('video_id', $videoIds)
            ->pluck('video_id')
            ->flip();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function video()
    {
        return $this->belongsTo(Video::class, 'video_id');
    }
}
