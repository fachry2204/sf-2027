<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Talks to Google Gemini from the server only: the key never reaches the browser or the logs.
 */
class GeminiService
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';

    public function key(): ?string
    {
        $stored = Setting::read('gemini_key');
        if (!$stored) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable) {
            return null; // key saved under another APP_KEY: treat as not set
        }
    }

    public function enabled(): bool
    {
        return Setting::read('gemini_enabled', '0') === '1';
    }

    public function configured(): bool
    {
        return $this->enabled() && $this->key() !== null;
    }

    public function model(): string
    {
        return Setting::read('gemini_model', self::DEFAULT_MODEL);
    }

    public function dailyLimit(): int
    {
        return max(1, (int) Setting::read('gemini_daily_limit', '20'));
    }

    public function usedToday(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    public function maskedKey(): ?string
    {
        $key = $this->key();

        return $key ? substr($key, 0, 4).str_repeat('•', 18).substr($key, -4) : null;
    }

    /** Ask for a JSON answer; returns the decoded array. Throws RuntimeException with a message safe to show. */
    public function generateJson(string $system, string $prompt, ?string $model = null): array
    {
        $key = $this->key();
        if (!$key) {
            throw new RuntimeException(__('AI is not configured. Add the Gemini API key in Settings.'));
        }
        if ($this->usedToday() >= $this->dailyLimit()) {
            throw new RuntimeException(__('Daily AI request limit reached.'));
        }

        $model = $model ?: $this->model();
        $response = Http::withHeaders(['x-goog-api-key' => $key])->timeout(90)->acceptJson()
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.4],
            ]);

        Cache::put($this->counterKey(), $this->usedToday() + 1, now()->endOfDay());

        if ($response->failed()) {
            // Google's message can name the key's project; show only the status class.
            throw new RuntimeException(__('Gemini request failed (:status). Check the key and model in Settings.', ['status' => $response->status()]));
        }
        $text = $response->json('candidates.0.content.parts.0.text');
        $data = is_string($text) ? json_decode($text, true) : null;
        if (!is_array($data)) {
            throw new RuntimeException(__('Gemini returned an unreadable answer. Try again.'));
        }

        return $data;
    }

    public function test(string $model): void
    {
        $this->generateJson('Reply with JSON only.', 'Return {"ok": true}.', $model);
    }

    private function counterKey(): string
    {
        return 'gemini:requests:'.now()->toDateString();
    }
}
