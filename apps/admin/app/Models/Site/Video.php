<?php

namespace App\Models\Site;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Video extends SiteModel
{
    protected $table = 'videos';

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'blocked_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Videoyu kaldırır: sitede görünmez ve kanal sahibi yeniden yayınlayamaz.
     * Dosyalar silinmez; kaldırma geri alınabilir.
     */
    public function block(): void
    {
        $this->forceFill(['blocked_at' => now()])->save();
    }

    public function unblock(): void
    {
        $this->forceFill(['blocked_at' => null])->save();
    }

    public function scopeBlocked(Builder $query): void
    {
        $query->whereNotNull('blocked_at');
    }

    /** Sitedeki izleme sayfası */
    public function siteUrl(): string
    {
        return config('site.url').'/view?v='.$this->id;
    }
}
