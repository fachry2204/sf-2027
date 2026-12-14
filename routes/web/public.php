<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RegionController;

use App\Http\Controllers\Guest\PublishingController;

use App\Http\Middleware\HasRole;
use App\Http\Middleware\NoCacheMiddleware;
use App\Http\Middleware\Publishing\SigneeToken as PublishingSigneeToken;

// Guests see the landing page; signed-in users go on as before (login redirects them home).
Route::get('/', [\App\Http\Controllers\LandingController::class, 'index']);
Route::get('robots.txt', [\App\Http\Controllers\LandingController::class, 'robots']);
Route::get('privacy', [\App\Http\Controllers\LandingController::class, 'privacy'])->name('landing.privacy');
Route::get('artikel', [\App\Http\Controllers\ArticleController::class, 'index'])->name('articles.index');
Route::get('artikel/{slug}', [\App\Http\Controllers\ArticleController::class, 'show'])->name('articles.show');
Route::get('sitemap.xml', [\App\Http\Controllers\LandingController::class, 'sitemap'])->name('landing.sitemap');
Route::get('rilis', [\App\Http\Controllers\LandingController::class, 'releases'])
    ->middleware('throttle:120,1')->name('landing.releases'); // live search asks while typing
Route::get('rilis-spotify/{release}', [\App\Http\Controllers\LandingController::class, 'spotify'])
    ->whereNumber('release')->middleware('throttle:30,1')->name('landing.spotify');
Route::get('rilis-cover/{release}', [\App\Http\Controllers\LandingController::class, 'cover'])
    ->whereNumber('release')
    ->middleware('throttle:120,1')
    ->name('landing.cover');

// Prevent cache for auth routes
Route::middleware([NoCacheMiddleware::class])->group(function () {
    Auth::routes(['verify' => true]);
});

// Throttle the public registration POST (OWASP A04). Registered last so it
// shadows the Auth::routes() POST with the same URI.
Route::post('register', [RegisterController::class, 'register'])
    ->middleware('throttle:10,1')
    ->name('register');

Route::post('register/check-identity', [RegisterController::class, 'checkIdentity'])
    ->middleware('throttle:30,1,identity')
    ->name('register.check-identity');

// Routes for regions queries
Route::prefix('regions')->group(function () {
    Route::get('provinces', [RegionController::class, 'provinces'])->name('regions.provinces');
    Route::get('children',  [RegionController::class, 'children'])->name('regions.children');
    Route::get('postcode',  [RegionController::class, 'postcode'])->name('regions.postcode');
});

// Terms and conditions page
Route::get('terms-and-conditions', [RegisterController::class, 'tnc'])->name('register.tnc');

// UI language switch — public so the guest (auth) layout can offer it too.
Route::post('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');

// Authenticated and email verified routes
Route::middleware(['auth','verified'])->group(function () {

    // Get file content
    Route::get('/file/access/{file}', [FileController::class, 'access'])->name('file.access');

    // Notification
    Route::prefix('notification')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('notifications.index');

        Route::prefix('_ajax')->group(function () {
            Route::get('poll', [NotificationController::class, 'poll'])->middleware('throttle:20,1,notifications.poll')->name('notifications.poll');
            Route::get('{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark_read');
        });
    });

});

// Routes for public access for signees
Route::prefix('sign')->group(function () {

    // Routes for publishing
    Route::prefix('publishing')->middleware([PublishingSigneeToken::class])->group(function () {
        Route::prefix('{token}')->group(function () {
            Route::get('/',             [PublishingController::class, 'show'])->name('sign.publishing.show');
            Route::put('publisher',     [PublishingController::class, 'update'])->name('sign.publishing.publisher.update');
            Route::get('file/{file}',   [FileController::class, 'signee'])->name('sign.publishing.songwriter.documents.show');
            Route::post('approve',      [PublishingController::class, 'approve'])->name('sign.publishing.approve');
            Route::post('reject',       [PublishingController::class, 'reject'])->name('sign.publishing.reject');
        });
    });

    Route::get('invalid', function () {
        return view('guest.sign.invalid');
    })->name('sign.invalid');
});

// Preview of the shared UI components, only on a developer's machine.
if (app()->environment('local')) {
    Route::view('design-system', 'design.preview')->middleware(['auth', 'verified'])->name('design.preview');
}

// MPWA posts incoming WhatsApp messages here (CS Online). No session or CSRF: the secret in the URL authenticates it.
Route::post('webhooks/mpwa/{secret}', \App\Http\Controllers\MpwaWebhookController::class)
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.mpwa');
