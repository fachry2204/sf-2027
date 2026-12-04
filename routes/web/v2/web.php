<?php

use Illuminate\Support\Facades\Route;

use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use App\Http\Middleware\CustomerVerified;
use App\V2\Domains\Common\Controllers\CommonController;
use App\V2\Domains\Aggregator\Controllers\ReleaseController;
use App\V2\Domains\Aggregator\Controllers\ReleasePageController;
use App\V2\Domains\Aggregator\Controllers\AdminReleaseController;
use App\V2\Domains\Aggregator\Controllers\TrackController;
use App\V2\Domains\Publishing\Controllers\PublishingController;
use App\V2\Domains\Publishing\Controllers\PublishingPageController;
use App\V2\Domains\Publishing\Controllers\SignController;
use App\V2\Domains\Publishing\Controllers\SplitSheetController;
use App\V2\Domains\Publishing\Controllers\Admin\PublishingPageController as AdminPublishingPageController;
use App\V2\Domains\Publishing\Controllers\Admin\PublishingSessionController as AdminPublishingSessionController;
use App\V2\Domains\Aggregator\Controllers\Admin\ReleasePageController as AdminReleasePageController;
use App\V2\Domains\Aggregator\Controllers\Admin\ReleaseSessionController as AdminReleaseSessionController;
use App\V2\Domains\Common\Controllers\ProfileOptionController;
use App\V2\Domains\Common\Controllers\Admin\ContractController as AdminContractController;

// Page routes — render the Blade mount for the React app. All data flows
// through /v2/session AJAX. Kept separate so the legacy Alpine routes
// (releases.create/edit) stay untouched.

Route::prefix('v2')->group(function () {

    // Four listings exist: v1 customer, v1 admin, v2 customer, v2 admin. Each
    // lists EVERY record and links only to its own generation's pages, so the
    // page you are on decides which form you get. No row carries a v1/v2 marker
    // and nothing branches on one.
    Route::prefix('releases')->middleware(['auth', 'verified', CustomerVerified::class])->group(function () {
        Route::get('/', [ReleasePageController::class, 'index'])->name('v2.release.index');
        Route::get('create', [ReleasePageController::class, 'create'])->name('v2.release.create');
        Route::get('{id}/edit', [ReleasePageController::class, 'edit'])->name('v2.release.edit')->whereNumber('id');
        Route::get('{id}', [ReleasePageController::class, 'show'])->name('v2.release.show')->whereNumber('id');
    });

    Route::prefix('publishing')->middleware(['auth', 'verified', CustomerVerified::class])->group(function () {
        Route::get('/', [PublishingPageController::class, 'index'])->name('v2.publishing.index');
        Route::get('create', [PublishingPageController::class, 'create'])->name('v2.publishing.create');
        Route::get('{id}/edit', [PublishingPageController::class, 'edit'])->name('v2.publishing.edit')->whereNumber('id');
        Route::get('{id}', [PublishingPageController::class, 'show'])->name('v2.publishing.show')->whereNumber('id');
        Route::delete('{id}', [PublishingPageController::class, 'destroy'])->name('v2.publishing.destroy')->whereNumber('id');
        Route::put('{id}/cancel', [PublishingPageController::class, 'cancel'])->name('v2.publishing.cancel')->whereNumber('id');
        // POST, not GET: this puts mail in a songwriter's inbox, so it must not
        // be reachable by a prefetch, a link scanner or a forged cross-site
        // request. The button that reaches it carries the CSRF token.
        Route::post('signee/{id}/resend', [PublishingPageController::class, 'resend'])->name('v2.publishing.signee.resend')->whereNumber('id');
    });

    // Admin: v2 request page and decision. Gated on the publishing permission
    // set, which the 2026_09_21_000000 backfill grants to anyone who already
    // held the matching *-releases permission.
    Route::prefix('admin/publishing')->middleware(['auth', 'verified', 'can:admin', 'can:view-publishing', 'v2.admin-scope'])->group(function () {
        Route::get('/', [AdminPublishingPageController::class, 'index'])->name('v2.admin.publishing.index');
        Route::get('create', [AdminPublishingPageController::class, 'create'])->middleware('can:create-publishing')->name('v2.admin.publishing.create');
        Route::get('{id}/edit', [AdminPublishingPageController::class, 'edit'])->middleware('can:edit-publishing')->name('v2.admin.publishing.edit')->whereNumber('id');
        Route::get('{id}', [AdminPublishingPageController::class, 'show'])->name('v2.admin.publishing.show')->whereNumber('id');
        Route::delete('{id}', [AdminPublishingPageController::class, 'destroy'])->middleware('can:delete-publishing')->name('v2.admin.publishing.destroy')->whereNumber('id');

        Route::middleware(['can:manage-publishing-status'])->group(function () {
            // Admin-only review stages inside status `review`; complete replaces approve.
            Route::put('{id}/process-upload', [AdminPublishingPageController::class, 'processUpload'])->name('v2.admin.publishing.process_upload')->whereNumber('id');
            Route::put('{id}/start-uploading', [AdminPublishingPageController::class, 'startUploading'])->name('v2.admin.publishing.start_uploading')->whereNumber('id');
            Route::put('{id}/back-to-process-upload', [AdminPublishingPageController::class, 'backToProcessUpload'])->name('v2.admin.publishing.back_to_process_upload')->whereNumber('id');
            Route::put('{id}/complete', [AdminPublishingPageController::class, 'complete'])->name('v2.admin.publishing.complete')->whereNumber('id');
            Route::put('{id}/reject', [AdminPublishingPageController::class, 'reject'])->name('v2.admin.publishing.reject')->whereNumber('id');
            // Opening a signing round is a deliberate action, not a side effect of
            // saving — a staff edit must never re-notify every songwriter.
            Route::put('{id}/start-signing', [AdminPublishingPageController::class, 'startSigning'])->name('v2.admin.publishing.start_signing')->whereNumber('id');

            // Chasing a round to completion is the same job as opening it, and
            // both mail a songwriter — so it sits on the same permission rather
            // than on edit-publishing, which is about the request's contents.
            Route::post('signee/{id}/resend', [AdminPublishingPageController::class, 'resend'])->name('v2.admin.publishing.signee.resend')->whereNumber('id');
        });

        // Signing for a songwriter is heavier than approving: it puts a name on an
        // agreement the person did not personally accept, so it carries its own
        // permission rather than riding on manage-publishing-status.
        Route::post('signee/{id}/sign', [AdminPublishingPageController::class, 'signOnBehalf'])
            ->middleware('can:sign-publishing-on-behalf')
            ->whereNumber('id')
            ->name('v2.admin.publishing.signee.sign');
    });

    // Admin: v2 release pages.
    Route::prefix('admin/releases')->middleware(['auth', 'verified', 'can:admin', 'can:view-releases', 'v2.admin-scope'])->group(function () {
        Route::get('/', [AdminReleasePageController::class, 'index'])->name('v2.admin.release.index');
        Route::get('create', [AdminReleasePageController::class, 'create'])->middleware('can:create-releases')->name('v2.admin.release.create');
        Route::get('{id}/edit', [AdminReleasePageController::class, 'edit'])->middleware('can:edit-releases')->name('v2.admin.release.edit')->whereNumber('id');
        // view-releases-all, not view-releases: AggregatorPolicy::view() grants
        // cross-customer viewing only on that permission, so gating the route on
        // the narrower one would admit admins the policy then refuses.
        Route::get('{id}', [AdminReleasePageController::class, 'show'])->middleware('can:view-releases-all')->name('v2.admin.release.show')->whereNumber('id');

        Route::middleware(['can:manage-releases-status'])->group(function () {
            Route::put('{id}/review', [AdminReleasePageController::class, 'review'])->name('v2.admin.release.review')->whereNumber('id');
            Route::put('{id}/uploading', [AdminReleasePageController::class, 'uploading'])->name('v2.admin.release.uploading')->whereNumber('id');
            Route::put('{id}/verify', [AdminReleasePageController::class, 'verify'])->name('v2.admin.release.verify')->whereNumber('id');
            Route::put('{id}/reject', [AdminReleasePageController::class, 'reject'])->name('v2.admin.release.reject')->whereNumber('id');
            Route::put('{id}/accept', [AdminReleasePageController::class, 'accept'])->name('v2.admin.release.accept')->whereNumber('id');
        });
    });

    // Admin: full contract (body + addendum) as one PDF. Gated on the same
    // permission the v1 store actions use.
    Route::prefix('admin/contracts')->middleware(['auth', 'verified', 'can:admin', 'can:generate-contracts'])->group(function () {
        Route::get('{contract}/pdf', [AdminContractController::class, 'pdf'])->name('v2.admin.contract.pdf')->whereNumber('contract');
    });

    // Guest signing: no login, the token is the credential. Throttled against token guessing.
    Route::prefix('sign/publishing/{token}')->middleware(['throttle:30,1'])->group(function () {
        Route::get('/', [SignController::class, 'show'])->name('v2.sign.publishing.show');
        Route::get('signature', [SignController::class, 'signature'])->name('v2.sign.publishing.signature');
        Route::post('approve', [SignController::class, 'approve'])->name('v2.sign.publishing.approve');
        Route::post('reject', [SignController::class, 'reject'])->name('v2.sign.publishing.reject');
    });


    Route::prefix('session')->middleware([EnsureFrontendRequestsAreStateful::class])->group(function () {
    
        // Authenticated and email verified routes
        Route::middleware(['auth', 'verified'])->group(function () {
    
            // Common — global reference lookups (genres, languages, roles), not
            // customer-scoped data, so admins must be able to load them too.
            Route::prefix('common')->group(function () {
                Route::get('genres',                    [CommonController::class, 'get_genre'])->name('session.v2.common.genre');
                Route::get('genres/{genre}/subgenres',  [CommonController::class, 'get_subgenre'])->name('session.v2.common.subgenre');
                Route::get('versions',                  [CommonController::class, 'get_versions'])->name('session.v2.common.versions');
                Route::get('contributor-roles',         [CommonController::class, 'get_contributor_roles'])->name('session.v2.common.contributor_roles');
                Route::get('production-roles',          [CommonController::class, 'get_production_roles'])->name('session.v2.common.production_roles');
                Route::get('languages',                 [CommonController::class, 'get_languages'])->name('session.v2.common.languages');
                Route::get('songwriter-roles',          [CommonController::class, 'get_songwriter_roles'])->name('session.v2.common.songwriter_roles');

                // Reads the artist id from a link and, with API keys set, asks Spotify for the name.
                Route::get('spotify-artist',            [CommonController::class, 'check_spotify_artist'])->middleware('throttle:30,1')->name('session.v2.common.spotify_artist');

                // Browser-side failures the server never saw (dropped uploads,
                // "Failed to fetch"). Throttled: it writes to the log on request.
                Route::post('client-errors',            [CommonController::class, 'report_client_error'])->middleware('throttle:30,1')->name('session.v2.common.client_error');
            });
    
            // Releases (customer)
            Route::prefix('releases')->middleware([CustomerVerified::class])->group(function () {
                Route::get('form',          [ReleaseController::class, 'get_form'])->name('session.v2.release.form');
                Route::get('{id}/form',     [ReleaseController::class, 'get_form'])->name('session.v2.release.form.edit')->whereNumber('id');
                Route::post('/',            [ReleaseController::class, 'store'])->name('session.v2.release.store');
                Route::put('{id}',          [ReleaseController::class, 'update'])->name('session.v2.release.update')->whereNumber('id');
                Route::post('{id}/submit',  [ReleaseController::class, 'submit'])->name('session.v2.release.submit')->whereNumber('id');
                Route::get('{id}',          [ReleaseController::class, 'show'])->name('session.v2.release.show')->whereNumber('id');
    
                Route::prefix('tracks')->group(function () {
                    Route::get('available', [TrackController::class, 'available'])->name('session.v2.track.available');
                });
            });
    
            // Admin release lifecycle (review → uploading → approve/reject, accept revision)
            Route::prefix('admin/releases')->middleware(['can:manage-releases-status'])->group(function () {
                Route::put('{id}/review',     [AdminReleaseController::class, 'review'])->whereNumber('id');
                Route::put('{id}/uploading',  [AdminReleaseController::class, 'uploading'])->whereNumber('id');
                Route::put('{id}/verify',     [AdminReleaseController::class, 'verify'])->whereNumber('id');
                Route::put('{id}/reject',     [AdminReleaseController::class, 'reject'])->whereNumber('id');
                Route::put('{id}/accept',     [AdminReleaseController::class, 'accept'])->whereNumber('id');
            });

            /* -------------------------------------------------------------- */
            /* Admin CRUD. Privilege is visible HERE, per action, rather than  */
            /* branching inside the customer controllers — which is the whole  */
            /* reason these live on their own routes.                          */
            /* -------------------------------------------------------------- */
            Route::middleware(['can:admin', 'v2.admin-scope'])->group(function () {

                Route::prefix('admin/releases')->group(function () {
                    Route::get('form',              [AdminReleaseSessionController::class, 'get_form'])->middleware('can:create-releases')->name('session.v2.admin.release.form');
                    Route::get('{id}/form',         [AdminReleaseSessionController::class, 'get_form'])->middleware('can:edit-releases')->whereNumber('id')->name('session.v2.admin.release.form.edit');
                    Route::post('/',                [AdminReleaseSessionController::class, 'store'])->middleware('can:create-releases')->name('session.v2.admin.release.store');
                    Route::put('{id}',              [AdminReleaseSessionController::class, 'update'])->middleware('can:edit-releases')->whereNumber('id')->name('session.v2.admin.release.update');
                    Route::get('{id}/delete-preview',[AdminReleaseSessionController::class, 'deletePreview'])->middleware('can:delete-releases')->whereNumber('id')->name('session.v2.admin.release.delete_preview');
                    Route::delete('{id}',           [AdminReleaseSessionController::class, 'destroy'])->middleware('can:delete-releases')->whereNumber('id')->name('session.v2.admin.release.destroy');
                });

                Route::prefix('admin/publishing')->group(function () {
                    Route::get('form',              [AdminPublishingSessionController::class, 'get_form'])->middleware('can:create-publishing')->name('session.v2.admin.publishing.form');
                    Route::get('{id}/form',         [AdminPublishingSessionController::class, 'get_form'])->middleware('can:edit-publishing')->whereNumber('id')->name('session.v2.admin.publishing.form.edit');
                    Route::post('/',                [AdminPublishingSessionController::class, 'store'])->middleware('can:create-publishing')->name('session.v2.admin.publishing.store');
                    Route::put('{id}',              [AdminPublishingSessionController::class, 'update'])->middleware('can:edit-publishing')->whereNumber('id')->name('session.v2.admin.publishing.update');
                    Route::get('{id}/delete-preview',[AdminPublishingSessionController::class, 'deletePreview'])->middleware('can:delete-publishing')->whereNumber('id')->name('session.v2.admin.publishing.delete_preview');
                    Route::delete('{id}',           [AdminPublishingSessionController::class, 'destroy'])->middleware('can:delete-publishing')->whereNumber('id')->name('session.v2.admin.publishing.destroy');
                });

                // Source for the "assign to user" picker; the controller checks
                // that the caller holds at least one assignment permission.
                Route::get('admin/profiles', [ProfileOptionController::class, 'search'])->name('session.v2.admin.profiles');

                // The pickers, again. Same controllers, but reached through the
                // admin surface so they may be scoped to another customer with
                // ?profileid=. Calling the customer copies of these routes never
                // grants that, however many permissions the caller holds.
                Route::get('admin/releases/tracks/available', [TrackController::class, 'available'])
                    ->name('session.v2.admin.track.available');

                // Admin copy of the chunked audio upload. The customer copy sits
                // behind CustomerVerified, which refuses staff without a verified
                // customer profile. Only temp files are written here; attaching
                // them to a release still goes through the admin store/update.
                Route::post('admin/tracks/chunk', [TrackController::class, 'track_chunk_store'])
                    ->name('session.v2.admin.track.chunk_store');
                Route::post('admin/tracks/chunk/merge', [TrackController::class, 'track_chunk_merge'])
                    ->name('session.v2.admin.track.chunk_merge');
                Route::get('admin/publishing/split-sheets', [SplitSheetController::class, 'get_split_sheet'])
                    ->name('session.v2.admin.publishing.split_sheet');

                // Staff amendment of a sheet's roster, and the blast radius shown
                // before it is saved. Registered here rather than inside the
                // admin/publishing prefix group, whose {id} routes are constrained
                // to numbers — "split-sheets" cannot collide with them.
                Route::get('admin/publishing/split-sheets/{id}/usage', [SplitSheetController::class, 'usage'])
                    ->middleware('can:edit-publishing')
                    ->whereNumber('id')
                    ->name('session.v2.admin.publishing.split_sheet.usage');

                Route::put('admin/publishing/split-sheets/{id}', [SplitSheetController::class, 'amend'])
                    ->middleware('can:edit-publishing')
                    ->whereNumber('id')
                    ->name('session.v2.admin.publishing.split_sheet.amend');

                // The dry run behind the amend confirmation step. POST because it
                // carries the draft roster; it writes nothing.
                Route::post('admin/publishing/split-sheets/{id}/recipients', [SplitSheetController::class, 'recipients'])
                    ->middleware('can:edit-publishing')
                    ->whereNumber('id')
                    ->name('session.v2.admin.publishing.split_sheet.recipients');
            });
    
            // Publishings (customer)
            Route::prefix('publishing')->middleware([CustomerVerified::class])->group(function () {
                Route::get('form', [PublishingController::class, 'get_form'])->name('session.v2.publishing.form');
                Route::get('{id}/form', [PublishingController::class, 'get_form'])->name('session.v2.publishing.form.edit')->whereNumber('id');
                Route::post('/', [PublishingController::class, 'store'])->name('session.v2.publishing.store');
                Route::put('{id}', [PublishingController::class, 'update'])->name('session.v2.publishing.update')->whereNumber('id');
                Route::get('split-sheets', [SplitSheetController::class, 'get_split_sheet'])->name('session.v2.publishing.split_sheet');
            });
    
            Route::prefix('tracks')->middleware([CustomerVerified::class])->group(function () {
                Route::post('chunk', [TrackController::class, 'track_chunk_store'])->name('session.v2.track.chunk_store');
                Route::post('chunk/merge', [TrackController::class, 'track_chunk_merge'])->name('session.v2.track.chunk_merge');
            });
            // GET publishing
        });
    });
});
