<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrowseController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\ChannelSettingsController;
use App\Http\Controllers\CodeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchHistoryController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\WatchActionController;
use Illuminate\Support\Facades\Route;

Route::view('/terms', 'terms')->name('terms');
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/downloads/offline', 'offline')->name('downloads.offline');
Route::get('/verify-otp', [AuthController::class, 'notice'])->name('verification.notice');
Route::post('/verify-otp', [AuthController::class, 'verify'])->middleware('throttle:10,1,otp-verify')->name('otp.verify');
Route::post('/otp/resend', [AuthController::class, 'resend'])->middleware('throttle:6,1,otp-resend')->name('otp.resend');
Route::redirect('/verify-email', '/verify-otp');
Route::redirect('/resend-confirmation', '/verify-otp');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'form'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/otp/login', [AuthController::class, 'passwordless'])->middleware('throttle:6,1,otp-login')->name('otp.login');
    Route::view('/register', 'auth.register')->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::redirect('/signup', '/register');
    Route::view('/forgot-password', 'auth.forgot')->name('password.request');
    Route::post('/forgot-password', [CodeController::class, 'forgot'])->middleware('throttle:5,1,reset')->name('password.email');
    Route::post('/forgot-password/confirm', [CodeController::class, 'confirm'])->middleware('throttle:6,1,confirm')->name('password.confirm');
    Route::post('/forgot-password/reset', [CodeController::class, 'reset'])->middleware('throttle:6,1,password')->name('password.reset');
    Route::post('/forgot-password/restart', [CodeController::class, 'restart'])->name('password.restart');
});

Route::middleware('auth')->group(function () {
    Route::get('/', [BrowseController::class, 'index'])->name('home');
    Route::get('/search', [BrowseController::class, 'index'])->name('search');
    Route::get('/playlists/{playlist}', [BrowseController::class, 'playlist'])->whereNumber('playlist')->name('playlists.show');
    Route::get('/channel/{handle}', [ChannelController::class, 'show'])->name('channel.show');
    Route::get('/watch/{video:public_id}', [VideoController::class, 'watch'])->name('watch');
    Route::post('/watch/{video:public_id}/play', [VideoController::class, 'play'])->middleware('throttle:60,1,play')->name('play');
    Route::post('/watch/{video:public_id}/progress', [VideoController::class, 'progress'])->middleware('throttle:60,1,progress')->name('progress');
    Route::get('/video-media/{video:public_id}/{kind}', [VideoController::class, 'media'])
        ->whereIn('kind', ['thumbnail', 'video'])->name('media');
    Route::get('/channel-image/{handle}/{kind}', [ChannelController::class, 'image'])
        ->whereIn('kind', ['avatar', 'banner'])->name('channel.image');

    Route::view('/downloads', 'downloads')->name('downloads');
    Route::get('/downloads/status', [BrowseController::class, 'downloadStatus'])->name('downloads.status');
    Route::match(['post', 'delete'], '/search/history', SearchHistoryController::class)
        ->middleware('throttle:60,1,search-history')->name('search.history');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:8,1,profile')->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->middleware('throttle:5,1,change')->name('profile.password');
    Route::middleware('throttle:6,1,factor')->group(function () {
        Route::post('/profile/two-factor', [ProfileController::class, 'setup'])->name('factor.setup');
        Route::put('/profile/two-factor', [ProfileController::class, 'enable'])->name('factor.enable');
        Route::delete('/profile/two-factor', [ProfileController::class, 'disable'])->name('factor.disable');
    });
    Route::get('/upload', [VideoController::class, 'create'])->middleware('verified')->name('upload');
    Route::post('/upload', [VideoController::class, 'store'])->middleware('throttle:15,1,upload')->middleware('verified')->name('upload.store');
    Route::get('/playlists', [WatchActionController::class, 'library'])->name('playlists');
    Route::prefix('watch/{video:public_id}')->middleware('can:view,video')->group(function () {
        Route::match(['put', 'delete'], '/reaction', [WatchActionController::class, 'reaction'])->middleware('verified')->name('watch.reaction');
        Route::post('/playlists', [WatchActionController::class, 'playlist'])->name('watch.playlists');
        Route::post('/comments', [WatchActionController::class, 'comment'])->middleware('throttle:15,1,comment')->middleware('verified')->name('watch.comment');
        Route::delete('/comments/{comment}', [WatchActionController::class, 'destroyComment'])->middleware('verified')->name('watch.comment.destroy');
    });
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/subscriptions', [BrowseController::class, 'subscriptions'])->name('subscriptions');
    Route::get('/history', [BrowseController::class, 'history'])->name('history');
    Route::delete('/history', [BrowseController::class, 'clearHistory'])->name('history.clear');
    Route::get('/liked', [BrowseController::class, 'liked'])->name('liked');
    Route::get('/notifications', [BrowseController::class, 'notifications'])->name('notifications');
    Route::patch('/notifications', [BrowseController::class, 'markRead'])->name('notifications.read');
    Route::put('/channel/{handle}/subscribe', [SubscriptionController::class, 'store'])->middleware('verified')->name('subscribe');
    Route::delete('/channel/{handle}/subscribe', [SubscriptionController::class, 'destroy'])->middleware('verified')->name('unsubscribe');
    Route::get('/settings/channel', [ChannelSettingsController::class, 'edit'])->name('settings.channel');
    Route::get('/channels', [ChannelSettingsController::class, 'index'])->name('channels.index');
    Route::view('/channels/create', 'channels.create')->name('channels.create');
    Route::post('/channels', [ChannelSettingsController::class, 'store'])->name('channels.store');
    Route::patch('/settings/channel', [ChannelSettingsController::class, 'update'])->name('settings.update');
    Route::put('/settings/channel/active', [ChannelSettingsController::class, 'select'])->name('settings.select');

    Route::get('/studio', [StudioController::class, 'index'])->name('studio');
    Route::get('/studio/analytics', [StudioController::class, 'analytics'])->name('studio.analytics');
    Route::get('/studio/videos', [StudioController::class, 'videos'])->name('studio.videos');
    Route::prefix('studio/videos/{video}')->name('studio.videos.')->group(function () {
        Route::get('/', [VideoController::class, 'details'])->can('update', 'video')->name('show');
        Route::get('/edit', [StudioController::class, 'edit'])->can('update', 'video')->name('edit');
        Route::patch('/', [StudioController::class, 'update'])->can('update', 'video')->name('update');
        Route::delete('/', [StudioController::class, 'destroy'])->can('delete', 'video')->name('destroy');
    });
});
