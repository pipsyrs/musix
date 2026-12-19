<?php

use App\Http\Controllers\DeviceController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\LyricsController;
use App\Http\Controllers\PlayController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\VerifyEmailController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Pages\ArtistShow;
use App\Livewire\Pages\Favorites;
use App\Livewire\Pages\GenreShow;
use App\Livewire\Pages\Home;
use App\Livewire\Pages\Library;
use App\Livewire\Pages\MyPlaylist;
use App\Livewire\Pages\PlaylistShow;
use App\Livewire\Pages\Profile;
use App\Livewire\Pages\Search;
use App\Livewire\Pages\TrackShow;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,20}'); // Deezer ids; our own are UUIDs
Route::pattern('genre', '[a-z0-9-]{1,40}');
Route::pattern('playlist', '[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');

Route::livewire('/', Home::class)->name('home');
Route::livewire('/search', Search::class)->name('search');
Route::livewire('/genre/{genre}', GenreShow::class)->name('genre.show');
Route::livewire('/track/{id}', TrackShow::class)->name('track.show');
Route::livewire('/artist/{id}', ArtistShow::class)->name('artist.show');
Route::livewire('/album/{id}', PlaylistShow::class)->name('album.show');
Route::livewire('/playlist/{id}', PlaylistShow::class)->name('playlist.show');

Route::middleware('throttle:play')->group(function () {
    Route::get('/play/{id}', [PlayController::class, 'show'])->name('play');
    Route::get('/play/{id}/more', [PlayController::class, 'more'])->name('play.more');
    Route::post('/play/{id}/rejected', [PlayController::class, 'reject'])->name('play.reject');
});
Route::get('/lyrics/{id}', LyricsController::class)->middleware('throttle:lyrics')->name('lyrics');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::post('/locale/{locale}', LocaleController::class)->where('locale', '[a-z]{2}')->name('locale');

Route::middleware('guest')->group(function () {
    Route::livewire('/login', Login::class)->name('login');
    Route::livewire('/register', Register::class)->name('register');
    Route::middleware('throttle:oauth')->group(function () {
        Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
    });
});

Route::middleware('auth')->group(function () {
    Route::livewire('/email/verify', VerifyEmail::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)->whereUuid('id')
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::livewire('/profile', Profile::class)->name('profile');

    // "Play on": move playback between this account's open devices.
    Route::middleware('throttle:devices')->prefix('devices')->name('devices.')->group(function () {
        Route::post('/heartbeat', [DeviceController::class, 'heartbeat'])->name('heartbeat');
        Route::post('/command', [DeviceController::class, 'command'])->name('command');
        Route::post('/leave', [DeviceController::class, 'leave'])->name('leave');
        Route::get('/{device}/session', [DeviceController::class, 'session'])->where('device', '[A-Za-z0-9-]{8,64}')->name('session');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/library', Library::class)->name('library');
    Route::livewire('/library/favorites', Favorites::class)->name('library.favorites');
    Route::livewire('/library/playlists/{playlist}', MyPlaylist::class)->name('library.playlist');

    Route::middleware('throttle:library')->group(function () {
        Route::post('/library/tracks/{id}', [LibraryController::class, 'toggle'])->name('library.toggle');
        Route::get('/library/playlists', [PlaylistController::class, 'index'])->name('playlists.index');
        Route::post('/library/playlists', [PlaylistController::class, 'store'])->name('playlists.store');
        Route::post('/library/playlists/{playlist}/tracks/{id}', [PlaylistController::class, 'add'])->name('playlists.add');
        Route::delete('/library/playlists/{playlist}/tracks/{id}', [PlaylistController::class, 'remove'])->name('playlists.remove');
    });
});
