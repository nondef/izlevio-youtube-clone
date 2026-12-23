<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Enums\AuditAction;
use App\Filament\Resources\ActivityLogs\Pages\ManageActivityLogs;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Yöneticilerin işlem geçmişi. Salt okunur: kayıt eklenmez, düzenlenmez, silinmez.
 */
class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function getNavigationGroup(): string|UnitEnum|null

    {

        return __('Sistem');

    }

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string

    {

        return __('işlem');

    }

    public static function getPluralModelLabel(): string

    {

        return __('İşlem geçmişi');

    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** "Ayrıntı" penceresi */
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('created_at')->label(__('Zaman'))->dateTime('d.m.Y H:i:s'),
                TextEntry::make('action')->label(__('İşlem'))->badge(),
                TextEntry::make('admin_email')->label(__('Yönetici'))->placeholder('—'),
                TextEntry::make('ip')->label(__('IP'))->placeholder('—'),
                TextEntry::make('subject_label')
                    ->label(__('Konu'))
                    ->placeholder('—')
                    ->url(fn (ActivityLog $record) => $record->subject_url, shouldOpenInNewTab: true)
                    ->columnSpanFull(),
                KeyValueEntry::make('properties')
                    ->label(__('Ayrıntılar'))
                    ->keyLabel(__('Alan'))
                    ->valueLabel(__('Değer'))
                    // İç içe değerler (ör. kelime değişiklikleri) tek satıra yazılır
                    ->state(fn (ActivityLog $record) => collect($record->properties ?? [])
                        ->map(fn ($value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value)
                        ->all())
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Zaman'))
                    ->since()
                    ->dateTimeTooltip('d.m.Y H:i:s')
                    ->sortable(),
                TextColumn::make('admin_email')
                    ->label(__('Yönetici'))
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('action')
                    ->label(__('İşlem'))
                    ->badge(),
                TextColumn::make('subject_label')
                    ->label(__('Konu'))
                    ->placeholder('—')
                    ->description(fn (ActivityLog $record) => $record->summary())
                    ->url(fn (ActivityLog $record) => $record->subject_url, shouldOpenInNewTab: true)
                    ->limit(80)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('ip')
                    ->label(__('IP'))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label(__('İşlem'))
                    ->options(AuditAction::class)
                    ->multiple(),
                SelectFilter::make('admin_email')
                    ->label(__('Yönetici'))
                    ->options(fn () => ActivityLog::query()
                        ->whereNotNull('user_id')
                        ->distinct()
                        ->orderBy('admin_email')
                        ->pluck('admin_email', 'admin_email')
                        ->all()),
                Filter::make('created_at')
                    ->label(__('Tarih aralığı'))
                    ->schema([
                        DatePicker::make('from')->label(__('Başlangıç')),
                        DatePicker::make('until')->label(__('Bitiş')),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make()->label(__('Ayrıntı'))->icon(Heroicon::OutlinedEye),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageActivityLogs::route('/'),
        ];
    }
}
