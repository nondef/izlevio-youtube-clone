<?php

use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Channel\{ChannelPageController, ReplyController};
use App\Http\Controllers\ChannelDashboard\{AvatarColorChange,
    ChannelPhotoDelete,
    HomeController,
    SettingController,
    SubscriptionController,
    UploadController,
    UploadSessionController,
    VideoController as DashboardVideoController,
    VideoPublishedController
};
use App\Http\Controllers\ChannelsController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\OtherBrowserLogoutController;
use App\Http\Controllers\VideoViewController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\WatchHistoryController;

Route::get('/', \App\Http\Controllers\HomeController::class)->name('home');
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
Route::get('media/videos/{video}/{path}', \App\Http\Controllers\VideoMediaController::class)
    ->where('path', 'hls/.+')
    ->name('video.media');
// Başka sitelere yerleştirilen oynatıcı (?start=90, ?autoplay=1)
Route::get('embed/{video}', \App\Http\Controllers\EmbedController::class)->name('embed');
Route::get('channels', ChannelsController::class)->name('channels');
Route::get('comments/{comment}/replies', ReplyController::class)->name('replies.show');
Route::get('videos/{video}/comments', [CommentController::class, 'index'])->name('comments.index');
Route::get('search', SearchController::class)->name('search')->middleware('throttle:search');
Route::get('results', \App\Http\Controllers\SearchResultsController::class)->name('search.results')->middleware('throttle:search');
// Herkese açık listeler misafire de açılır; gizliyse yalnızca sahibi görür (PlaylistPolicy::view)
Route::get('playlist/{playlist}', [\App\Http\Controllers\PlaylistsController::class, 'show'])->whereUlid('playlist')->name('playlist.show');

/** AUTH ROUTES **/
Route::middleware('auth')->group(function () {

    Route::prefix('feed')
        ->name('feed.')
        ->group(function () {
           Route::get('history', [\App\Http\Controllers\HistoryController::class, 'index'])->name('history.index');
           Route::delete('history', [\App\Http\Controllers\HistoryController::class, 'clear'])->name('history.clear');
           Route::delete('history/{watchHistory}', [\App\Http\Controllers\HistoryController::class, 'destroy'])->name('history.destroy');

           Route::get('subscriptions', \App\Http\Controllers\SubscriptionFeedController::class)->name('subscriptions.index');
           Route::get('you', \App\Http\Controllers\YouController::class)->name('you.index');
           Route::get('playlists', [\App\Http\Controllers\PlaylistsController::class, 'index'])->name('playlists.index');
           Route::get('downloads', [\App\Http\Controllers\DownloadsController::class, 'index'])->name('downloads.index');
           Route::post('downloads/check', [\App\Http\Controllers\DownloadsController::class, 'check'])->name('downloads.check');
        });

    Route::prefix('playlist')
        ->name('playlist.')
        ->group(function () {
           Route::get('watch-later', [\App\Http\Controllers\WatchLaterController::class, 'index'])->name('watchLater.index');
           Route::delete('watch-later/watched', [\App\Http\Controllers\WatchLaterController::class, 'clearWatched'])->name('watchLater.clearWatched');
           Route::put('watch-later/{video}', [\App\Http\Controllers\WatchLaterController::class, 'store'])->middleware('throttle:interactions')->name('watchLater.store');
           Route::delete('watch-later/{video}', [\App\Http\Controllers\WatchLaterController::class, 'destroy'])->middleware('throttle:interactions')->name('watchLater.destroy');
           Route::get('videos-like', [\App\Http\Controllers\VideosLikeController::class, 'index'])->name('videos.like.index');
           Route::delete('videos-like/{video}', [\App\Http\Controllers\VideosLikeController::class, 'destroy'])->name('videos.like.destroy');

           // Kullanıcının oluşturduğu listeler (yukarıdaki sabit adreslerle karışmasın diye yalnızca ULID)
           Route::get('for-video/{video}', [\App\Http\Controllers\PlaylistVideoController::class, 'index'])->name('forVideo');
           Route::post('/', [\App\Http\Controllers\PlaylistsController::class, 'store'])->middleware('throttle:interactions')->name('store');
           Route::patch('{playlist}', [\App\Http\Controllers\PlaylistsController::class, 'update'])->whereUlid('playlist')->name('update');
           Route::delete('{playlist}', [\App\Http\Controllers\PlaylistsController::class, 'destroy'])->whereUlid('playlist')->name('destroy');
           Route::put('{playlist}/videos/{video}', [\App\Http\Controllers\PlaylistVideoController::class, 'store'])->whereUlid('playlist')->middleware('throttle:interactions')->name('items.store');
           Route::delete('{playlist}/videos/{video}', [\App\Http\Controllers\PlaylistVideoController::class, 'destroy'])->whereUlid('playlist')->middleware('throttle:interactions')->name('items.destroy');
        });

    Route::prefix('settings')
        ->name('settings.')
        ->group(function () {
        Route::get('/', \App\Http\Controllers\SettingController::class)->name('index');
        Route::delete('other-browser-sessions', OtherBrowserLogoutController::class)->middleware('throttle:account-delete')->name('other-browser-sessions.destroy');
        Route::put('privacy', \App\Http\Controllers\PrivacySettingController::class)->name('privacy.update');
        Route::put('notifications', \App\Http\Controllers\NotificationSettingController::class)->name('notifications.update');
        // Parola denemeleri sınırlı
        Route::delete('account', \App\Http\Controllers\DeleteAccountController::class)->middleware('throttle:account-delete')->name('account.destroy');
    });

    Route::prefix('channel-dashboard')
        ->name('channel-dashboard.')
        ->group(function () {
        // Kanal stüdyosu: yalnızca kanal sahibi erişebilir
        Route::prefix('{channel}')
            ->middleware('can:manage,channel')
            ->group(function () {
            Route::get('/', HomeController::class)->name('index');
            Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
            Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
            Route::put('avatar-color', AvatarColorChange::class)->name('avatar-color-change');
            Route::delete('photo', ChannelPhotoDelete::class)->name('channel-photo-delete');
            Route::get('subscribers', [SubscriptionController::class, 'index'])->name('subscriptions.index');
            Route::get('comments', [\App\Http\Controllers\ChannelDashboard\CommentController::class, 'index'])->name('comments.index');
            Route::get('playlists', [\App\Http\Controllers\ChannelDashboard\PlaylistController::class, 'index'])->name('playlists.index');
            Route::get('videos', [DashboardVideoController::class, 'index'])->name('videos.index');
            Route::delete('videos', [DashboardVideoController::class, 'destroy'])->name('videos.destroy');
            Route::get('upload', [UploadController::class, 'index'])->name('video.upload.index');
            Route::post('upload', [UploadSessionController::class, 'store'])->name('video.upload.store')->middleware('throttle:uploads');
            Route::get('upload/active', [UploadController::class, 'active'])->name('video.upload.active');
        });

        // Süren yükleme: yalnızca yüklemeyi başlatan kullanıcı (controller'da denetlenir)
        Route::prefix('uploads/{upload}')
            ->controller(UploadSessionController::class)
            ->group(function () {
            Route::get('/', 'session')->name('video.upload.session');
            Route::delete('/', 'cancel')->name('video.upload.cancel');
            // direct: parçalar doğrudan depolamaya
            Route::post('parts', 'part')->name('video.upload.part')->middleware('throttle:upload-chunks');
            Route::post('complete', 'complete')->name('video.upload.complete');
            // proxy: parçalar Laravel'e (depolama servisi olmadan)
            Route::patch('/', 'chunk')->name('video.upload.chunk')->middleware('throttle:upload-chunks');
        });

        // Tek bir videoya ait işlemler: yalnızca videonun kanal sahibi
        Route::prefix('video/{video}')
            ->middleware('can:manage,video')
            ->group(function () {
            Route::get('edit', [DashboardVideoController::class, 'edit'])->name('videos.edit');
            Route::get('analytics', \App\Http\Controllers\ChannelDashboard\VideoAnalyticsController::class)->name('videos.analytics');
            Route::put('/', [DashboardVideoController::class, 'update'])->name('videos.update');
            Route::patch('visibility', VideoPublishedController::class)->name('video.published');
            Route::get('status', [UploadController::class, 'show'])->name('video.upload.show');
            Route::post('transcode', [UploadController::class, 'retry'])->name('video.transcode.retry')->middleware('throttle:transcode-retry');
        });
    });

    // Üst bardaki zil
    Route::controller(\App\Http\Controllers\NotificationController::class)
        ->prefix('notifications')
        ->name('notifications.')
        ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('read-all', 'readAll')->name('read-all');
        Route::post('{notification}/read', 'read')->whereUuid('notification')->name('read');
        Route::delete('{notification}', 'destroy')->whereUuid('notification')->name('destroy');
    });

    Route::controller(\App\Http\Controllers\SubscriptionController::class)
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
    Route::post('reports', [\App\Http\Controllers\ReportController::class, 'store'])->middleware('throttle:reports')->name('reports.store');

    Route::post('votes/{entityId}/{type}', [VoteController::class, 'store'])
        ->whereIn('type', ['up', 'down'])
        ->middleware('throttle:interactions')
        ->name('votes.store');
    Route::put('videos/{video}/watch', WatchHistoryController::class)->middleware('throttle:watch')->name('watch.history.update');
    // Sayfadan çıkarken keepalive ile de gönderildiği için POST
    Route::post('videos/{video}/progress', \App\Http\Controllers\WatchProgressController::class)->middleware('throttle:watch-progress')->name('watch.progress');
});
