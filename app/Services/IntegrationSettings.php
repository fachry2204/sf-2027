<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp, SMTP and FTP credentials stored in app_settings and laid over config at boot.
 * A blank stored value falls back to .env. Secrets are encrypted with APP_KEY and never sent to the browser.
 */
class IntegrationSettings
{
    private const CACHE_KEY = 'integration_settings';

    /** section => [field => [config key, type]]; type: text|int|bool|secret */
    public const FIELDS = [
        'wa' => [
            'url' => ['services.whatsapp.url', 'text'],
            'number' => ['services.whatsapp.number', 'text'],
            'token' => ['services.whatsapp.token', 'secret'],
            'verify_ssl' => ['services.whatsapp.verify_ssl', 'bool'],
        ],
        'mail' => [
            'host' => ['mail.mailers.smtp.host', 'text'],
            'port' => ['mail.mailers.smtp.port', 'int'],
            'username' => ['mail.mailers.smtp.username', 'text'],
            'password' => ['mail.mailers.smtp.password', 'secret'],
            'from_address' => ['mail.from.address', 'text'],
            'from_name' => ['mail.from.name', 'text'],
        ],
        'ftp' => [
            'host' => ['filesystems.disks.ftp.host', 'text'],
            'port' => ['filesystems.disks.ftp.port', 'int'],
            'root' => ['filesystems.disks.ftp.root', 'text'],
            'username' => ['filesystems.disks.ftp.username', 'text'],
            'password' => ['filesystems.disks.ftp.password', 'secret'],
            'ssl' => ['filesystems.disks.ftp.ssl', 'bool'],
            'passive' => ['filesystems.disks.ftp.passive', 'bool'],
        ],
    ];

    /** Lays stored values over config. Called once per request from AppServiceProvider::boot(). */
    public function apply(): void
    {
        try {
            // Only the encrypted form is cached, so the cache file holds no plain secrets.
            $stored = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()
                ->where(fn ($q) => $q->where('key', 'like', 'wa.%')->orWhere('key', 'like', 'mail.%')->orWhere('key', 'like', 'ftp.%'))
                ->pluck('value', 'key')->all());
        } catch (\Throwable $e) {
            return; // table missing during install or DB down: keep .env values
        }

        foreach (array_keys(self::FIELDS) as $section) {
            $this->overlay($section, $this->values($section, $stored));
        }

        if (($stored['mail.host'] ?? '') !== '') {
            config(['mail.default' => 'smtp']);
        }
    }

    /** Puts values on config for this request only (used by apply and by the connection test). */
    public function overlay(string $section, array $values): void
    {
        foreach (self::FIELDS[$section] as $field => [$configKey, $type]) {
            $value = $values[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            config([$configKey => match ($type) {
                'int' => (int) $value,
                'bool' => $value === '1' || $value === true,
                default => $value,
            }]);
        }
    }

    /** Decrypted stored values of one section; secrets that cannot be decrypted count as blank. */
    public function values(string $section, ?array $stored = null): array
    {
        $stored ??= $this->stored();
        $out = [];
        foreach (self::FIELDS[$section] as $field => [, $type]) {
            $value = $stored["{$section}.{$field}"] ?? null;
            if ($type === 'secret' && $value !== null && $value !== '') {
                try {
                    $value = Crypt::decryptString($value);
                } catch (DecryptException $e) {
                    Log::warning('Integration secret cannot be decrypted (APP_KEY changed?).', ['key' => "{$section}.{$field}"]);
                    $value = null;
                }
            }
            $out[$field] = $value;
        }

        return $out;
    }

    /** Values for the form: secrets replaced by whether one is stored. */
    public function forForm(string $section): array
    {
        $values = $this->values($section);
        foreach (self::FIELDS[$section] as $field => [$configKey, $type]) {
            if ($type === 'secret') {
                $values[$field] = ($values[$field] ?? '') !== '';
            }
            $values["{$field}_env"] = $type === 'secret' ? null : config($configKey);
        }

        return $values;
    }

    /**
     * Saves one section. A blank secret keeps the stored one unless $removeSecret is set.
     * Returns the names of the fields that changed (never their values).
     */
    public function save(string $section, array $input, bool $removeSecret = false): array
    {
        $current = $this->values($section);
        $changed = [];
        foreach (self::FIELDS[$section] as $field => [, $type]) {
            $new = $input[$field] ?? null;
            if ($type === 'bool') {
                $new = $new ? '1' : '0';
            } elseif ($type === 'secret') {
                if ($removeSecret) {
                    $new = null;
                } elseif ($new === null || $new === '') {
                    continue;
                }
            } else {
                $new = ($new === null || $new === '') ? null : trim((string) $new);
            }

            if ((string) $new === (string) ($current[$field] ?? '')) {
                continue;
            }
            Setting::write("{$section}.{$field}", $type === 'secret' && $new !== null ? Crypt::encryptString($new) : $new);
            $changed[] = $field;
        }
        Cache::forget(self::CACHE_KEY);

        return $changed;
    }

    /** Stored values merged with the form input, for testing a connection before saving. */
    public function merged(string $section, array $input): array
    {
        $values = $this->values($section);
        foreach (self::FIELDS[$section] as $field => [, $type]) {
            if ($type === 'bool') {
                $values[$field] = ! empty($input[$field]) ? '1' : '0';
            } elseif (($input[$field] ?? '') !== '' || $type !== 'secret') {
                $values[$field] = isset($input[$field]) ? trim((string) $input[$field]) : null;
            }
        }

        return $values;
    }

    private function stored(): array
    {
        return Setting::query()->where('key', 'like', '%.%')->pluck('value', 'key')->all();
    }
}
