<?php

namespace App\Models\Site;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Sitenin kullanıcısı (şikayet eden, yorum yazan). Panelin yöneticileri App\Models\User'dır.
 */
class User extends SiteModel
{
    protected $table = 'users';

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    public function bans(): HasMany
    {
        return $this->hasMany(UserBan::class);
    }

    /** Şu an geçerli yasak (sitedeki User::activeBan ile aynı) */
    public function activeBan(): HasOne
    {
        return $this->hasOne(UserBan::class)->ofMany(['id' => 'max'], fn (Builder $query) => $query->active());
    }

    public function channel(): HasOne
    {
        return $this->hasOne(Channel::class);
    }

    /** Sitedeki kanal sayfası (kanalı yoksa null) */
    public function siteUrl(): ?string
    {
        return $this->channel?->siteUrl();
    }

    /** Sitedeki User::isBanned ile aynı: süresi dolan yasak kendiliğinden kalkar */
    public function isBanned(): bool
    {
        return $this->activeBan !== null;
    }

    /**
     * Yasaklar: site girişi engeller ve açık oturumu bir sonraki istekte kapatır.
     *
     * @param  CarbonInterface|null  $until  boşsa süresiz
     */
    public function ban(?CarbonInterface $until, string $reason, ?string $bannedBy = null): void
    {
        $ban = $this->bans()->create([
            'expires_at' => $until,
            'reason' => $reason,
            'banned_by' => $bannedBy,
        ]);

        $this->setRelation('activeBan', $until?->isPast() ? null : $ban);
    }

    /** Geçerli yasakları kaldırır; kayıtlar geçmiş olarak kalır */
    public function unban(?string $liftedBy = null): void
    {
        $this->bans()->active()->update(['lifted_at' => now(), 'lifted_by' => $liftedBy]);

        $this->setRelation('activeBan', null);
    }

    /** Kanalının yayındaki videolarını kaldırır (bkz. Video::block); kaldırılan video sayısı */
    public function blockVideos(): int
    {
        return Video::query()
            ->whereIn('channel_id', Channel::query()->select('id')->where('user_id', $this->id))
            ->whereNull('blocked_at')
            ->update(['blocked_at' => now()]);
    }

    /**
     * Yorumlarını gizler: sitede hiçbir yerde görünmezler (sitede Comment'in "visible" kapsamı),
     * silinmezler. Gizlenen yorumlara gelen bekleyen şikayetler kapanır. Gizlenen yorum sayısı döner.
     */
    public function hideComments(?string $by = null): int
    {
        $ids = Comment::query()->where('user_id', $this->id)->whereNull('hidden_at')->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        Comment::query()->whereIn('id', $ids)->update(['hidden_at' => now()]);
        Report::closeFor((new Comment)->getMorphClass(), $ids, resolvedBy: $by);

        return $ids->count();
    }

    /** Gizlenen yorumlarını geri getirir; geri gelen yorum sayısı */
    public function restoreComments(): int
    {
        return Comment::query()->where('user_id', $this->id)->whereNotNull('hidden_at')->update(['hidden_at' => null]);
    }

    /** Şu an yasaklı olanlar (süresi dolmamış) */
    public function scopeBanned(Builder $query): void
    {
        $query->whereHas('bans', fn (Builder $query) => $query->active());
    }
}
