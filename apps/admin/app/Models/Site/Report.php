<?php

namespace App\Models\Site;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Sitede oluşturulan şikayet. reportable_type sitedeki sınıf adlarını taşır
 * ("App\Models\Video"); AppServiceProvider'daki morph eşlemesi bunları buradaki modellere çevirir.
 */
class Report extends SiteModel
{
    protected $table = 'reports';

    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** Şikayet edilen video ya da yorum; silinmişse null */
    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', ReportStatus::Pending);
    }

    /**
     * Bu içeriğe gelen bekleyen tüm şikayetleri kapatır (aynı içeriğe birden çok kişi şikayet edebilir).
     */
    public function closeAll(ReportStatus $status, ?string $resolvedBy = null): void
    {
        static::closeFor($this->reportable_type, [$this->reportable_id], $status, $resolvedBy);
    }

    /**
     * Bekleyen şikayetleri kapatır; kayıtlar geçmiş için silinmez.
     *
     * @param  iterable<string>  $ids
     */
    public static function closeFor(string $type, iterable $ids, ReportStatus $status = ReportStatus::Resolved, ?string $resolvedBy = null): void
    {
        static::query()
            ->where('reportable_type', $type)
            ->whereIn('reportable_id', collect($ids)->all())
            ->pending()
            ->update(['status' => $status->value, 'resolved_by' => $resolvedBy, 'resolved_at' => now()]);
    }

    /** Panelde gösterilen özet: video başlığı ya da yorumun başı */
    public function contentPreview(): string
    {
        return match (true) {
            $this->reportable instanceof Video => $this->reportable->title,
            $this->reportable instanceof Comment => Str::limit($this->reportable->content, 120),
            default => __('Silinmiş içerik'),
        };
    }

    /** İçeriğin sahibi: videoda kanal sahibi, yorumda yazan; içerik silinmişse null */
    public function author(): ?User
    {
        return match (true) {
            $this->reportable instanceof Video => $this->reportable->channel?->user,
            $this->reportable instanceof Comment => $this->reportable->user,
            default => null,
        };
    }

    public function contentUrl(): ?string
    {
        return $this->reportable?->siteUrl();
    }
}
