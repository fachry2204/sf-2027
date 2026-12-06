<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value platform settings. Secrets are encrypted by the caller (see GeminiService). */
class Setting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = ['key', 'value'];

    public static function read(string $key, ?string $default = null): ?string
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    public static function write(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
