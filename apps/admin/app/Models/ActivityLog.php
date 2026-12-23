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
                isset($p['duration']) ? __($p['duration']) : null,
                isset($p['reason']) ? __('Neden: :reason', ['reason' => $p['reason']]) : null,
                ! empty($p['blocked_videos']) ? trans_choice(':count video kaldırıldı', $p['blocked_videos']) : null,
                ! empty($p['hidden_comments']) ? trans_choice(':count yorum gizlendi', $p['hidden_comments']) : null,
            ],
            AuditAction::UserUnbanned => [
                ! empty($p['restored_comments']) ? trans_choice(':count yorum geri getirildi', $p['restored_comments']) : null,
            ],
            AuditAction::ReportDismissed, AuditAction::VideoBlocked, AuditAction::VideoUnblocked => [
                isset($p['report_reason']) ? __('Şikayet: :reason', ['reason' => __($p['report_reason'])]) : null,
                isset($p['via']) ? '('.__($p['via']).')' : null,
            ],
            AuditAction::CommentDeleted => [
                ! empty($p['replies']) ? trans_choice(':count yanıtıyla', $p['replies']) : null,
                isset($p['report_reason']) ? __('Şikayet: :reason', ['reason' => __($p['report_reason'])]) : null,
            ],
            AuditAction::BannedWordCreated, AuditAction::BannedWordDeleted => [isset($p['action']) ? __($p['action']) : null],
            AuditAction::BannedWordUpdated => collect($p['changes'] ?? [])
                ->map(fn (array $change, string $field) => __($field).': '.__((string) $change['old']).' → '.__((string) $change['new']))
                ->values()
                ->all(),
            default => [],
        };

        return collect($parts)->filter()->implode(' · ') ?: null;
    }
}
