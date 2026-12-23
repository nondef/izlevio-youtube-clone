<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * İşlem geçmişindeki işlem türleri (bkz. App\Support\Audit).
 */
enum AuditAction: string implements HasColor, HasIcon, HasLabel
{
    case ReportDismissed = 'report.dismissed';
    case VideoBlocked = 'video.blocked';
    case VideoUnblocked = 'video.unblocked';
    case CommentDeleted = 'comment.deleted';
    case UserBanned = 'user.banned';
    case UserUnbanned = 'user.unbanned';
    case BannedWordCreated = 'banned_word.created';
    case BannedWordUpdated = 'banned_word.updated';
    case BannedWordDeleted = 'banned_word.deleted';
    case AdminLogin = 'admin.login';
    case AdminLogout = 'admin.logout';
    case AdminLoginFailed = 'admin.login_failed';

    public function getLabel(): string
    {
        return __(match ($this) {
            self::ReportDismissed => 'Şikayet reddedildi',
            self::VideoBlocked => 'Video kaldırıldı',
            self::VideoUnblocked => 'Video geri yüklendi',
            self::CommentDeleted => 'Yorum silindi',
            self::UserBanned => 'Kullanıcı yasaklandı',
            self::UserUnbanned => 'Yasak kaldırıldı',
            self::BannedWordCreated => 'Yasaklı kelime eklendi',
            self::BannedWordUpdated => 'Yasaklı kelime değişti',
            self::BannedWordDeleted => 'Yasaklı kelime silindi',
            self::AdminLogin => 'Giriş',
            self::AdminLogout => 'Çıkış',
            self::AdminLoginFailed => 'Başarısız giriş',
        });
    }

    public function getColor(): string
    {
        return match ($this) {
            self::VideoBlocked, self::CommentDeleted, self::UserBanned, self::BannedWordDeleted, self::AdminLoginFailed => 'danger',
            self::VideoUnblocked, self::UserUnbanned => 'success',
            self::BannedWordCreated, self::BannedWordUpdated => 'warning',
            self::ReportDismissed, self::AdminLogin, self::AdminLogout => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::ReportDismissed => Heroicon::OutlinedCheck,
            self::VideoBlocked => Heroicon::OutlinedNoSymbol,
            self::VideoUnblocked, self::UserUnbanned => Heroicon::OutlinedArrowUturnLeft,
            self::CommentDeleted, self::BannedWordDeleted => Heroicon::OutlinedTrash,
            self::UserBanned => Heroicon::OutlinedUserMinus,
            self::BannedWordCreated, self::BannedWordUpdated => Heroicon::OutlinedChatBubbleBottomCenterText,
            self::AdminLogin => Heroicon::OutlinedArrowRightOnRectangle,
            self::AdminLogout => Heroicon::OutlinedArrowLeftOnRectangle,
            self::AdminLoginFailed => Heroicon::OutlinedShieldExclamation,
        };
    }
}
