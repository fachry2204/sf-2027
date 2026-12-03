<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

/**
 * Lists translation keys used in v2 source but absent from a JSON catalog.
 *
 * Keys are the English source text, so editing copy silently orphans its
 * translation — the UI falls back to English and nothing fails. This makes
 * that visible. Only literal keys are seen: t(variable) is invisible here by
 * design, which is why the conventions forbid computed keys.
 */
class I18nMissingKeys extends Command
{
    protected $signature = 'i18n:missing {--locale=id : Catalog to check (resources/lang/{locale}.json)}';

    protected $description = 'Report translation keys used in v2 source that the JSON catalog lacks';

    /** t('…') / t("…") in the React tree. */
    private const JS_CALL = '/\bt\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s';

    /** __('…'), @lang('…'), trans('…') in PHP and Blade. */
    private const PHP_CALL = '/(?:\b__|@lang|\btrans)\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s';

    /** Group keys (songwriter.roles.author, validation.attributes.x) live in PHP files, not JSON. */
    private const GROUP_KEY = '/^[a-z0-9_-]+(\.[a-z0-9_*-]+)+$/i';

    public function handle(): int
    {
        $locale = $this->option('locale');
        $path = lang_path("{$locale}.json");

        if (! is_file($path)) {
            $this->error("Catalog not found: {$path}");

            return self::FAILURE;
        }

        $catalog = $this->load($path);
        // Context keys ("Release|step") must also resolve to English text.
        $english = is_file(lang_path('en.json')) ? $this->load(lang_path('en.json')) : [];
        $groups = collect(glob(lang_path('*/*.php')))
            ->map(fn ($file) => strtolower(basename($file, '.php')))
            ->unique()
            ->all();

        $missing = [];
        foreach ($this->sources() as [$finder, $pattern]) {
            foreach ($finder as $file) {
                preg_match_all($pattern, $file->getContents(), $matches);
                foreach ($matches[2] as $raw) {
                    $key = stripslashes($raw);
                    if (preg_match(self::GROUP_KEY, $key)) {
                        continue;
                    }
                    $where = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                    if (! array_key_exists($key, $catalog)) {
                        $missing[$key][] = $where;
                    }
                    // A key missing from en.json falls through to the group loader; one
                    // named like a lang file ("Songwriter" → songwriter.php, case-folded on
                    // Windows) then returns that file's array and breaks {{ }} rendering.
                    $collides = in_array(strtolower($key), $groups, true);
                    if ((str_contains($key, '|') || $collides) && ! array_key_exists($key, $english)) {
                        $missing["{$key}  (en.json)"][] = $where;
                    }
                }
            }
        }

        if ($missing === []) {
            $this->info("No missing '{$locale}' keys.");

            return self::SUCCESS;
        }

        $this->table(['Key', 'Used in'], collect($missing)
            ->map(fn ($files, $key) => [$key, implode("\n", array_unique($files))])
            ->values()
            ->all());
        $this->error(count($missing) . ' key(s) missing');

        return self::FAILURE;
    }

    /** @return array<string, string> */
    private function load(string $path): array
    {
        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array{Finder, string}> */
    private function sources(): array
    {
        $views = resource_path('views');

        return [
            [Finder::create()->files()->in(resource_path('react'))->name(['*.ts', '*.tsx']), self::JS_CALL],
            // Notifications are deferred (DI-6); their keys are not this catalog's job yet.
            [Finder::create()->files()->in(app_path('V2'))->notPath('Notifications')->name('*.php'), self::PHP_CALL],
            // Thrown from v2 code, though they live outside app/V2.
            [Finder::create()->files()->in(app_path('Exceptions/Publishing'))->name('*.php'), self::PHP_CALL],
            [Finder::create()->files()->in("{$views}/v2")->name('*.blade.php'), self::PHP_CALL],
            // v2 pages that live outside views/v2. sign-v2 is excluded until its own plan.
            [Finder::create()->files()->in($views)->path(['admin', 'customer'])->name('*-v2.blade.php'), self::PHP_CALL],
            [Finder::create()->files()->in($views)->path(['customer/releases', 'customer/publishing'])->name('wizard.blade.php'), self::PHP_CALL],
            [Finder::create()->files()->in("{$views}/layouts")->name('locale-toggle.blade.php'), self::PHP_CALL],
        ];
    }
}
