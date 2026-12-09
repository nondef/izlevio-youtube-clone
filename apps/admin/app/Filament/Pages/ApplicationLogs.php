<?php

namespace App\Filament\Pages;

use App\Support\LogReader;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Sitenin ve panelin Laravel logları (storage/logs). Salt okunur; bkz. App\Support\LogReader.
 */
class ApplicationLogs extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Uygulama logları';

    protected static ?string $slug = 'logs';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, ?string $search, int $page, int $recordsPerPage): LengthAwarePaginator {
                $entries = LogReader::entries($filters['source']['value'] ?? 'web')
                    ->when(filled($levels = $filters['level']['values'] ?? []), fn ($entries) => $entries->whereIn('level', $levels))
                    ->when(filled($env = $filters['env']['value'] ?? null), fn ($entries) => $entries->where('env', $env))
                    ->when(filled($search), fn ($entries) => $entries->filter(
                        fn (array $entry) => Str::contains($entry['details'], $search, ignoreCase: true),
                    ));

                return new LengthAwarePaginator(
                    $entries->forPage($page, $recordsPerPage)->all(),
                    $entries->count(),
                    $recordsPerPage,
                    $page,
                );
            })
            ->searchable()
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('Kayıt yok')
            ->emptyStateDescription('Seçilen kaynakta bu filtrelere uyan log kaydı bulunamadı.')
            ->columns([
                TextColumn::make('time')
                    ->label('Zaman')
                    ->dateTime('d.m.Y H:i:s')
                    ->description(fn (array $record) => $record['file']),
                TextColumn::make('level')
                    ->label('Seviye')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => strtoupper($state))
                    ->color(fn (string $state) => match ($state) {
                        'emergency', 'alert', 'critical', 'error' => 'danger',
                        'warning' => 'warning',
                        'notice', 'info' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('env')
                    ->label('Ortam')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('message')
                    ->label('Mesaj')
                    ->wrap()
                    ->fontFamily('mono')
                    ->size('sm'),
            ])
            ->filters([
                SelectFilter::make('source')
                    ->label('Kaynak')
                    ->options(collect(LogReader::sources())->map(fn (array $source) => $source['label'])->all())
                    ->default('web')
                    ->selectablePlaceholder(false),
                SelectFilter::make('level')
                    ->label('Seviye')
                    ->multiple()
                    ->options(collect(LogReader::LEVELS)->mapWithKeys(fn (string $level) => [$level => strtoupper($level)])->all()),
                SelectFilter::make('env')
                    ->label('Ortam')
                    ->options(['local' => 'local', 'production' => 'production', 'testing' => 'testing']),
            ])
            ->recordActions([
                Action::make('details')
                    ->label('Ayrıntı')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (array $record) => strtoupper($record['level']).' · '.$record['time'])
                    ->modalWidth('7xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Kapat')
                    ->modalContent(fn (array $record) => new HtmlString(
                        '<pre style="white-space: pre-wrap; word-break: break-word; font-size: 12px; max-height: 70vh; overflow: auto;">'
                        .e($record['details']).'</pre>'
                    )),
            ]);
    }
}
