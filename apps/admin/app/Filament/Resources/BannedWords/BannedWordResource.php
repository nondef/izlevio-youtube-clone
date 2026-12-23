<?php

namespace App\Filament\Resources\BannedWords;

use App\Enums\BannedWordAction;
use App\Filament\Resources\BannedWords\Pages\ManageBannedWords;
use App\Models\Site\BannedWord;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class BannedWordResource extends Resource
{
    protected static ?string $model = BannedWord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    public static function getNavigationGroup(): string|UnitEnum|null

    {

        return __('Moderasyon');

    }

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string

    {

        return __('yasaklı kelime');

    }

    public static function getPluralModelLabel(): string

    {

        return __('Yasaklı kelimeler');

    }

    protected static ?string $recordTitleAttribute = 'word';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('word')
                    ->label(__('Kelime ya da ifade'))
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->helperText(__('Bütün kelime olarak eşleşir; sonuna * eklenirse ekli halleri de: "aptal*" → aptalsın, aptallar. Kaçış yazımları da yakalanır: a.p.t.a.l, @ptal, aaaptal, a p t a l; Türkçe harfli kelime ASCII yazımını da kapsar ("şerefsiz" → serefsiz).')),
                Select::make('action')
                    ->label(__('Eylem'))
                    ->options(BannedWordAction::class)
                    ->default(BannedWordAction::Mask)
                    ->required()
                    ->helperText(__('Engelle: yorum, video ya da kanal bilgisi kaydedilmez. Yıldızla: kaydedilir, kelime *** olarak görünür. Yeni içerikte hemen geçerli olur; eski yorum ve videolar birkaç dakika içinde taranıp yıldızlanır (Engelle kelimeleri de).')),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('word')
            ->columns([
                TextColumn::make('word')
                    ->label(__('Kelime'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('action')
                    ->label(__('Eylem'))
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('Eklenme'))
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label(__('Eylem'))
                    ->options(BannedWordAction::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBannedWords::route('/'),
        ];
    }
}
