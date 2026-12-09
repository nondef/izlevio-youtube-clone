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

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'işlem';

    protected static ?string $pluralModelLabel = 'İşlem geçmişi';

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
                TextEntry::make('created_at')->label('Zaman')->dateTime('d.m.Y H:i:s'),
                TextEntry::make('action')->label('İşlem')->badge(),
                TextEntry::make('admin_email')->label('Yönetici')->placeholder('—'),
                TextEntry::make('ip')->label('IP')->placeholder('—'),
                TextEntry::make('subject_label')
                    ->label('Konu')
                    ->placeholder('—')
                    ->url(fn (ActivityLog $record) => $record->subject_url, shouldOpenInNewTab: true)
                    ->columnSpanFull(),
                KeyValueEntry::make('properties')
                    ->label('Ayrıntılar')
                    ->keyLabel('Alan')
                    ->valueLabel('Değer')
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
                    ->label('Zaman')
                    ->since()
                    ->dateTimeTooltip('d.m.Y H:i:s')
                    ->sortable(),
                TextColumn::make('admin_email')
                    ->label('Yönetici')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('action')
                    ->label('İşlem')
                    ->badge(),
                TextColumn::make('subject_label')
                    ->label('Konu')
                    ->placeholder('—')
                    ->description(fn (ActivityLog $record) => $record->summary())
                    ->url(fn (ActivityLog $record) => $record->subject_url, shouldOpenInNewTab: true)
                    ->limit(80)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('ip')
                    ->label('IP')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('İşlem')
                    ->options(AuditAction::class)
                    ->multiple(),
                SelectFilter::make('admin_email')
                    ->label('Yönetici')
                    ->options(fn () => ActivityLog::query()
                        ->whereNotNull('user_id')
                        ->distinct()
                        ->orderBy('admin_email')
                        ->pluck('admin_email', 'admin_email')
                        ->all()),
                Filter::make('created_at')
                    ->label('Tarih aralığı')
                    ->schema([
                        DatePicker::make('from')->label('Başlangıç'),
                        DatePicker::make('until')->label('Bitiş'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make()->label('Ayrıntı')->icon(Heroicon::OutlinedEye),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageActivityLogs::route('/'),
        ];
    }
}
