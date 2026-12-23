<?php

namespace App\Filament\Resources\Reports;

use App\Enums\AuditAction;
use App\Enums\ReportReason;
use App\Filament\Actions\BanUserAction;
use App\Enums\ReportStatus;
use App\Filament\Resources\Reports\Pages\ManageReports;
use App\Models\Site\Comment;
use App\Models\Site\Report;
use App\Models\Site\Video;
use App\Support\Audit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use UnitEnum;

class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    public static function getNavigationGroup(): string|UnitEnum|null

    {

        return __('Moderasyon');

    }

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string

    {

        return __('şikayet');

    }

    public static function getPluralModelLabel(): string

    {

        return __('Şikayetler');

    }

    /** Şikayetler sitedeki formdan gelir; panelden oluşturulmaz */
    public static function canCreate(): bool
    {
        return false;
    }

    /** Menüde bekleyen şikayet sayısı */
    public static function getNavigationBadge(): ?string
    {
        $pending = Report::pending()->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    /** Karar kayıtlarında yöneticinin e-postası tutulur (yöneticiler sitenin veritabanında değil) */
    private static function admin(): ?string
    {
        return auth()->user()?->email;
    }

    public static function table(Table $table): Table
    {
        return $table
            // Yazarı yasakla için içeriğin sahibi de yüklenir
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'reporter',
                'reportable' => fn (MorphTo $morph) => $morph->morphWith([
                    Video::class => ['channel.user'],
                    Comment::class => ['user'],
                ]),
            ]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reportable_type')
                    ->label(__('Tür'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === (new Video)->getMorphClass() ? __('Video') : __('Yorum'))
                    ->color(fn (string $state) => $state === (new Video)->getMorphClass() ? 'info' : 'gray'),
                TextColumn::make('content')
                    ->label(__('İçerik'))
                    ->state(fn (Report $record) => $record->contentPreview())
                    ->description(fn (Report $record) => match (true) {
                        $record->reportable instanceof Video && $record->reportable->isBlocked() => __('Kaldırıldı'),
                        $record->reportable instanceof Comment && $record->reportable->isHidden() => __('Gizlendi'),
                        default => null,
                    })
                    ->url(fn (Report $record) => $record->contentUrl(), shouldOpenInNewTab: true)
                    ->limit(80)
                    ->wrap(),
                TextColumn::make('reason')
                    ->label(__('Neden'))
                    ->badge()
                    ->color('danger'),
                TextColumn::make('details')
                    ->label(__('Açıklama'))
                    ->placeholder('—')
                    ->limit(60)
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('reporter.name')
                    ->label(__('Şikayet eden'))
                    ->placeholder(__('Silinmiş kullanıcı')),
                TextColumn::make('status')
                    ->label(__('Durum'))
                    ->badge()
                    ->description(fn (Report $record) => $record->resolved_by),
                TextColumn::make('created_at')
                    ->label(__('Tarih'))
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Durum'))
                    ->options(ReportStatus::class)
                    ->default(ReportStatus::Pending->value),
                SelectFilter::make('reason')
                    ->label(__('Neden'))
                    ->options(ReportReason::class),
                SelectFilter::make('reportable_type')
                    ->label(__('Tür'))
                    ->options([
                        (new Video)->getMorphClass() => 'Video',
                        (new Comment)->getMorphClass() => 'Yorum',
                    ]),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::dismissAction(),
                    self::blockVideoAction(),
                    self::unblockVideoAction(),
                    self::deleteCommentAction(),
                    BanUserAction::make('banAuthor', fn (Report $record) => $record->author())
                        ->label(__('Yazarı yasakla')),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('dismissSelected')
                    ->label(__('Seçilenleri reddet'))
                    ->icon(Heroicon::OutlinedXMark)
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        $records->each(function (Report $record) {
                            $record->closeAll(ReportStatus::Dismissed, self::admin());
                            Audit::log(AuditAction::ReportDismissed, $record->reportable ?? $record, self::context($record) + ['via' => 'Şikayetler, toplu']);
                        });

                        Notification::make()->title(__('Şikayetler reddedildi'))->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** İçerik uygun: bu içeriğe gelen bekleyen tüm şikayetler kapanır */
    private static function dismissAction(): Action
    {
        return Action::make('dismiss')
            ->label(__('Reddet (içerik uygun)'))
            ->icon(Heroicon::OutlinedCheck)
            ->color('gray')
            ->visible(fn (Report $record) => $record->status === ReportStatus::Pending)
            ->requiresConfirmation()
            ->modalDescription(__('Bu içeriğe gelen bekleyen tüm şikayetler reddedilir; içerik yerinde kalır.'))
            ->action(function (Report $record) {
                $record->closeAll(ReportStatus::Dismissed, self::admin());
                Audit::log(AuditAction::ReportDismissed, $record->reportable ?? $record, self::context($record));

                Notification::make()->title(__('Şikayet reddedildi'))->success()->send();
            });
    }

    /** Video sitede görünmez, kanal sahibi yeniden yayınlayamaz; dosyalar kalır, geri alınabilir */
    private static function blockVideoAction(): Action
    {
        return Action::make('blockVideo')
            ->label(__('Videoyu kaldır'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Report $record) => $record->reportable instanceof Video && ! $record->reportable->isBlocked())
            ->requiresConfirmation()
            ->modalDescription(__('Video sitede kimseye gösterilmez ve kanal sahibi yeniden yayınlayamaz. Bekleyen şikayetleri kapatılır. Kaldırma sonradan geri alınabilir.'))
            ->action(function (Report $record) {
                $record->reportable->block();
                $record->closeAll(ReportStatus::Resolved, self::admin());
                Audit::log(AuditAction::VideoBlocked, $record->reportable, self::context($record));

                Notification::make()->title(__('Video kaldırıldı'))->success()->send();
            });
    }

    private static function unblockVideoAction(): Action
    {
        return Action::make('unblockVideo')
            ->label(__('Kaldırmayı geri al'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Report $record) => $record->reportable instanceof Video && $record->reportable->isBlocked())
            ->requiresConfirmation()
            ->modalDescription(__('Video, kanal sahibinin seçtiği görünürlüğe döner.'))
            ->action(function (Report $record) {
                $record->reportable->unblock();
                Audit::log(AuditAction::VideoUnblocked, $record->reportable, self::context($record));

                Notification::make()->title(__('Video geri yüklendi'))->success()->send();
            });
    }

    private static function deleteCommentAction(): Action
    {
        return Action::make('deleteComment')
            ->label(__('Yorumu sil'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Report $record) => $record->reportable instanceof Comment)
            ->requiresConfirmation()
            ->modalDescription(__('Yorum ve yanıtları kalıcı olarak silinir; bekleyen şikayetleri kapatılır.'))
            ->action(function (Report $record) {
                $comment = $record->reportable;
                $replies = $comment->replies()->count();

                $comment->deleteWithReplies(self::admin());
                // Silindikten sonra: silme başarısızsa kayıt düşmesin; başlık ve bağlantı bellekteki modelden
                Audit::log(AuditAction::CommentDeleted, $comment, self::context($record) + ['replies' => $replies]);

                Notification::make()->title(__('Yorum silindi'))->success()->send();
            });
    }

    /** İşlem geçmişine yazılan şikayet bilgisi */
    private static function context(Report $record): array
    {
        return [
            'via' => 'Şikayetler',
            'report_id' => $record->id,
            'report_reason' => Audit::inSourceLanguage(fn () => $record->reason?->getLabel()),
            'reporter' => $record->reporter?->name,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReports::route('/'),
        ];
    }
}
