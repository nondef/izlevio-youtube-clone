<?php

namespace App\Support;

use App\Enums\AuditAction;
use App\Models\ActivityLog;
use App\Models\Site\BannedWord;
use App\Models\Site\Comment;
use App\Models\Site\Report;
use App\Models\Site\User as SiteUser;
use App\Models\Site\Video;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Yönetici işlemlerini işlem geçmişine yazar (Sistem → İşlem geçmişi).
 *
 * Konunun adı ve bağlantısı işlem anında saklanır; video ya da yorum sonradan silinse de kayıt okunur.
 */
final class Audit
{
    /**
     * @param  array<string, mixed>  $properties  ayrıntılar (neden, süre, sayılar…)
     * @param  User|null  $admin  verilmezse oturumdaki yönetici (giriş olayında henüz oturum yoktur)
     */
    /**
     * Kayda yazılan etiketler yöneticinin diline bağlı olmasın: kaynak dilde (Türkçe) saklanır,
     * gösterilirken __() ile o anki dile çevrilir.
     */
    public static function inSourceLanguage(callable $callback): mixed
    {
        $locale = app()->getLocale();
        app()->setLocale('tr');

        try {
            return $callback();
        } finally {
            app()->setLocale($locale);
        }
    }

    public static function log(AuditAction $action, ?Model $subject = null, array $properties = [], ?User $admin = null, ?string $email = null): ActivityLog
    {
        $admin ??= auth()->user();

        return ActivityLog::create([
            'user_id' => $admin?->getKey(),
            'admin_email' => $email ?? $admin?->email,
            'action' => $action,
            'subject_type' => $subject ? self::type($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject ? Str::limit(self::label($subject), 200) : null,
            'subject_url' => $subject && method_exists($subject, 'siteUrl') ? $subject->siteUrl() : null,
            'properties' => array_filter($properties, fn ($value) => $value !== null && $value !== '') ?: null,
            'ip' => request()?->ip(),
        ]);
    }

    private static function type(Model $subject): string
    {
        return match (true) {
            $subject instanceof Video => 'video',
            $subject instanceof Comment => 'comment',
            $subject instanceof SiteUser => 'user',
            $subject instanceof Report => 'report',
            $subject instanceof BannedWord => 'banned_word',
            default => Str::snake(class_basename($subject)),
        };
    }

    private static function label(Model $subject): string
    {
        return match (true) {
            $subject instanceof Video => $subject->title,
            $subject instanceof Comment => Str::limit($subject->content, 80),
            $subject instanceof SiteUser => "{$subject->name} ({$subject->email})",
            $subject instanceof Report => $subject->contentPreview(),
            $subject instanceof BannedWord => $subject->word,
            default => (string) $subject->getKey(),
        };
    }
}
