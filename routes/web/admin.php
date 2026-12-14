<?php

use App\Http\Controllers\Admin\Aggregator\ContractController as AggregatorContractController;
use App\Http\Controllers\Admin\Aggregator\MainController as AggregatorController;
use App\Http\Controllers\Admin\Aggregator\ReportingController as AggregatorReportingController;
use App\Http\Controllers\Admin\Aggregator\SettlementController as AggregatorSettlementController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AutomationController;
use App\Http\Controllers\Admin\BroadcastController;
use App\Http\Controllers\Admin\CrmController;
use App\Http\Controllers\Admin\CsOnlineController;
/**
 * Aggregator
 */
use App\Http\Controllers\Admin\HomeController;
use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\Admin\LandingPageController;
use App\Http\Controllers\Admin\LogActivityController;
use App\Http\Controllers\Admin\MCN\MainController as McnController;
/**
 * Publishing
 */
use App\Http\Controllers\Admin\Publishing\ContractController as PublishingContractController;
use App\Http\Controllers\Admin\Publishing\MainController as PublishingController;
use App\Http\Controllers\Admin\Publishing\ReportingController as PublishingReportingController;
use App\Http\Controllers\Admin\Publishing\SettlementController as PublishingSettlementController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserAdminController;
/**
 * MCN
 */
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserRolesController;
use App\Http\Controllers\Admin\UserStatusController;
use App\V2\Domains\Publishing\Controllers\Admin\SyncLicenseController;
use Illuminate\Support\Facades\Route;

/**
 * Will be changed later
 */

// Authenticated and email verified routes
Route::middleware(['auth', 'verified'])->group(function () {

    // CRM: customer service for artists and labels. Open to every staff member.
    Route::prefix('crm')->middleware(['can:admin'])->group(function () {
        Route::get('/', [CrmController::class, 'dashboard'])->name('crm.home');
        Route::get('contacts', [CrmController::class, 'contacts'])->name('crm.contacts.index');
        Route::get('contacts/{user}', [CrmController::class, 'contact'])->name('crm.contacts.show');
        Route::post('contacts/{user}/tags', [CrmController::class, 'addTag'])->name('crm.contacts.tags.store');
        Route::delete('contacts/{user}/tags/{tag}', [CrmController::class, 'removeTag'])->whereNumber('tag')->name('crm.contacts.tags.destroy');

        Route::get('tickets', [CrmController::class, 'tickets'])->name('crm.tickets.index');
        Route::get('tickets/create', [CrmController::class, 'createTicket'])->name('crm.tickets.create');
        Route::post('tickets', [CrmController::class, 'saveTicket'])->name('crm.tickets.store');
        Route::get('tickets/{ticket}', [CrmController::class, 'editTicket'])->name('crm.tickets.edit');
        Route::put('tickets/{ticket}', [CrmController::class, 'saveTicket'])->name('crm.tickets.update');

        Route::get('articles', [CrmController::class, 'articles'])->name('crm.articles.index');
        Route::post('articles', [CrmController::class, 'saveArticle'])->name('crm.articles.store');
        Route::post('articles/generate', [CrmController::class, 'generateArticles'])->middleware('throttle:5,1,crm.articles.generate')->name('crm.articles.generate');
        Route::post('articles/upload', [CrmController::class, 'uploadArticle'])->middleware('throttle:10,1,crm.articles.upload')->name('crm.articles.upload');
        Route::put('articles/{article}', [CrmController::class, 'saveArticle'])->name('crm.articles.update');
        Route::patch('articles/{article}/ai', [CrmController::class, 'toggleArticleAi'])->name('crm.articles.ai');
        Route::delete('articles/{article}', [CrmController::class, 'deleteArticle'])->name('crm.articles.destroy');

        Route::put('hours', [CrmController::class, 'saveSettings'])->name('crm.settings.hours');
        Route::put('ai', [CrmController::class, 'saveAi'])->name('crm.settings.ai');
        Route::get('settings', [CrmController::class, 'templates'])->name('crm.templates.index');
        Route::post('settings', [CrmController::class, 'saveTemplate'])->name('crm.templates.store');
        Route::put('settings/{template}', [CrmController::class, 'saveTemplate'])->name('crm.templates.update');
        Route::delete('settings/{template}', [CrmController::class, 'deleteTemplate'])->name('crm.templates.destroy');

        Route::controller(\App\Http\Controllers\Admin\TeamChatController::class)->prefix('team')->group(function () {
            Route::get('/', 'index')->name('crm.team');
            Route::get('{user}/poll', 'poll')->whereNumber('user')->middleware('throttle:30,1,crm.team.poll')->name('crm.team.poll');
            Route::post('{user}', 'store')->whereNumber('user')->middleware('throttle:30,1,crm.team.send')->name('crm.team.send');
            Route::post('forward/{message}', 'forward')->middleware('throttle:30,1,crm.team.forward')->name('crm.team.forward');
        });

        Route::get('webchat', [CsOnlineController::class, 'index'])->defaults('channel', 'web')->name('admin.cs.web');

        // Chat inbox (WhatsApp messages arrive through the MPWA webhook).
        Route::prefix('inbox')->group(function () {
            Route::get('/', [CsOnlineController::class, 'index'])->name('admin.cs.index');
            Route::get('poll', [CsOnlineController::class, 'poll'])->middleware('throttle:60,1,admin.cs.poll')->name('admin.cs.poll');
            Route::get('media/{message}', [CsOnlineController::class, 'media'])->name('admin.cs.media');
            Route::post('{conversation}/send', [CsOnlineController::class, 'send'])->middleware('throttle:30,1,admin.cs.send')->name('admin.cs.send');
            Route::post('{conversation}/ai', [CsOnlineController::class, 'assignAi'])->middleware('throttle:10,1,admin.cs.ai')->name('admin.cs.ai');
            Route::post('{conversation}/note', [CsOnlineController::class, 'note'])->middleware('throttle:30,1,admin.cs.note')->name('admin.cs.note');
            Route::post('{conversation}/retry/{message}', [CsOnlineController::class, 'retry'])->middleware('throttle:30,1,admin.cs.retry')->name('admin.cs.retry');
            Route::post('{conversation}', [CsOnlineController::class, 'update'])->name('admin.cs.update');
            Route::delete('{conversation}', [CsOnlineController::class, 'destroy'])->middleware('can:delete-cs-chats')->name('admin.cs.destroy');
        });
    });

    // User with admin privileges
    Route::prefix('admin')->middleware(['can:admin'])->group(function () {

        // Home
        Route::get('/', [HomeController::class, 'index'])->name('admin.home');

        // Analytics (read-only figures).
        Route::prefix('analytics')->middleware(['can:view-reporting'])->group(function () {
            Route::get('/', [AnalyticsController::class, 'index'])->name('admin.analytics.index');
            Route::post('kpi', [AnalyticsController::class, 'saveKpi'])->middleware('can:manage-settings')->name('admin.analytics.kpi');
        });

        // Integration settings (WhatsApp, SMTP, FTP). Secrets are encrypted; see IntegrationSettings.
        Route::prefix('settings')->middleware(['can:manage-settings'])->group(function () {
            Route::get('/', [SettingsController::class, 'index'])->name('admin.settings.index');
            Route::post('{section}', [SettingsController::class, 'update'])->whereIn('section', ['wa', 'mail', 'ftp'])->name('admin.settings.update');
            Route::post('{section}/test', [SettingsController::class, 'test'])->whereIn('section', ['wa', 'mail', 'ftp'])->middleware('throttle:10,1')->name('admin.settings.test');
            Route::post('wa/webhook', [SettingsController::class, 'webhook'])->name('admin.settings.webhook');
            Route::post('aggregators/sample', [\App\Http\Controllers\Admin\AggregatorSettingsController::class, 'sample'])->name('admin.settings.aggregators.sample');
            Route::post('aggregators/add', [\App\Http\Controllers\Admin\AggregatorSettingsController::class, 'store'])->name('admin.settings.aggregators.store');
            Route::put('aggregators/{slug}', [\App\Http\Controllers\Admin\AggregatorSettingsController::class, 'rename'])->name('admin.settings.aggregators.rename');
            Route::delete('aggregators/{slug}', [\App\Http\Controllers\Admin\AggregatorSettingsController::class, 'destroy'])->name('admin.settings.aggregators.destroy');
        });

        // Public landing page: featured release and contacts.
        Route::prefix('landing-page')->middleware(['can:manage-settings'])->group(function () {
            Route::get('/', [LandingPageController::class, 'index'])->name('admin.landing.index');
            Route::get('preview', [\App\Http\Controllers\LandingController::class, 'preview'])->name('admin.landing.preview');
            Route::controller(\App\Http\Controllers\Admin\ArticleController::class)->prefix('artikel')->group(function () {
                Route::get('/', 'index')->name('admin.articles.index');
                Route::post('/', 'store')->name('admin.articles.store');
                Route::post('gemini', 'key')->name('admin.articles.key');
                Route::post('generate', 'generate')->middleware('throttle:10,1')->name('admin.articles.generate');
                Route::post('topik', 'topics')->middleware('throttle:10,1')->name('admin.articles.topics');
                Route::get('{article}', 'edit')->whereNumber('article')->name('admin.articles.edit');
                Route::post('{article}', 'update')->whereNumber('article')->name('admin.articles.update');
                Route::post('{article}/gambar', 'image')->whereNumber('article')->middleware('throttle:10,1')->name('admin.articles.image');
                Route::delete('{article}', 'destroy')->whereNumber('article')->name('admin.articles.destroy');
            });
            Route::post('/', [LandingPageController::class, 'update'])->name('admin.landing.update');
        });

        // CS Online moved to the CRM; old links keep working.
        Route::get('cs-online', fn (\Illuminate\Http\Request $request) => redirect()->route('admin.cs.index', $request->query()));

        /**
         * Aggregator
         */
        Route::prefix('releases')->middleware(['can:view-releases'])->group(function () {

            /**
             * Contracts
             */
            Route::prefix('contract')->group(function () {
                Route::get('/', [AggregatorContractController::class, 'index'])->name('admin.releases.contract.index')->middleware('can:view-contracts');
                Route::post('store', [AggregatorContractController::class, 'store'])->middleware(['can:generate-contracts'])->name('admin.releases.contract.store');

                Route::prefix('_ajax')->group(function () {
                    Route::get('search', [AggregatorContractController::class, 'get_data'])->name('admin.releases.contract.get_data')->middleware('can:view-contracts');
                    Route::get('search-per-user', [AggregatorContractController::class, 'get_data_per_user'])->name('admin.releases.contract.get_data_per_user')->middleware('can:view-contracts');
                });

                Route::prefix('{id}')->group(function () {
                    Route::get('view', [AggregatorContractController::class, 'view_raw'])->name('admin.releases.contract.view_raw')->middleware('can:view-contracts');                                            // view raw contract PDF
                    Route::get('view-pdf', [AggregatorContractController::class, 'view_uploaded'])->name('admin.releases.contract.view_uploaded')->middleware('can:view-contracts');                                  // view uploaded contract PDF
                    Route::post('upload', [AggregatorContractController::class, 'pdf_upload'])->middleware(['can:upload-contracts'])->name('admin.releases.contract.pdf_upload');  // upload an existing contract
                    Route::delete('/', [AggregatorContractController::class, 'destroy'])->middleware(['can:delete-contracts'])->name('admin.releases.contract.destroy');        // delete a contract
                });
            });

            /**
             * Reporting
             */
            Route::prefix('reporting')->middleware(['can:view-reporting'])->group(function () {
                Route::get('/', [AggregatorReportingController::class, 'index'])->name('admin.releases.reporting.index');
                Route::post('export', [AggregatorReportingController::class, 'export'])->name('admin.releases.reporting.export');
                Route::get('{id}', [AggregatorReportingController::class, 'show'])->name('admin.releases.reporting.show');
                Route::get('{id}/unowned', [AggregatorReportingController::class, 'unowned'])->name('admin.releases.reporting.unowned');

                Route::prefix('_ajax')->group(function () {
                    Route::get('data', [AggregatorReportingController::class, 'get_data'])->name('admin.releases.reporting.get_data');
                    Route::get('release', [AggregatorReportingController::class, 'get_release'])->name('admin.releases.reporting.get_release');
                    Route::get('track', [AggregatorReportingController::class, 'get_track'])->name('admin.releases.reporting.get_track');
                    Route::get('profile', [AggregatorReportingController::class, 'get_profile'])->name('admin.releases.reporting.get_profile');
                });

                Route::middleware(['can:upload-reporting'])->group(function () {
                    Route::post('upload', [AggregatorReportingController::class, 'upload'])->name('admin.releases.reporting.upload');
                    Route::post('recheck', [AggregatorReportingController::class, 'recheck'])->name('admin.releases.reporting.recheck');
                    Route::put('{id}/update', [AggregatorReportingController::class, 'update'])->name('admin.releases.reporting.update');
                    Route::put('{id}/rate', [AggregatorReportingController::class, 'rate'])->name('admin.releases.reporting.rate');
                    Route::post('{id}/recheck', [AggregatorReportingController::class, 'recheckReport'])->name('admin.releases.reporting.recheck_one');
                });

                Route::delete('{id}', [AggregatorReportingController::class, 'destroy'])->middleware(['can:delete-reporting'])->name('admin.releases.reporting.destroy');
            });

            /**
             * Settlements
             */
            Route::prefix('transaction')->middleware(['can:view-transactions'])->group(function () {
                Route::get('/', [AggregatorSettlementController::class, 'index'])->name('admin.releases.settlement.index');
                Route::post('export', [AggregatorSettlementController::class, 'export'])->name('admin.releases.settlement.export');
                Route::delete('bulk', [AggregatorSettlementController::class, 'destroyBulk'])->middleware(['can:delete-transactions'])->name('admin.releases.settlement.destroy_bulk');

                Route::middleware(['can:generate-transactions'])->group(function () {
                    Route::post('preview', [AggregatorSettlementController::class, 'preview'])->name('admin.releases.settlement.preview');
                    Route::post('store', [AggregatorSettlementController::class, 'store'])->name('admin.releases.settlement.store');
                });

                Route::prefix('_ajax')->group(function () {
                    Route::get('data', [AggregatorSettlementController::class, 'get_data'])->name('admin.releases.settlement.get_data');
                });

                Route::prefix('{id}')->group(function () {
                    Route::get('/', [AggregatorSettlementController::class, 'show'])->name('admin.releases.settlement.show');
                    Route::put('/complete', [AggregatorSettlementController::class, 'complete'])->middleware(['can:manage-generated-transactions'])->name('admin.releases.settlement.complete');
                    Route::post('/upload', [AggregatorSettlementController::class, 'upload'])->middleware(['can:manage-generated-transactions'])->name('admin.releases.settlement.upload');
                    Route::delete('/', [AggregatorSettlementController::class, 'destroy'])->middleware(['can:delete-transactions'])->name('admin.releases.settlement.destroy');
                });
            });

            /**
             * Main features
             */
            Route::post('export/releases', [AggregatorController::class, 'exportReleases'])->name('admin.releases.export.releases');
            Route::post('export/tracks', [AggregatorController::class, 'exportTracks'])->name('admin.releases.export.tracks');

            // v1 admin release forms are closed; page routes redirect to v2.
            Route::get('/', fn () => redirect()->route('v2.admin.release.index'))->name('admin.releases.index');

            Route::middleware(['can:create-releases'])->group(function () {
                Route::get('/create', fn () => redirect()->route('v2.admin.release.create'))->name('admin.releases.create');
                Route::post('/store', [AggregatorController::class, 'store'])->name('admin.releases.store');
            });

            Route::get('statistics/{id}', [HomeController::class, 'releaseStatistics'])->name('admin.releases.statistics');

            Route::prefix('_ajax')->group(function () {
                Route::get('/genre/{genreid}', [AggregatorController::class, 'get_subgenre'])->name('admin.releases.get_subgenre');
                Route::get('/search/{status}', [AggregatorController::class, 'get_data'])->name('admin.releases.get_data');
            });

            Route::prefix('track')->group(function () {
                Route::prefix('_ajax')->group(function () {
                    Route::post('/', [AggregatorController::class, 'track_chunk_store'])->name('admin.releases.track_chunk_store');
                    Route::post('merge-chunk', [AggregatorController::class, 'track_chunk_merge'])->name('admin.releases.track_chunk_merge');
                });

                Route::get('{id}', [AggregatorController::class, 'track'])->name('admin.releases.track');
            });

            Route::prefix('{id}')->group(function () {
                Route::get('/', fn ($id) => redirect()->route('v2.admin.release.show', ['id' => $id]))->name('admin.releases.show');

                Route::middleware(['can:edit-releases'])->group(function () {
                    Route::get('/edit', fn ($id) => redirect()->route('v2.admin.release.edit', ['id' => $id]))->name('admin.releases.edit');
                    Route::put('/', [AggregatorController::class, 'update'])->name('admin.releases.update');
                });

                // Status Action
                Route::middleware(['can:manage-releases-status'])->group(function () {
                    Route::put('/accept', [AggregatorController::class, 'accept'])->name('admin.releases.accept');
                    Route::put('/review', [AggregatorController::class, 'review'])->name('admin.releases.review');
                    Route::put('/uploading', [AggregatorController::class, 'uploading'])->name('admin.releases.uploading');
                    Route::put('/verify', [AggregatorController::class, 'verify'])->name('admin.releases.verify');
                    Route::put('/reject', [AggregatorController::class, 'reject'])->name('admin.releases.reject');
                });
            });
        });

        // Publishing
        // Gated on the *-publishing permission set, matching the v2 admin routes.
        // 2026_09_21_000000_backfill_publishing_permissions grants these to every
        // role that already held the matching *-releases permission.
        Route::prefix('publishing')->middleware(['can:view-publishing'])->group(function () {

            /**
             * Contracts
             */
            Route::prefix('contract')->group(function () {
                Route::get('/', [PublishingContractController::class, 'index'])->name('admin.publishing.contract.index')->middleware('can:view-contracts');
                Route::post('store', [PublishingContractController::class, 'store'])->middleware(['can:generate-contracts'])->name('admin.publishing.contract.store');

                Route::prefix('_ajax')->group(function () {
                    Route::get('search', [PublishingContractController::class, 'get_data'])->name('admin.publishing.contract.get_data')->middleware('can:view-contracts');
                    Route::get('search-per-user', [PublishingContractController::class, 'get_data_per_user'])->name('admin.publishing.contract.get_data_per_user')->middleware('can:view-contracts');
                });

                Route::prefix('{id}')->group(function () {
                    Route::get('view', [PublishingContractController::class, 'view'])->name('admin.publishing.contract.view')->middleware('can:view-contracts');                                                     // view raw contract PDF
                    Route::get('view-pdf', [PublishingContractController::class, 'view_uploaded'])->name('admin.publishing.contract.view_uploaded')->middleware('can:view-contracts');                                  // view uploaded contract PDF
                    Route::put('upload', [PublishingContractController::class, 'upload'])->middleware(['can:upload-contracts'])->name('admin.publishing.contract.upload');  // upload an existing contract
                    Route::delete('pdf', [PublishingContractController::class, 'delete_pdf'])->name('admin.publishing.contract.delete_pdf');
                    Route::delete('/', [PublishingContractController::class, 'destroy'])->middleware(['can:delete-contracts'])->name('admin.publishing.contract.destroy');        // delete a contract
                });
            });

            /**
             * Reporting
             */
            Route::prefix('reporting')->group(function () {
                Route::get('/', [PublishingReportingController::class, 'index'])->name('admin.publishing.reporting.index');
            });

            /**
             * Settlements
             */
            Route::prefix('transaction')->middleware(['can:view-transactions'])->group(function () {
                Route::get('/', [PublishingSettlementController::class, 'index'])->name('admin.publishing.settlement.index');
            });

            /**
             * Main features
             */
            // v1 admin publishing forms are closed; page routes redirect to v2.
            Route::get('/', fn () => redirect()->route('v2.admin.publishing.index'))->name('admin.publishing.index');

            Route::middleware(['can:create-publishing'])->group(function () {
                Route::get('/create', fn () => redirect()->route('v2.admin.publishing.create'))->name('admin.publishing.create');
                Route::post('/store', [PublishingController::class, 'store'])->name('admin.publishing.store');
            });

            Route::prefix('_ajax')->group(function () {
                Route::get('/search/{status}', [PublishingController::class, 'get_data'])->name('admin.publishing.get_data');
            });

            Route::prefix('signee')->group(function () {
                Route::get('{id}/resend', [PublishingController::class, 'resend'])->name('admin.publishing.signee.resend');
            });

            Route::prefix('{id}')->group(function () {
                Route::get('/', fn ($id) => redirect()->route('v2.admin.publishing.show', ['id' => $id]))->name('admin.publishing.show');
                Route::get('/edit', fn ($id) => redirect()->route('v2.admin.publishing.edit', ['id' => $id]))
                    ->middleware('can:edit-publishing')->name('admin.publishing.edit');
                Route::put('/', [\App\V2\Domains\Publishing\Controllers\Admin\PublishingSessionController::class, 'update'])
                    ->middleware(['can:edit-publishing', 'v2.admin-scope'])->name('admin.publishing.update');
                Route::put('upload/{type}', [PublishingController::class, 'upload'])->middleware(['can:upload-contracts'])->name('admin.publishing.upload');  // upload an existing contract
                Route::delete('{type}', [PublishingController::class, 'delete_pdf'])->name('admin.publishing.delete_pdf');

                Route::get('view/statement', [PublishingController::class, 'view_statement'])->name('admin.publishing.view_statement');
                Route::get('view/statement_pdf', [PublishingController::class, 'view_statement_pdf'])->name('admin.publishing.view_statement_pdf');
                Route::get('view/nuon', [PublishingController::class, 'view_nuon'])->name('admin.publishing.view_nuon');
                Route::get('view/nuon_pdf', [PublishingController::class, 'view_nuon_pdf'])->name('admin.publishing.view_nuon_pdf');

                // Status Action
                Route::middleware(['can:manage-publishing-status'])->group(function () {
                    Route::put('/approve', [PublishingController::class, 'approve'])->name('admin.publishing.approve');
                    Route::put('/reject', [PublishingController::class, 'reject'])->name('admin.publishing.reject');
                    Route::put('/sync-license', [SyncLicenseController::class, 'update'])->name('admin.publishing.sync_license');
                });
            });
        });

        // MCN
        Route::prefix('mcn')->middleware(['can:view-releases'])->group(function () {
            Route::get('/', [McnController::class, 'index'])->name('admin.mcn.index');
        });

        // User Management
        Route::prefix('users')->middleware(['can:view-users', \App\Http\Middleware\EnsureNotOutranked::class])->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('admin.users.index');
            Route::post('export', [UserController::class, 'exportUsers'])->name('admin.users.export');
            // Legacy URL: there is no staff-side customer creation form.
            Route::get('create', fn () => redirect()->route('admin.users.index'))->name('admin.users.create');
            Route::get('data/{status}', [UserController::class, 'get_data'])->name('admin.users.get_data');
            Route::get('{id}', [UserController::class, 'show'])->name('admin.users.show');

            // Impersonate
            Route::prefix('impersonate')->middleware(['can:impersonate-users'])->group(function () {
                Route::post('stop', [ImpersonateController::class, 'stop_impersonate'])->name('admin.impersonate.stop');
                Route::post('{id}', [ImpersonateController::class, 'impersonate'])->name('admin.impersonate');
            });

            Route::middleware(['can:edit-users'])->group(function () {
                // Identity
                Route::prefix('identity')->group(function () {
                    Route::put('/', [UserController::class, 'update_identity'])->name('admin.users.identity.update');
                    Route::delete('/', [UserController::class, 'delete_identity'])->name('admin.users.identity.delete');
                });

                Route::put('{id}', [UserController::class, 'update'])->name('admin.users.update');
                Route::get('{id}/edit', [UserController::class, 'edit'])->name('admin.users.edit');
                Route::put('{id}/rate', [UserController::class, 'update_rate'])->name('admin.users.update_rate');

            });

            Route::delete('{id}', [UserController::class, 'destroy'])->middleware(['can:delete-users'])->name('admin.users.destroy');

            // User status
            Route::prefix('{id}/status')->middleware(['can:manage-user-status'])->group(function () {
                Route::put('verify', [UserStatusController::class, 'verify'])->name('admin.users.verify');
                Route::put('verify_email', [UserStatusController::class, 'verify_email'])->name('admin.users.verify_email');
                Route::put('notify', [UserStatusController::class, 'notify'])->name('admin.users.notify');
                Route::put('block', [UserStatusController::class, 'block'])->name('admin.users.block');
                Route::put('unblock', [UserStatusController::class, 'unblock'])->name('admin.users.unblock');
                Route::put('revision', [UserStatusController::class, 'revision'])->name('admin.users.revision');
            });

            // User features
            Route::prefix('{id}/feature')->middleware(['can:manage-user-features'])->group(function () {
                Route::put('aggregator/enable', [UserStatusController::class, 'enable_aggregator'])->name('admin.users.aggregator.enable');
                Route::put('aggregator/disable', [UserStatusController::class, 'disable_aggregator'])->name('admin.users.aggregator.disable');
                Route::put('publishing/enable', [UserStatusController::class, 'enable_publishing'])->name('admin.users.publishing.enable');
                Route::put('publishing/disable', [UserStatusController::class, 'disable_publishing'])->name('admin.users.publishing.disable');
                Route::put('mcn/enable', [UserStatusController::class, 'enable_mcn'])->name('admin.users.mcn.enable');
                Route::put('mcn/disable', [UserStatusController::class, 'disable_mcn'])->name('admin.users.mcn.disable');
            });
        });

        Route::prefix('broadcast')->middleware(['can:broadcast'])->group(function () {
            Route::get('/', [BroadcastController::class, 'index'])->name('admin.broadcast.index');
            Route::get('create', [BroadcastController::class, 'create'])->name('admin.broadcast.create');
            Route::post('/', [BroadcastController::class, 'store'])->name('admin.broadcast.store');
            Route::get('{id}', [BroadcastController::class, 'show'])->name('admin.broadcast.show');
            Route::get('{id}/edit', [BroadcastController::class, 'edit'])->name('admin.broadcast.edit');
            Route::put('{id}', [BroadcastController::class, 'update'])->name('admin.broadcast.update');
            Route::post('{id}/send', [BroadcastController::class, 'send'])->name('admin.broadcast.send');
            Route::delete('{id}', [BroadcastController::class, 'destroy'])->name('admin.broadcast.destroy');

            Route::get('_ajax/data', [BroadcastController::class, 'get_data'])->name('admin.broadcast.get_data');
        });

        Route::prefix('announcement')->middleware(['can:broadcast'])->group(function () {
            Route::get('/', [AnnouncementController::class, 'index'])->name('admin.announcement.index');
            Route::get('create', [AnnouncementController::class, 'create'])->name('admin.announcement.create');
            Route::post('/', [AnnouncementController::class, 'store'])->name('admin.announcement.store');
            Route::get('{id}/edit', [AnnouncementController::class, 'edit'])->name('admin.announcement.edit');
            Route::put('{id}', [AnnouncementController::class, 'update'])->name('admin.announcement.update');
            Route::delete('{id}', [AnnouncementController::class, 'destroy'])->name('admin.announcement.destroy');

            Route::get('_ajax/data', [AnnouncementController::class, 'get_data'])->name('admin.announcement.get_data');
        });

        // Logging
        Route::prefix('logactivity')->middleware(['can:view-logging'])->group(function () {
            Route::get('/', [LogActivityController::class, 'index'])->name('admin.logactivity.index');
            Route::get('search', [LogActivityController::class, 'get_data'])->name('admin.logactivity.get_data');
            Route::get('{id}', [LogActivityController::class, 'show'])->name('admin.logactivity.show');
            Route::delete('/', [LogActivityController::class, 'clear'])->middleware('can:delete-logs')->name('admin.logactivity.clear');
        });

        // Automation
        Route::prefix('automation')->middleware(['can:manage-automation'])->group(function () {
            Route::get('/', [AutomationController::class, 'index'])->name('admin.automation.index');
            Route::post('{id}/retry', [AutomationController::class, 'retry'])->name('admin.automation.retry');
            Route::post('{id}/retry_batch', [AutomationController::class, 'retry_batch'])->name('admin.automation.retry_batch');
            Route::delete('{type}/{id}', [AutomationController::class, 'destroy'])->whereIn('type', ['batch', 'job', 'failed'])->name('admin.automation.destroy');
        });

        // Admin Roles and Permissions
        Route::prefix('user-roles')->middleware(['can:view-roles'])->group(function () {
            Route::get('/', [UserRolesController::class, 'index'])->name('admin.user-roles.index');
            Route::middleware(['can:manage-roles'])->group(function () {
                Route::get('create', [UserRolesController::class, 'create'])->name('admin.user-roles.create');
                Route::post('/', [UserRolesController::class, 'store'])->name('admin.user-roles.store');
                Route::get('{id}/edit', [UserRolesController::class, 'edit'])->name('admin.user-roles.edit');
                Route::put('{id}', [UserRolesController::class, 'update'])->name('admin.user-roles.update');
                Route::delete('{id}', [UserRolesController::class, 'destroy'])->name('admin.user-roles.destroy');
            });

            Route::prefix('admin')->group(function () {
                Route::post('store', [UserAdminController::class, 'store'])->name('admin.user-admin.store');
                Route::delete('{id}/revoke', [UserAdminController::class, 'revoke'])->name('admin.user-admin.revoke');
            });
        });

    });
});
