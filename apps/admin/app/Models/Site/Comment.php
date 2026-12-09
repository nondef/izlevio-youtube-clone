<?php

namespace App\Models\Site;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends SiteModel
{
    protected $table = 'comments';

    protected function casts(): array
    {
        return [
            'hidden_at' => 'datetime',
        ];
    }

    /** Gizli mi? (yazarı yasaklanırken; sitede görünmez) */
    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'comment_id');
    }

    /**
     * Yorumu yanıtlarıyla siler; sitedeki silme ile aynı (bkz. sitede Comment::deleting).
     * Yanıtların bekleyen şikayetleri de kapanır.
     */
    public function deleteWithReplies(?string $resolvedBy = null): void
    {
        $ids = $this->replies()->pluck('id')->push($this->id);

        Report::closeFor($this->getMorphClass(), $ids, resolvedBy: $resolvedBy);

        // Sitedeki silmeyle aynı: polimorfik oylar (yabancı anahtar yok) ve beğeni bildirimleri de gider
        $site = $this->getConnection();
        $site->table('votes')->where('voteable_type', $this->getMorphClass())->whereIn('voteable_id', $ids)->delete();
        $site->table('notifications')->where('type', 'like')->whereIn('data->subject_id', $ids)->delete();

        $this->replies()->delete();
        $this->delete();
    }

    /** Sitede yorumun bulunduğu video */
    public function siteUrl(): string
    {
        return config('site.url').'/view?v='.$this->video_id;
    }
}
