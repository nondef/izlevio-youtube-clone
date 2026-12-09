<?php

namespace App\Models;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Video ya da yorum şikayeti. Site yalnızca oluşturur; kararları yönetim paneli verir.
 */
class Report extends Model
{
    use HasUlids;

    protected $guarded = [];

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
     * İçerik sahibince silinince bekleyen şikayetler kapanır; geçmiş için kayıtlar silinmez.
     *
     * @param  iterable<string>  $ids
     */
    public static function closeFor(string $type, iterable $ids): void
    {
        static::query()
            ->where('reportable_type', $type)
            ->whereIn('reportable_id', collect($ids)->all())
            ->pending()
            ->update(['status' => ReportStatus::Resolved->value, 'resolved_at' => now()]);
    }
}
