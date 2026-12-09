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

    protected static string|UnitEnum|null $navigationGroup = 'Moderasyon';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'video';

    protected static ?string $pluralModelLabel = 'Videolar';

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
                    ->label('Başlık')
                    ->searchable()
                    ->limit(70)
                    ->wrap()
                    ->url(fn (Video $record) => $record->siteUrl(), shouldOpenInNewTab: true),
                TextColumn::make('channel.name')
                    ->label('Kanal')
                    ->url(fn (Video $record) => $record->channel?->siteUrl(), shouldOpenInNewTab: true),
                TextColumn::make('visibility')
                    ->label('Durum')
                    ->badge()
                    ->state(fn (Video $record) => match (true) {
                        $record->isBlocked() => 'Kaldırıldı',
                        $record->is_published => 'Herkese açık',
                        default => 'Gizli',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Kaldırıldı' => 'danger',
                        'Herkese açık' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('view_count')
                    ->label('İzlenme')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Yüklenme')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('blocked_at')
                    ->label('Kaldırılanlar')
                    ->nullable()
                    ->trueLabel('Yalnızca kaldırılanlar')
                    ->falseLabel('Kaldırılmayanlar'),
            ])
            ->recordActions([
                Action::make('block')
                    ->label('Kaldır')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (Video $record) => ! $record->isBlocked())
                    ->requiresConfirmation()
                    ->modalDescription('Video sitede kimseye gösterilmez ve kanal sahibi yeniden yayınlayamaz. Bekleyen şikayetleri kapatılır.')
                    ->action(function (Video $record) {
                        $record->block();
                        Report::closeFor($record->getMorphClass(), [$record->id], resolvedBy: auth()->user()?->email);
                        Audit::log(AuditAction::VideoBlocked, $record, ['via' => 'Videolar']);

                        Notification::make()->title('Video kaldırıldı')->success()->send();
                    }),
                Action::make('unblock')
                    ->label('Geri al')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (Video $record) => $record->isBlocked())
                    ->requiresConfirmation()
                    ->action(function (Video $record) {
                        $record->unblock();
                        Audit::log(AuditAction::VideoUnblocked, $record, ['via' => 'Videolar']);

                        Notification::make()->title('Video geri yüklendi')->success()->send();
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
