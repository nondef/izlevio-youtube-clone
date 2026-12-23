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

    public static function getNavigationGroup(): string|UnitEnum|null

    {

        return __('Moderasyon');

    }

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string

    {

        return __('kullanıcı');

    }

    public static function getPluralModelLabel(): string

    {

        return __('Kullanıcılar');

    }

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
                    ->label(__('Ad'))
                    ->searchable(),
                TextColumn::make('email')
                    ->label(__('E-posta'))
                    ->searchable()
                    ->copyable(),
                TextColumn::make('channel.name')
                    ->label(__('Kanal'))
                    ->placeholder('—')
                    ->url(fn (User $record) => $record->channel?->siteUrl(), shouldOpenInNewTab: true),
                TextColumn::make('ban_status')
                    ->label(__('Durum'))
                    ->badge()
                    ->state(fn (User $record) => match (true) {
                        ! $record->activeBan => 'Aktif',
                        $record->activeBan->expires_at === null => 'Süresiz yasaklı',
                        default => 'Yasaklı',
                    })
                    ->formatStateUsing(fn (string $state) => __($state))
                    ->color(fn (string $state) => $state === 'Aktif' ? 'success' : 'danger')
                    ->description(fn (User $record) => $record->activeBan
                        ? collect([
                            $record->activeBan->expires_at ? __(':time kalkacak', ['time' => $record->activeBan->expires_at->diffForHumans()]) : null,
                            $record->activeBan->reason,
                        ])->filter()->implode(' · ')
                        : null)
                    ->tooltip(fn (User $record) => $record->activeBan?->banned_by ? __('Yasaklayan: :admin', ['admin' => $record->activeBan->banned_by]) : null),
                TextColumn::make('created_at')
                    ->label(__('Kayıt'))
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('banned')
                    ->label(__('Yasaklılar'))
                    ->trueLabel(__('Yalnızca yasaklılar'))
                    ->falseLabel(__('Yasaklı olmayanlar'))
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
