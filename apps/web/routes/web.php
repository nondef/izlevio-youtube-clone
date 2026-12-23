<?php

use App\Http\Controllers\Channel\ChannelPageController;
use App\Http\Controllers\ChannelsController;
use App\Http\Controllers\Comment\CommentController;
use App\Http\Controllers\Comment\ReplyController;
use App\Http\Controllers\Feed\DownloadsController;
use App\Http\Controllers\Feed\HistoryController;
use App\Http\Controllers\Feed\SubscriptionFeedController;
use App\Http\Controllers\Feed\YouController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Interaction\NotificationController;
use App\Http\Controllers\Interaction\ReportController;
use App\Http\Controllers\Interaction\SubscriptionController;
use App\Http\Controllers\Interaction\VoteController;
use App\Http\Controllers\Playlist\PlaylistsController;
use App\Http\Controllers\Playlist\PlaylistVideoController;
use App\Http\Controllers\Playlist\VideosLikeController;
use App\Http\Controllers\Playlist\WatchLaterController;
use App\Http\Controllers\Search\SearchController;
use App\Http\Controllers\Search\SearchResultsController;
use App\Http\Controllers\Settings\DeleteAccountController;
use App\Http\Controllers\Settings\LocaleController;
use App\Http\Controllers\Settings\NotificationSettingController;
use App\Http\Controllers\Settings\OtherBrowserLogoutController;
use App\Http\Controllers\Settings\PrivacySettingController;
use App\Http\Controllers\Settings\SettingController;
use App\Http\Controllers\Video\EmbedController;
use App\Http\Controllers\Video\VideoMediaController;
use App\Http\Controllers\Video\VideoViewController;
use App\Http\Controllers\Video\WatchHistoryController;
use App\Http\Controllers\Video\WatchProgressController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::name('channel.')
    ->prefix('@{identifier:identifier}')
    ->where(['identifier' => '[A-Za-z0-9\-\_]+'])
    ->controller(ChannelPageController::class)
    ->group(function () {
        Route::get('/', 'home')->name('home');
        Route::get('videos', 'videos')->name('videos');
        Route::get('playlists', 'playlists')->name('playlists');
        Route::get('about', 'about')->name('about');
    });
Route::get('/view', VideoViewController::class)->name('view');
// Videonun HLS dosyaları: her istekte görme izni denetlenir (gizli / kaldırılmış videoda 404)
Route::get('media/videos/{video}/{path}', VideoMediaController::class)
    ->where('path', 'hls/.+')
    ->name('video.media');
// Başka sitelere yerleştirilen oynatıcı (?start=90, ?autoplay=1)
Route::get('embed/{video}', EmbedController::class)->name('embed');
Route::get('channels', ChannelsController::class)->name('channels');
Route::get('comments/{comment}/replies', ReplyController::class)->name('replies.show');
Route::get('videos/{video}/comments', [CommentController::class, 'index'])->name('comments.index');
Route::get('search', SearchController::class)->name('search')->middleware('throttle:search');
Route::get('results', SearchResultsController::class)->name('search.results')->middleware('throttle:search');
// Herkese açık listeler misafire de açılır; gizliyse yalnızca sahibi görür (PlaylistPolicy::view)
Route::get('playlist/{playlist}', [PlaylistsController::class, 'show'])->whereUlid('playlist')->name('playlist.show');
// Arayüz dili (misafirde çereze, giriş yapanda hesaba yazılır)
Route::put('locale', LocaleController::class)->name('locale.update');

/** AUTH ROUTES **/
Route::middleware('auth')->group(function () {

    Route::prefix('feed')
        ->name('feed.')
        ->group(function () {
            Route::get('history', [HistoryController::class, 'index'])->name('history.index');
            Route::delete('history', [HistoryController::class, 'clear'])->name('history.clear');
            Route::delete('history/{watchHistory}', [HistoryController::class, 'destroy'])->name('history.destroy');

            Route::get('subscriptions', SubscriptionFeedController::class)->name('subscriptions.index');
            Route::get('you', YouController::class)->name('you.index');
            Route::get('playlists', [PlaylistsController::class, 'index'])->name('playlists.index');
            Route::get('downloads', [DownloadsController::class, 'index'])->name('downloads.index');
            Route::post('downloads/check', [DownloadsController::class, 'check'])->name('downloads.check');
        });

    Route::prefix('playlist')
        ->name('playlist.')
        ->group(function () {
            Route::get('watch-later', [WatchLaterController::class, 'index'])->name('watchLater.index');
            Route::delete('watch-later/watched', [WatchLaterController::class, 'clearWatched'])->name('watchLater.clearWatched');
            Route::put('watch-later/{video}', [WatchLaterController::class, 'store'])->middleware('throttle:interactions')->name('watchLater.store');
            Route::delete('watch-later/{video}', [WatchLaterController::class, 'destroy'])->middleware('throttle:interactions')->name('watchLater.destroy');
            Route::get('videos-like', [VideosLikeController::class, 'index'])->name('videos.like.index');
            Route::delete('videos-like/{video}', [VideosLikeController::class, 'destroy'])->name('videos.like.destroy');

            // Kullanıcının oluşturduğu listeler (yukarıdaki sabit adreslerle karışmasın diye yalnızca ULID)
            Route::get('for-video/{video}', [PlaylistVideoController::class, 'index'])->name('forVideo');
            Route::post('/', [PlaylistsController::class, 'store'])->middleware('throttle:interactions')->name('store');
            Route::patch('{playlist}', [PlaylistsController::class, 'update'])->whereUlid('playlist')->name('update');
            Route::delete('{playlist}', [PlaylistsController::class, 'destroy'])->whereUlid('playlist')->name('destroy');
            Route::put('{playlist}/videos/{video}', [PlaylistVideoController::class, 'store'])->whereUlid('playlist')->middleware('throttle:interactions')->name('items.store');
            Route::delete('{playlist}/videos/{video}', [PlaylistVideoController::class, 'destroy'])->whereUlid('playlist')->middleware('throttle:interactions')->name('items.destroy');
        });

    Route::prefix('settings')
        ->name('settings.')
        ->group(function () {
            Route::get('/', SettingController::class)->name('index');
            Route::delete('other-browser-sessions', OtherBrowserLogoutController::class)->middleware('throttle:account-delete')->name('other-browser-sessions.destroy');
            Route::put('privacy', PrivacySettingController::class)->name('privacy.update');
            Route::put('notifications', NotificationSettingController::class)->name('notifications.update');
            // Parola denemeleri sınırlı
            Route::delete('account', DeleteAccountController::class)->middleware('throttle:account-delete')->name('account.destroy');
        });

    // Kanal stüdyosu
    require __DIR__.'/channel-dashboard.php';

    // Üst bardaki zil
    Route::controller(NotificationController::class)
        ->prefix('notifications')
        ->name('notifications.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('read-all', 'readAll')->name('read-all');
            Route::post('{notification}/read', 'read')->whereUuid('notification')->name('read');
            Route::delete('{notification}', 'destroy')->whereUuid('notification')->name('destroy');
        });

    Route::controller(SubscriptionController::class)
        ->name('subscription.')
        ->middleware('throttle:subscriptions')
        ->group(function () {
            Route::post('channels/{channel}/subscriptions', 'store')->name('store');
            Route::delete('channels/{channel}/subscriptions/{subscription}', 'destroy')->name('destroy');
        });

    Route::controller(CommentController::class)
        ->name('comments.')
        ->group(function () {
            Route::post('videos/{video}/comments', 'store')->name('store')->middleware('throttle:comments');
            Route::patch('videos/{comment}/edit', 'update')->name('update');
            Route::delete('videos/{comment}/destroy', 'destroy')->name('destroy');
            Route::put('comments/{comment}/pin', 'pin')->middleware('throttle:interactions')->name('pin');
            Route::put('comments/{comment}/heart', 'heart')->middleware('throttle:interactions')->name('heart');
        });

    // Video ve yorum şikayeti (ayrı yönetim panelinde Moderasyon → Şikayetler)
    Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:reports')->name('reports.store');

    Route::post('votes/{entityId}/{type}', [VoteController::class, 'store'])
        ->whereIn('type', ['up', 'down'])
        ->middleware('throttle:interactions')
        ->name('votes.store');
    Route::put('videos/{video}/watch', WatchHistoryController::class)->middleware('throttle:watch')->name('watch.history.update');
    // Sayfadan çıkarken keepalive ile de gönderildiği için POST
    Route::post('videos/{video}/progress', WatchProgressController::class)->middleware('throttle:watch-progress')->name('watch.progress');
});
