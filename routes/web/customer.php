<?php

use App\Http\Controllers\AnalyticController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MultichannelController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublishingController;
use App\Http\Controllers\ReleasesController;
use App\Http\Controllers\SettlementController;
use App\Http\Middleware\CustomerVerified;
use Illuminate\Support\Facades\Route;

// Authenticated and email verified routes
Route::middleware(['auth', 'verified'])->group(function () {

    // Any user that has profile
    Route::middleware(['can:customer'])->group(function () {
        // If user is not admin or verified customer but is a customer
        Route::get('/pending', [HomeController::class, 'pending'])->name('pending');

        // Profile
        Route::prefix('/profile')->group(function () {
            Route::get('/', [ProfileController::class, 'edit'])->name('profile');
            Route::post('resubmit', [ProfileController::class, 'resubmit'])->middleware('throttle:6,1')->name('profile.resubmit');

            // Identity document upload is standalone from the profile-update form.
            // Declared before profile/{id} and {id} constrained to numbers so PUT
            // /profile/identity is never captured by the wildcard update route.
            Route::prefix('identity')->group(function () {
                Route::put('/', [ProfileController::class, 'update_identity'])->name('profile.identity.update');
            });

            Route::put('{id}', [ProfileController::class, 'update'])->whereNumber('id')->name('profile.update');
        });

        // Web chat with the team. Open before verification: that is when account questions happen.
        Route::prefix('support')->group(function () {
            Route::get('/', [\App\Http\Controllers\SupportChatController::class, 'index'])->name('support.index');
            Route::post('/', [\App\Http\Controllers\SupportChatController::class, 'store'])->middleware('throttle:10,1,support.store')->name('support.store');
            Route::get('new', [\App\Http\Controllers\SupportChatController::class, 'create'])->name('support.create');
            Route::get('{chat}', [\App\Http\Controllers\SupportChatController::class, 'show'])->whereNumber('chat')->name('support.show');
            Route::post('{chat}', [\App\Http\Controllers\SupportChatController::class, 'store'])->whereNumber('chat')->middleware('throttle:10,1,support.send')->name('support.send');
            Route::get('{chat}/poll', [\App\Http\Controllers\SupportChatController::class, 'poll'])->whereNumber('chat')->middleware('throttle:30,1,support.poll')->name('support.poll');
            Route::post('{chat}/reopen', [\App\Http\Controllers\SupportChatController::class, 'reopen'])->whereNumber('chat')->middleware('throttle:10,1,support.reopen')->name('support.reopen');
            Route::post('{chat}/rate', [\App\Http\Controllers\SupportChatController::class, 'rate'])->whereNumber('chat')->middleware('throttle:10,1,support.rate')->name('support.rate');
        });

        // Contract — verified customers only (a pending account must not read its
        // documents before identity is confirmed).
        Route::middleware([CustomerVerified::class])->group(function () {
            Route::get('/contracts', [ProfileController::class, 'contracts'])->name('profile.contracts');
            Route::get('/contract/{id}', [ProfileController::class, 'retrieve_contract'])->name('profile.contract.retrieve');
        });

        // Verified customer routes
        Route::middleware([CustomerVerified::class])->group(function () {

            // Home
            Route::get('/overview', [HomeController::class, 'index'])->name('home');

            Route::prefix('analytics')->group(function () {
                Route::get('release/{id}', [AnalyticController::class, 'releaseStatistics'])->name('analytics.release.statistics');
                Route::get('/', [AnalyticController::class, 'index'])->name('analytics.index');
                Route::get('tracks', [AnalyticController::class, 'get_tracks'])->name('analytics.get_tracks');
                Route::get('artists', [AnalyticController::class, 'get_artists'])->name('analytics.get_artists');
            });

            // Earnings
            Route::prefix('earnings')->group(function () {
                Route::get('/', [HomeController::class, 'earnings'])->name('home.earnings');
                Route::post('export', [HomeController::class, 'export_earnings'])->name('home.export_earnings');
                Route::prefix('_ajax')->group(function () {
                    Route::get('/data', [HomeController::class, 'get_earnings_data'])->name('home.get_earnings_data');
                });
            });

            Route::prefix('transactions')->group(function () {
                Route::get('/', [SettlementController::class, 'index'])->name('settlements.index');
                Route::get('/{id}', [SettlementController::class, 'show'])->name('settlements.show');
            });

            // Releases
            Route::group([], function () {

                // Releases — v1 forms are closed; the page routes redirect to v2.
                // Route names are preserved so route() helpers and the sidebar
                // keep generating working URLs. The AJAX/action routes stay.
                Route::prefix('releases')->group(function () {
                    Route::get('/', fn () => redirect()->route('v2.release.index'))->name('releases.index');
                    Route::get('/create/{type?}', fn ($type = null) => redirect()->route('v2.release.create'))->name('releases.create');
                    Route::get('{id}', fn ($id) => redirect()->route('v2.release.show', ['id' => $id]))->name('releases.show')->whereNumber('id');
                    Route::get('{id}/edit', fn ($id) => redirect()->route('v2.release.edit', ['id' => $id]))->name('releases.edit')->whereNumber('id');
                    Route::delete('{id}', [ReleasesController::class, 'destroy'])->name('releases.destroy');

                    Route::prefix('_ajax')->group(function () {
                        Route::post('/store', [ReleasesController::class, 'store'])->name('releases.store');
                        Route::put('{id}/update/', [ReleasesController::class, 'update'])->name('releases.update');
                        Route::post('{id}/submit/', [ReleasesController::class, 'submit'])->name('releases.submit');

                        // Get subgenre
                        Route::get('/genre/{genreid}', [ReleasesController::class, 'get_subgenre'])->name('releases.get_subgenre');

                        // Get tracks
                        Route::get('/{id}/tracks', [ReleasesController::class, 'get_tracks'])->name('releases.get_tracks');
                    });
                });

                // Get track
                Route::prefix('track')->group(function () {
                    Route::prefix('_ajax')->group(function () {
                        Route::post('/', [ReleasesController::class, 'track_chunk_store'])->name('releases.track_chunk_store');
                        Route::post('/merge-chunk', [ReleasesController::class, 'track_chunk_merge'])->name('releases.track_chunk_merge');
                    });
                });
            });

            // Publishing — v1 forms are closed; the page routes redirect to v2.
            Route::prefix('publishing')->group(function () {
                Route::get('/', fn () => redirect()->route('v2.publishing.index'))->name('publishing.index');
                Route::get('create', fn () => redirect()->route('v2.publishing.create'))->name('publishing.create');
                Route::post('store', [PublishingController::class, 'store'])->name('publishing.store');

                Route::get('contract/{id}', [PublishingController::class, 'retrieve_contract'])->name('publishing.contract.retrieve');

                Route::prefix('signee')->group(function () {
                    Route::get('{id}/resend', [PublishingController::class, 'resend'])->name('publishing.signee.resend');
                });

                Route::get('{id}/edit', fn ($id) => redirect()->route('v2.publishing.edit', ['id' => $id]))->name('publishing.edit')->whereNumber('id');
                Route::get('{id}', fn ($id) => redirect()->route('v2.publishing.show', ['id' => $id]))->name('publishing.show')->whereNumber('id');
                Route::put('{id}/cancel', [PublishingController::class, 'cancel'])->name('publishing.cancel');
                Route::put('{id}', [\App\V2\Domains\Publishing\Controllers\PublishingController::class, 'update'])->name('publishing.update');
                Route::delete('{id}', [PublishingController::class, 'destroy'])->name('publishing.destroy');
            });

            // MCN
            Route::prefix('mcn')->group(function () {
                Route::get('/', [MultichannelController::class, 'index'])->name('mcn.index');
                Route::get('/create', [MultichannelController::class, 'create'])->name('mcn.create');
            });
        });

    });
});
