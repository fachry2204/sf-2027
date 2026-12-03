<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use Tests\TestCase;

/** Fails the suite when v2 source uses a key the catalogs lack (see i18n:missing). */
class I18nCatalogTest extends TestCase
{
    public function test_v2_source_has_no_missing_indonesian_keys(): void
    {
        $this->artisan('i18n:missing', ['--locale' => 'id'])->assertSuccessful();
    }

    /** A context key must never reach the screen as "Release|step". */
    public function test_context_keys_resolve_to_plain_text_in_both_locales(): void
    {
        $english = json_decode(file_get_contents(lang_path('en.json')), true);

        foreach (['en', 'id'] as $locale) {
            App::setLocale($locale);
            foreach (array_keys($english) as $key) {
                $this->assertStringNotContainsString('|', __($key), "{$locale}: {$key}");
            }
        }
    }
}
