<?php

namespace App\Filament\Actions;

use App\Enums\AuditAction;
use App\Models\Site\User;
use App\Support\Audit;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Kullanıcı yasaklama penceresi; Kullanıcılar ekranında ve Şikayetler'de (içeriğin yazarı) kullanılır.
 */
class BanUserAction
{
    /** Süre seçenekleri: gün sayısı; "permanent" süresiz */
    public const DURATIONS = [
        '1' => '1 gün',
        '7' => '7 gün',
        '30' => '30 gün',
        'permanent' => 'Süresiz',
    ];

    /**
     * @param  Closure(Model): ?User  $user  satırdan yasaklanacak kullanıcıyı bulur
     */
    public static function make(string $name, Closure $user): Action
    {
        return Action::make($name)
            ->label(__('Yasakla'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Model $record) => ($target = $user($record)) && ! $target->isBanned())
            ->modalHeading(fn (Model $record) => __(':name yasaklansın mı?', ['name' => $user($record)?->name]))
            ->modalDescription(__('Kullanıcı siteye giriş yapamaz; açık oturumu bir sonraki isteğinde kapanır ve yasak nedenini görür.'))
            ->modalSubmitActionLabel(__('Yasakla'))
            ->schema([
                Select::make('duration')
                    ->label(__('Süre'))
                    ->options(array_map(__(...), self::DURATIONS))
                    ->default('7')
                    ->required(),
                Textarea::make('reason')
                    ->label(__('Neden'))
                    ->helperText(__('Kullanıcı giriş ekranında bu metni görür.'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
                Toggle::make('block_videos')
                    ->label(__('Kanalın yayındaki videolarını da kaldır'))
                    ->helperText(__('Yasak kalkınca videolar kendiliğinden geri gelmez; Videolar ekranından tek tek geri alınır.')),
                Toggle::make('hide_comments')
                    ->label(__('Yorumlarını gizle'))
                    ->helperText(__('Yorumlar silinmez, sitede hiçbir yerde görünmez; yasak kaldırılırken geri getirilebilir.')),
            ])
            ->action(function (Model $record, array $data) use ($user) {
                $target = $user($record);
                $admin = auth()->user()?->email;
                $until = $data['duration'] === 'permanent' ? null : now()->addDays((int) $data['duration']);

                $target->ban($until, $data['reason'], $admin);
                $blocked = ! empty($data['block_videos']) ? $target->blockVideos() : 0;
                $hidden = ! empty($data['hide_comments']) ? $target->hideComments($admin) : 0;

                Audit::log(AuditAction::UserBanned, $target, [
                    'duration' => self::DURATIONS[$data['duration']] ?? $data['duration'],
                    'until' => $until?->toDateTimeString(),
                    'reason' => $data['reason'],
                    'blocked_videos' => $blocked,
                    'hidden_comments' => $hidden,
                ]);

                Notification::make()
                    ->title(__(':name yasaklandı', ['name' => $target->name]))
                    ->body(collect([
                        $blocked ? trans_choice(':count video kaldırıldı.', $blocked) : null,
                        $hidden ? trans_choice(':count yorum gizlendi.', $hidden) : null,
                    ])->filter()->implode(' ') ?: null)
                    ->success()
                    ->send();
            });
    }

    public static function unban(string $name, Closure $user): Action
    {
        return Action::make($name)
            ->label(__('Yasağı kaldır'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Model $record) => $user($record)?->isBanned() ?? false)
            ->modalHeading(fn (Model $record) => __(':name için yasak kaldırılsın mı?', ['name' => $user($record)?->name]))
            ->modalDescription(__('Kullanıcı yeniden giriş yapabilir. Kaldırılan videoları geri gelmez; Videolar ekranından geri alınır.'))
            ->modalSubmitActionLabel(__('Yasağı kaldır'))
            ->schema([
                Toggle::make('restore_comments')
                    ->label(__('Gizlenen yorumlarını geri getir'))
                    ->default(true),
            ])
            ->action(function (Model $record, array $data) use ($user) {
                $target = $user($record);
                $target->unban(auth()->user()?->email);
                $restored = ! empty($data['restore_comments']) ? $target->restoreComments() : 0;

                Audit::log(AuditAction::UserUnbanned, $target, ['restored_comments' => $restored]);

                Notification::make()
                    ->title(__(':name için yasak kaldırıldı', ['name' => $target->name]))
                    ->body($restored ? trans_choice(':count yorum geri getirildi.', $restored) : null)
                    ->success()
                    ->send();
            });
    }
}
