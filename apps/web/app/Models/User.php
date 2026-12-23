<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements HasLocalePreference
{
    use HasApiTokens, HasFactory, Notifiable, HasUlids, TwoFactorAuthenticatable;

    /** Kullanıcının ayarlardan açıp kapatabildiği bildirim türleri (bkz. wantsNotification) */
    public const array NOTIFICATION_TYPES = [
        'comments',
        'replies',
        'likes',
        'new_videos',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * Model JSON'a çevrilince gitmeyen alanlar. Kişisel alanlar da burada: bir ilişki tüm modeli
     * yüklese bile (ör. yorumun yazarı) başkalarına görünmezler. Kullanıcının kendisine
     * gerektiğinde açıkça verilir (ör. HandleInertiaRequests: only('id', 'name', 'email')).
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'email',
        'email_verified_at',
        'watch_history_paused',
        'notification_preferences',
        'locale',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'watch_history_paused' => 'boolean',
            'notification_preferences' => 'array',
        ];
    }

    /** Yönetim panelinden verilen yasakların geçmişi (kararlar apps/admin'de verilir) */
    public function bans(): HasMany
    {
        return $this->hasMany(UserBan::class);
    }

    /** Şu an geçerli yasak: kaldırılmamış ve süresi dolmamış olanların en yenisi */
    public function activeBan(): HasOne
    {
        return $this->hasOne(UserBan::class)->ofMany(['id' => 'max'], fn (Builder $query) => $query->active());
    }

    /** Yönetim panelinden yasaklandı mı? Süresi dolan yasak kendiliğinden kalkar (expires_at boşsa süresiz) */
    public function isBanned(): bool
    {
        return $this->activeBan !== null;
    }

    /** Giriş ekranında gösterilen açıklama: süre ve neden (uygulama UTC'de; tarih Türkiye saatiyle) */
    public function banMessage(): string
    {
        $ban = $this->activeBan;

        $until = $ban?->expires_at
            ? __('Yasak :date tarihinde kalkacak.', ['date' => $ban->expires_at->timezone('Europe/Istanbul')->translatedFormat('j F Y H:i')])
            : __('Yasak süresiz.');

        return trim(__('Hesabınız askıya alındı.')." {$until} ".($ban?->reason ? __('Neden: :reason', ['reason' => $ban->reason]) : ''));
    }

    /**
     * Zilde gösterilen bildirimler. Bildirim yorumun önizlemesini kendi içinde saklar; yorumu
     * gizlenen bildirim (ör. yazarı yasaklandı) görünmez ve sayılmaz, yorum geri gelince geri gelir.
     * Video bildirimlerinde ve video beğenilerinde comment boştur; onlar hep görünür.
     */
    public function visibleNotifications(): MorphMany
    {
        return $this->notifications()->where(fn (Builder $query) => $query
            ->whereNull('comment_id')
            ->orWhereNotIn('comment_id', Comment::withHidden()->select('id')->whereNotNull('hidden_at')));
    }

    /** Ayar hiç kaydedilmemişse bildirim açık sayılır */
    public function wantsNotification(string $type): bool
    {
        return $this->notification_preferences[$type] ?? true;
    }

    public function channel()
    {
        return $this->hasOne(Channel::class);
    }

    public function watchLater()
    {
        return $this->hasMany(WatchLater::class, 'user_id');
    }

    /** İzlediği videolar; geçmişten kaldırılanlar da (hidden_at) görüntülenme sayıldığı için kalır */
    public function watchHistory(): HasMany
    {
        return $this->hasMany(WatchHistory::class);
    }

    public function playlists()
    {
        return $this->hasMany(Playlist::class, 'user_id');
    }

    /** İzleyicilere açık videolara verilen beğeniler ("Beğendiğim videolar") */
    public function videoLikes()
    {
        return $this->hasMany(Vote::class, 'user_id')
            ->where('type', 'up')
            ->whereHasMorph('voteable', [Video::class], fn ($query) => $query->published());
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function subscribedChannels()
    {
        return $this->belongsToMany(Channel::class, 'subscriptions', 'user_id', 'channel_id')
            ->withTimestamps();
    }

    /** Kuyruktaki e-postalar ve bildirimler alıcının dilinde hazırlanır */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }
}
