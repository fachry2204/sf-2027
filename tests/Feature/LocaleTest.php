<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The UI language is a cookie the server sets and reads. Anything but a
 * supported value is ignored, so English stays the default.
 */
class LocaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Probe inside the web group: reports what SetLocale decided.
        Route::middleware('web')->get('/_test/locale', fn () => [
            'app' => app()->getLocale(),
            'carbon' => Carbon::getLocale(),
        ]);
    }

    public function test_defaults_to_english_without_cookie(): void
    {
        $this->get('/_test/locale')->assertExactJson(['app' => 'en', 'carbon' => 'en']);
    }

    public function test_visitors_without_a_choice_get_the_configured_language(): void
    {
        config(['app.ui_locale' => 'id']);
        $this->get('/_test/locale')->assertExactJson(['app' => 'id', 'carbon' => 'id']);
    }

    public function test_cookie_switches_app_and_carbon_locale(): void
    {
        $this->withCookie('locale', 'id')
            ->get('/_test/locale')
            ->assertExactJson(['app' => 'id', 'carbon' => 'id']);
    }

    public function test_unsupported_cookie_value_is_ignored(): void
    {
        $this->withCookie('locale', 'fr')->get('/_test/locale')->assertJsonPath('app', 'en');
    }

    public function test_switch_sets_cookie_and_returns_to_the_page(): void
    {
        $this->from('/login')
            ->post('/locale', ['locale' => 'id'])
            ->assertRedirect('/login')
            ->assertCookie('locale', 'id');
    }

    public function test_switch_rejects_unsupported_locale(): void
    {
        $this->from('/login')
            ->post('/locale', ['locale' => 'fr'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('locale')
            ->assertCookieMissing('locale');
    }
}
