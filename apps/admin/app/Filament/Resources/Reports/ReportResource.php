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

    protected static string|UnitEnum|null $navigationGroup = 'Moderasyon';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'şikayet';

    protected static ?string $pluralModelLabel = 'Şikayetler';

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
                    ->label('Tür')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === (new Video)->getMorphClass() ? 'Video' : 'Yorum')
                    ->color(fn (string $state) => $state === (new Video)->getMorphClass() ? 'info' : 'gray'),
                TextColumn::make('content')
                    ->label('İçerik')
                    ->state(fn (Report $record) => $record->contentPreview())
                    ->description(fn (Report $record) => match (true) {
                        $record->reportable instanceof Video && $record->reportable->isBlocked() => 'Kaldırıldı',
                        $record->reportable instanceof Comment && $record->reportable->isHidden() => 'Gizlendi',
                        default => null,
                    })
                    ->url(fn (Report $record) => $record->contentUrl(), shouldOpenInNewTab: true)
                    ->limit(80)
                    ->wrap(),
                TextColumn::make('reason')
                    ->label('Neden')
                    ->badge()
                    ->color('danger'),
                TextColumn::make('details')
                    ->label('Açıklama')
                    ->placeholder('—')
                    ->limit(60)
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('reporter.name')
                    ->label('Şikayet eden')
                    ->placeholder('Silinmiş kullanıcı'),
                TextColumn::make('status')
                    ->label('Durum')
                    ->badge()
                    ->description(fn (Report $record) => $record->resolved_by),
                TextColumn::make('created_at')
                    ->label('Tarih')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Durum')
                    ->options(ReportStatus::class)
                    ->default(ReportStatus::Pending->value),
                SelectFilter::make('reason')
                    ->label('Neden')
                    ->options(ReportReason::class),
                SelectFilter::make('reportable_type')
                    ->label('Tür')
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
                        ->label('Yazarı yasakla'),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('dismissSelected')
                    ->label('Seçilenleri reddet')
                    ->icon(Heroicon::OutlinedXMark)
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        $records->each(function (Report $record) {
                            $record->closeAll(ReportStatus::Dismissed, self::admin());
                            Audit::log(AuditAction::ReportDismissed, $record->reportable ?? $record, self::context($record) + ['via' => 'Şikayetler, toplu']);
                        });

                        Notification::make()->title('Şikayetler reddedildi')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /** İçerik uygun: bu içeriğe gelen bekleyen tüm şikayetler kapanır */
    private static function dismissAction(): Action
    {
        return Action::make('dismiss')
            ->label('Reddet (içerik uygun)')
            ->icon(Heroicon::OutlinedCheck)
            ->color('gray')
            ->visible(fn (Report $record) => $record->status === ReportStatus::Pending)
            ->requiresConfirmation()
            ->modalDescription('Bu içeriğe gelen bekleyen tüm şikayetler reddedilir; içerik yerinde kalır.')
            ->action(function (Report $record) {
                $record->closeAll(ReportStatus::Dismissed, self::admin());
                Audit::log(AuditAction::ReportDismissed, $record->reportable ?? $record, self::context($record));

                Notification::make()->title('Şikayet reddedildi')->success()->send();
            });
    }

    /** Video sitede görünmez, kanal sahibi yeniden yayınlayamaz; dosyalar kalır, geri alınabilir */
    private static function blockVideoAction(): Action
    {
        return Action::make('blockVideo')
            ->label('Videoyu kaldır')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Report $record) => $record->reportable instanceof Video && ! $record->reportable->isBlocked())
            ->requiresConfirmation()
            ->modalDescription('Video sitede kimseye gösterilmez ve kanal sahibi yeniden yayınlayamaz. Bekleyen şikayetleri kapatılır. Kaldırma sonradan geri alınabilir.')
            ->action(function (Report $record) {
                $record->reportable->block();
                $record->closeAll(ReportStatus::Resolved, self::admin());
                Audit::log(AuditAction::VideoBlocked, $record->reportable, self::context($record));

                Notification::make()->title('Video kaldırıldı')->success()->send();
            });
    }

    private static function unblockVideoAction(): Action
    {
        return Action::make('unblockVideo')
            ->label('Kaldırmayı geri al')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Report $record) => $record->reportable instanceof Video && $record->reportable->isBlocked())
            ->requiresConfirmation()
            ->modalDescription('Video, kanal sahibinin seçtiği görünürlüğe döner.')
            ->action(function (Report $record) {
                $record->reportable->unblock();
                Audit::log(AuditAction::VideoUnblocked, $record->reportable, self::context($record));

                Notification::make()->title('Video geri yüklendi')->success()->send();
            });
    }

    private static function deleteCommentAction(): Action
    {
        return Action::make('deleteComment')
            ->label('Yorumu sil')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Report $record) => $record->reportable instanceof Comment)
            ->requiresConfirmation()
            ->modalDescription('Yorum ve yanıtları kalıcı olarak silinir; bekleyen şikayetleri kapatılır.')
            ->action(function (Report $record) {
                $comment = $record->reportable;
                $replies = $comment->replies()->count();

                $comment->deleteWithReplies(self::admin());
                // Silindikten sonra: silme başarısızsa kayıt düşmesin; başlık ve bağlantı bellekteki modelden
                Audit::log(AuditAction::CommentDeleted, $comment, self::context($record) + ['replies' => $replies]);

                Notification::make()->title('Yorum silindi')->success()->send();
            });
    }

    /** İşlem geçmişine yazılan şikayet bilgisi */
    private static function context(Report $record): array
    {
        return [
            'via' => 'Şikayetler',
            'report_id' => $record->id,
            'report_reason' => $record->reason?->getLabel(),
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
