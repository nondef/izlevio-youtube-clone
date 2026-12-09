<?php

namespace App\Models;

use App\Enums\AuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İşlem geçmişi kaydı (bkz. App\Support\Audit). Yalnızca eklenir; değiştirilmez, silinmez.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Tablodaki tek satırlık açıklama; ayrıntıların tamamı "Ayrıntı" penceresinde */
    public function summary(): ?string
    {
        $p = $this->properties ?? [];

        $parts = match ($this->action) {
            AuditAction::UserBanned => [
                $p['duration'] ?? null,
                isset($p['reason']) ? "Neden: {$p['reason']}" : null,
                ! empty($p['blocked_videos']) ? "{$p['blocked_videos']} video kaldırıldı" : null,
                ! empty($p['hidden_comments']) ? "{$p['hidden_comments']} yorum gizlendi" : null,
            ],
            AuditAction::UserUnbanned => [
                ! empty($p['restored_comments']) ? "{$p['restored_comments']} yorum geri getirildi" : null,
            ],
            AuditAction::ReportDismissed, AuditAction::VideoBlocked, AuditAction::VideoUnblocked => [
                isset($p['report_reason']) ? "Şikayet: {$p['report_reason']}" : null,
                isset($p['via']) ? "({$p['via']})" : null,
            ],
            AuditAction::CommentDeleted => [
                ! empty($p['replies']) ? "{$p['replies']} yanıtıyla" : null,
                isset($p['report_reason']) ? "Şikayet: {$p['report_reason']}" : null,
            ],
            AuditAction::BannedWordCreated, AuditAction::BannedWordDeleted => [$p['action'] ?? null],
            AuditAction::BannedWordUpdated => collect($p['changes'] ?? [])
                ->map(fn (array $change, string $field) => "{$field}: {$change['old']} → {$change['new']}")
                ->values()
                ->all(),
            default => [],
        };

        return collect($parts)->filter()->implode(' · ') ?: null;
    }
}
