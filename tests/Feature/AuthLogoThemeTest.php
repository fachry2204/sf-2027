<?php

namespace Tests\Feature;

use Tests\TestCase;

class AuthLogoThemeTest extends TestCase
{
    public function test_login_form_logo_has_a_light_and_a_dark_variant(): void
    {
        $html = $this->withoutVite()->get('/login')->assertOk()->getContent();

        preg_match('/<a class="login-brand".*?<\/a>/s', $html, $brand);
        $this->assertStringContainsString('theme-logo-light', $brand[0] ?? '');
        $this->assertStringContainsString('theme-logo-dark', $brand[0] ?? '');
    }

    public function test_static_auth_pages_use_the_theme_aware_logo(): void
    {
        foreach (['/kebijakan-privasi', '/ketentuan-layanan'] as $url) {
            $this->withoutVite()->get($url)->assertOk()->assertSee('theme-logo-dark', false);
        }
    }
}
