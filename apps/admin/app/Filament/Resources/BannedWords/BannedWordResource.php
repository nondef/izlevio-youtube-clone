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

    protected static string|UnitEnum|null $navigationGroup = 'Moderasyon';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'yasaklı kelime';

    protected static ?string $pluralModelLabel = 'Yasaklı kelimeler';

    protected static ?string $recordTitleAttribute = 'word';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('word')
                    ->label('Kelime ya da ifade')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->helperText('Bütün kelime olarak eşleşir; sonuna * eklenirse ekli halleri de: "aptal*" → aptalsın, aptallar. Kaçış yazımları da yakalanır: a.p.t.a.l, @ptal, aaaptal, a p t a l; Türkçe harfli kelime ASCII yazımını da kapsar ("şerefsiz" → serefsiz).'),
                Select::make('action')
                    ->label('Eylem')
                    ->options(BannedWordAction::class)
                    ->default(BannedWordAction::Mask)
                    ->required()
                    ->helperText('Engelle: yorum, video ya da kanal bilgisi kaydedilmez. Yıldızla: kaydedilir, kelime *** olarak görünür. Yeni içerikte hemen geçerli olur; eski yorum ve videolar birkaç dakika içinde taranıp yıldızlanır (Engelle kelimeleri de).'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('word')
            ->columns([
                TextColumn::make('word')
                    ->label('Kelime')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('action')
                    ->label('Eylem')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Eklenme')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('Eylem')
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
