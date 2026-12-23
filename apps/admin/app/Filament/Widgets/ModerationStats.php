<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\BannedWords\BannedWordResource;
use App\Filament\Resources\Reports\ReportResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Videos\VideoResource;
use App\Models\Site\BannedWord;
use App\Models\Site\Report;
use App\Models\Site\User;
use App\Models\Site\Video;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Ana sayfadaki özet: bekleyen iş ve moderasyon durumu */
class ModerationStats extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected function getStats(): array
    {
        $pending = Report::pending()->count();

        return [
            Stat::make(__('Bekleyen şikayet'), $pending)
                ->description($pending ? __('İncelenmeyi bekliyor') : __('Hepsi incelendi'))
                ->descriptionIcon(Heroicon::OutlinedFlag)
                ->color($pending ? 'warning' : 'success')
                ->url(ReportResource::getUrl()),
            Stat::make(__('Son 7 günde şikayet'), Report::where('created_at', '>=', now()->subWeek())->count())
                ->url(ReportResource::getUrl()),
            Stat::make(__('Kaldırılan video'), Video::blocked()->count())
                ->url(VideoResource::getUrl()),
            Stat::make(__('Yasaklı kullanıcı'), User::banned()->count())
                ->url(UserResource::getUrl()),
            Stat::make(__('Yasaklı kelime'), BannedWord::count())
                ->url(BannedWordResource::getUrl()),
        ];
    }
}
