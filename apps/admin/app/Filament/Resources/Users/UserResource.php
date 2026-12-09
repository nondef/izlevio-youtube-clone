<?php

namespace App\Filament\Resources\Users;

use App\Filament\Actions\BanUserAction;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Site\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Sitenin kullanıcıları: arama, yasaklama ve yasağı kaldırma.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Moderasyon';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'kullanıcı';

    protected static ?string $pluralModelLabel = 'Kullanıcılar';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['channel', 'activeBan']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Ad')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('E-posta')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('channel.name')
                    ->label('Kanal')
                    ->placeholder('—')
                    ->url(fn (User $record) => $record->channel?->siteUrl(), shouldOpenInNewTab: true),
                TextColumn::make('ban_status')
                    ->label('Durum')
                    ->badge()
                    ->state(fn (User $record) => match (true) {
                        ! $record->activeBan => 'Aktif',
                        $record->activeBan->expires_at === null => 'Süresiz yasaklı',
                        default => 'Yasaklı',
                    })
                    ->color(fn (string $state) => $state === 'Aktif' ? 'success' : 'danger')
                    ->description(fn (User $record) => $record->activeBan
                        ? collect([
                            $record->activeBan->expires_at ? $record->activeBan->expires_at->diffForHumans().' kalkacak' : null,
                            $record->activeBan->reason,
                        ])->filter()->implode(' · ')
                        : null)
                    ->tooltip(fn (User $record) => $record->activeBan?->banned_by ? "Yasaklayan: {$record->activeBan->banned_by}" : null),
                TextColumn::make('created_at')
                    ->label('Kayıt')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('banned')
                    ->label('Yasaklılar')
                    ->trueLabel('Yalnızca yasaklılar')
                    ->falseLabel('Yasaklı olmayanlar')
                    ->queries(
                        true: fn (Builder $query) => $query->banned(),
                        false: fn (Builder $query) => $query->whereNotIn('id', User::query()->banned()->select('id')),
                    ),
            ])
            ->recordActions([
                BanUserAction::make('ban', fn (User $record) => $record),
                BanUserAction::unban('unban', fn (User $record) => $record),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
