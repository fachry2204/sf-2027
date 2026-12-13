<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;

use App\Models\User\User;
use App\V2\Domains\Common\Services\AdminScope;
use App\V2\Domains\Publishing\Services\SubjectResolver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request: AdminScope answers "was this request served by
        // the admin surface", which MarkAdminScope sets on those routes only.
        $this->app->singleton(AdminScope::class);

        // One instance per request so the owner of a given profile is resolved
        // once: validation, the sheet listing and the ownership guards all ask
        // the same question during a single save.
        $this->app->singleton(SubjectResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        Gate::before(function ($user, string $ability) {
            return $user->hasPermission($ability) ? true : null;
        });

        Gate::define('admin', function () {
            return auth()->user()->roles()->count() > 0 ? true : false;
        });

        Gate::define('customer', function () {
            return current_user()->profile ? true : false;
        });

        Gate::define('customer.verified', function () {
            return current_user()->profile && current_user()->profile->status == 'verified';
        });

        Auth::viaRequest('impersonate', function () {
            if (Session::has('impersonate')) {
                return User::find(Session::get('impersonate'));
            }

            return Auth::guard()->user();
        });


        // v2 policies
        Gate::policy(\App\V2\Domains\Aggregator\Models\Release::class, \App\V2\Domains\Aggregator\Policies\AggregatorPolicy::class);

        // Registered on the v2 class only: v1's App\Models\Publishing\Publishing is
        // a different class and keeps its current behaviour. The observer is the
        // single place a completed request acquires its recording record, so that
        // admin approval and a raw status write produce the same result.
        \App\V2\Domains\Publishing\Models\Publishing::observe(
            \App\V2\Domains\Publishing\Observers\PublishingObserver::class
        );

        // WhatsApp, SMTP and FTP values saved under Admin > Settings override .env.
        app(\App\Services\IntegrationSettings::class)->apply();
    }
}
