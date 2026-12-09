<?php

namespace App\Models\Site;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir yasak kararı. Kaldırılan ya da süresi dolan kayıt silinmez; kullanıcının yasak geçmişi olarak kalır.
 * Site aynı tabloyu girişte okur (apps/web User::activeBan).
 */
class UserBan extends SiteModel
{
    protected $table = 'user_bans';

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'lifted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Kaldırılmamış ve süresi dolmamış (expires_at boşsa süresiz) */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('lifted_at')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
