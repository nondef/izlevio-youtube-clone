<?php

namespace App\Filament\Resources\Videos;

use App\Enums\AuditAction;
use App\Filament\Resources\Videos\Pages\ManageVideos;
use App\Models\Site\Report;
use App\Models\Site\Video;
use App\Support\Audit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Şikayet beklemeden videoları aramak, kaldırmak ve kaldırmayı geri almak için.
 */
class VideoResource extends Resource
{
    protected static ?string $model = Video::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFilm;

    public static function getNavigationGroup(): string|UnitEnum|null

    {

        return __('Moderasyon');

    }

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string

    {

        return __('video');

    }

    public static function getPluralModelLabel(): string

    {

        return __('Videolar');

    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('channel'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Başlık'))
                    ->searchable()
                    ->limit(70)
                    ->wrap()
                    ->url(fn (Video $record) => $record->siteUrl(), shouldOpenInNewTab: true),
                TextColumn::make('channel.name')
                    ->label(__('Kanal'))
                    ->url(fn (Video $record) => $record->channel?->siteUrl(), shouldOpenInNewTab: true),
                TextColumn::make('visibility')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (Video $record) => match (true) {
                        $record->isBlocked() => 'Kaldırıldı',
                        $record->is_published => 'Herkese açık',
                        default => 'Gizli',
                    })
                    ->formatStateUsing(fn (string $state) => __($state))
                    ->color(fn (string $state) => match ($state) {
                        'Kaldırıldı' => 'danger',
                        'Herkese açık' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('view_count')
                    ->label(__('İzlenme'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label(__('Yüklenme'))
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('blocked_at')
                    ->label(__('Kaldırılanlar'))
                    ->nullable()
                    ->trueLabel(__('Yalnızca kaldırılanlar'))
                    ->falseLabel(__('Kaldırılmayanlar')),
            ])
            ->recordActions([
                Action::make('block')
                    ->label(__('Kaldır'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (Video $record) => ! $record->isBlocked())
                    ->requiresConfirmation()
                    ->modalDescription(__('Video sitede kimseye gösterilmez ve kanal sahibi yeniden yayınlayamaz. Bekleyen şikayetleri kapatılır.'))
                    ->action(function (Video $record) {
                        $record->block();
                        Report::closeFor($record->getMorphClass(), [$record->id], resolvedBy: auth()->user()?->email);
                        Audit::log(AuditAction::VideoBlocked, $record, ['via' => 'Videolar']);

                        Notification::make()->title(__('Video kaldırıldı'))->success()->send();
                    }),
                Action::make('unblock')
                    ->label(__('Geri al'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (Video $record) => $record->isBlocked())
                    ->requiresConfirmation()
                    ->action(function (Video $record) {
                        $record->unblock();
                        Audit::log(AuditAction::VideoUnblocked, $record, ['via' => 'Videolar']);

                        Notification::make()->title(__('Video geri yüklendi'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageVideos::route('/'),
        ];
    }
}
