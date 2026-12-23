<?php

/*
 * Kanal stüdyosu. routes/web.php içinde "auth" grubunun içinden yüklenir.
 */

use App\Http\Controllers\ChannelDashboard\AvatarColorController;
use App\Http\Controllers\ChannelDashboard\ChannelPhotoController;
use App\Http\Controllers\ChannelDashboard\CommentController;
use App\Http\Controllers\ChannelDashboard\HomeController;
use App\Http\Controllers\ChannelDashboard\PlaylistController;
use App\Http\Controllers\ChannelDashboard\SettingController;
use App\Http\Controllers\ChannelDashboard\SubscriptionController;
use App\Http\Controllers\ChannelDashboard\Upload\UploadController;
use App\Http\Controllers\ChannelDashboard\Upload\UploadSessionController;
use App\Http\Controllers\ChannelDashboard\Video\VideoAnalyticsController;
use App\Http\Controllers\ChannelDashboard\Video\VideoController;
use App\Http\Controllers\ChannelDashboard\Video\VideoPublishedController;
use Illuminate\Support\Facades\Route;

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
                Route::put('avatar-color', AvatarColorController::class)->name('avatar-color-change');
                Route::delete('photo', ChannelPhotoController::class)->name('channel-photo-delete');
                Route::get('subscribers', [SubscriptionController::class, 'index'])->name('subscriptions.index');
                Route::get('comments', [CommentController::class, 'index'])->name('comments.index');
                Route::get('playlists', [PlaylistController::class, 'index'])->name('playlists.index');
                Route::get('videos', [VideoController::class, 'index'])->name('videos.index');
                Route::delete('videos', [VideoController::class, 'destroy'])->name('videos.destroy');
                Route::get('upload', [UploadController::class, 'index'])->name('video.upload.index');
                Route::post('upload', [UploadSessionController::class, 'store'])->name('video.upload.store')->middleware('throttle:uploads');
                Route::get('upload/active', [UploadController::class, 'active'])->name('video.upload.active');
            });

        // Süren yükleme: yalnızca yüklemenin açıldığı kanalın sahibi (VideoUploadPolicy)
        Route::prefix('uploads/{upload}')
            ->middleware('can:manage,upload')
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
                Route::get('edit', [VideoController::class, 'edit'])->name('videos.edit');
                Route::get('analytics', VideoAnalyticsController::class)->name('videos.analytics');
                Route::put('/', [VideoController::class, 'update'])->name('videos.update');
                Route::patch('visibility', VideoPublishedController::class)->name('video.published');
                Route::get('status', [UploadController::class, 'show'])->name('video.upload.show');
                Route::post('transcode', [UploadController::class, 'retry'])->name('video.transcode.retry')->middleware('throttle:transcode-retry');
            });
    });
