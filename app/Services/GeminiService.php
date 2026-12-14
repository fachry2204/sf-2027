<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Writes article drafts with Google Gemini, from the server only: the key never reaches the browser or the logs. */
class GeminiService
{
    private const API = 'https://generativelanguage.googleapis.com/v1beta/';

    public const DAILY_LIMIT = 20;

    public function key(): ?string
    {
        try {
            $stored = Setting::read('gemini_key');

            return $stored ? Crypt::decryptString($stored) : null;
        } catch (\Throwable) {
            return null; // saved under another APP_KEY, or no settings table: treat as not set
        }
    }

    /** Empty until one has been detected or typed in. */
    public function model(): string
    {
        return (string) Setting::read('gemini_model', '');
    }

    /**
     * Text models this key can use, best first. Google retires names, so ask instead of hard coding one.
     *
     * @return list<string>
     *
     * @throws RuntimeException
     */
    public function available(): array
    {
        $response = $this->send(fn ($http) => $http->get(self::API.'models', ['pageSize' => 1000]));
        if ($response->failed()) {
            throw $this->refused($response->status());
        }
        $rank = [];
        foreach ($response->json('models', []) as $model) {
            $name = preg_replace('~^models/~', '', $model['name'] ?? '');
            // Flash text models only: they have the free quota. Image, speech and live variants cannot write.
            if (! in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true)
                || ! preg_match('~^gemini-.*flash~', $name) || preg_match('~image|tts|audio|live|embedding~', $name)) {
                continue;
            }
            preg_match('~^gemini-(\d+(?:\.\d+)?)~', $name, $version);
            // Google's "latest" alias first, then stable before preview, full before lite, newest first.
            $rank[$name] = [$name === 'gemini-flash-latest', ! preg_match('~preview|exp~', $name), ! str_contains($name, 'lite'), (float) ($version[1] ?? 0)];
        }
        uasort($rank, fn ($a, $b) => $b <=> $a);

        return array_keys($rank);
    }

    /** Saves and returns the best model for this key. */
    public function detect(): string
    {
        $best = $this->available()[0] ?? throw new RuntimeException(__('API key ini tidak memiliki model teks yang bisa dipakai.'));
        Setting::write('gemini_model', $best);

        return $best;
    }

    /**
     * A realistic photo for an article, as image bytes. Image models are looked up like the text ones.
     *
     * @throws RuntimeException with a message safe to show
     */
    public function image(string $title): string
    {
        if (! $this->key()) {
            throw new RuntimeException(__('Isi API key Gemini terlebih dahulu.'));
        }
        $counter = 'gemini.images.'.today()->toDateString();
        if ((int) Cache::get($counter, 0) >= self::DAILY_LIMIT) {
            throw new RuntimeException(__('Batas :n gambar per hari sudah tercapai.', ['n' => self::DAILY_LIMIT]));
        }
        $list = $this->send(fn ($http) => $http->get(self::API.'models', ['pageSize' => 1000]));
        if ($list->failed()) {
            throw $this->refused($list->status());
        }
        $models = collect($list->json('models', []))
            ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
            ->map(fn ($m) => preg_replace('~^models/~', '', $m['name'] ?? ''))
            ->filter(fn ($name) => preg_match('~^gemini-.*image~', $name))
            // Flash before pro (cheaper), stable before preview, newest first.
            ->sortByDesc(fn ($name) => [str_contains($name, 'flash'), ! str_contains($name, 'preview'), (float) preg_replace('~^gemini-([\d.]+).*~', '$1', $name)])
            ->values();
        if ($models->isEmpty()) {
            throw new RuntimeException(__('API key ini tidak memiliki model pembuat gambar.'));
        }
        Cache::put($counter, (int) Cache::get($counter, 0) + 1, now()->endOfDay());
        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => self::imagePrompt($title)]]]],
            'generationConfig' => ['responseModalities' => ['TEXT', 'IMAGE'], 'imageConfig' => ['aspectRatio' => '16:9']],
        ];
        foreach ($models->take(3) as $model) {
            $response = $this->send(fn ($http) => $http->post(self::API.'models/'.rawurlencode($model).':generateContent', $payload));
            if ($response->status() !== 404) {
                break;
            }
        }
        if ($response->status() === 429) {
            throw new RuntimeException(__('Kuota gambar Gemini habis. Pembuatan gambar biasanya perlu API key dengan penagihan aktif.'));
        }
        if ($response->failed()) {
            throw $this->refused($response->status());
        }
        $data = collect($response->json('candidates.0.content.parts', []))->pluck('inlineData.data')->filter()->first();

        return (is_string($data) ? base64_decode($data, true) : false)
            ?: throw new RuntimeException(__('Gemini tidak mengirim gambar. Coba lagi.'));
    }

    /**
     * A plain text answer to a chat.
     *
     * @param  list<array{role: string, parts: list<array{text: string}>}>  $contents
     *
     * @throws RuntimeException with a message safe to show
     */
    public function chat(string $system, array $contents, ?string $fast = null): string
    {
        if (! $this->key()) {
            throw new RuntimeException(__('Isi API key Gemini terlebih dahulu.'));
        }
        $response = $this->generate([
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => 0.2],
        ], $fast);

        return trim((string) collect($response->json('candidates.0.content.parts', []))->pluck('text')->implode(''));
    }

    /** $fast is tried first; the configured model answers if Google refuses it. */
    private function generate(array $payload, ?string $fast = null): \Illuminate\Http\Client\Response
    {
        $ask = fn (string $model) => $this->send(fn ($http) => $http->post(self::API.'models/'.rawurlencode($model).':generateContent', $payload));

        if ($fast && ($response = $ask($fast))->successful()) {
            return $response;
        }
        $model = $this->model() ?: $this->detect();
        $response = $ask($model);
        // 404: the saved name is gone for this key. Some listed names are gone too, so try the next few.
        if ($response->status() === 404) {
            foreach (array_slice(array_values(array_diff($this->available(), [$model])), 0, 3) as $next) {
                $response = $ask($next);
                if ($response->successful()) {
                    Setting::write('gemini_model', $next);
                }
                if ($response->status() !== 404) {
                    break;
                }
            }
        }
        if ($response->failed()) {
            throw $this->refused($response->status());
        }

        return $response;
    }

    private function send(\Closure $request): \Illuminate\Http\Client\Response
    {
        try {
            return $request(Http::withHeaders(['x-goog-api-key' => (string) $this->key()])->timeout(90)->acceptJson());
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException(__('Gemini tidak bisa dihubungi. Coba lagi.'));
        }
    }

    /** Google's own message can name the key's project, so only the status is used. */
    private function refused(int $status): RuntimeException
    {
        return new RuntimeException(match ($status) {
            400, 401, 403 => __('API key ditolak Google (:status). Periksa atau buat ulang kuncinya.', ['status' => $status]),
            429 => __('Kuota Gemini habis. Tunggu beberapa saat lalu coba lagi.'),
            default => __('Gemini menolak permintaan (:status). Coba lagi nanti.', ['status' => $status]),
        });
    }

    /** The writing rules, shared by the API call and the prompt copied by hand. */
    private const ARTICLE_RULES = 'Kamu penulis konten SEO berbahasa Indonesia untuk SoundFresh, aggregator dan publishing musik. '
        .'Tulis artikel yang berguna bagi musisi, 600 sampai 900 kata, bahasa yang jelas. '
        .'Jangan mengarang angka, harga, statistik, kutipan, nama orang, atau fitur SoundFresh. '
        .'Jika kata kunci kosong, pilih sendiri 5 sampai 8 frasa yang dicari musisi untuk topik itu, dan pakai secara wajar di judul, ringkasan, dan isi. ';

    /** For pasting into the Gemini app when the API cannot be used. */
    public static function articlePrompt(string $topic, string $keywords): string
    {
        return self::ARTICLE_RULES."\n\nTopik: {$topic}\nKata kunci: {$keywords}\n\n"
            .'Susun jawabannya: Judul (maksimal 70 karakter), Ringkasan (maksimal 155 karakter), Kata kunci (dipisah koma), '
            .'lalu Isi artikel dengan beberapa subjudul, tanpa mengulang judul.';
    }

    public static function topicsPrompt(): string
    {
        return 'Hari ini '.now()->locale('id')->translatedFormat('j F Y').'. Rekomendasikan 8 topik artikel yang sedang banyak dicari musisi Indonesia '
            .'seputar aggregator musik, publishing musik, streaming, dan peraturan terbaru platform (Spotify, Apple Music, YouTube, TikTok). '
            .'Jawab hanya daftar judul topik dalam bahasa Indonesia, satu per baris, tanpa nomor dan tanpa penjelasan.';
    }

    /** Used when Gemini cannot be asked. General subjects, not this week's news. */
    private const EVERGREEN_TOPICS = [
        'Cara memilih aggregator musik untuk merilis lagu pertama',
        'Apa itu publishing musik dan kenapa pencipta lagu membutuhkannya',
        'Dari mana royalti streaming berasal dan kapan cair',
        'Cara menambah stream lagu tanpa melanggar aturan platform',
        'Stream palsu: risiko lagu diturunkan dan royalti ditahan',
        'Menyiapkan jadwal rilis agar lagu bisa masuk playlist',
        'Aturan cover lagu dan sampel sebelum merilis di platform',
        'Split sheet: membagi hak cipta lagu yang dibuat bersama',
    ];

    /**
     * Topic ideas, from the best source that answers: Gemini with Google Search, Gemini alone, then the built-in list.
     *
     * @return array{source: string, topics: list<string>}
     */
    public function topics(): array
    {
        if ($this->key()) {
            try {
                $url = self::API.'models/'.rawurlencode($this->model() ?: $this->detect()).':generateContent';
                $ask = ['contents' => [['role' => 'user', 'parts' => [['text' => self::topicsPrompt()]]]]];
                foreach (['search' => $ask + ['tools' => [['google_search' => (object) []]]], 'model' => $ask] as $source => $payload) {
                    $response = $this->send(fn ($http) => $http->post($url, $payload));
                    $text = collect($response->successful() ? $response->json('candidates.0.content.parts', []) : [])->pluck('text')->implode('');
                    $topics = collect(preg_split('/\R/u', $text))
                        ->map(fn ($line) => trim(preg_replace('/^\s*(?:\d+[.)]|[-*•])\s*/u', '', $line), " \t\"*#"))
                        ->filter(fn ($line) => mb_strlen($line) >= 15 && mb_strlen($line) <= 150 && ! str_ends_with($line, ':'))
                        ->take(8)->values()->all();
                    if ($topics) {
                        return compact('source', 'topics');
                    }
                }
            } catch (RuntimeException) {
                // fall through to the built-in list
            }
        }

        return ['source' => 'list', 'topics' => self::EVERGREEN_TOPICS];
    }

    public static function imagePrompt(string $title): string
    {
        return "Buatkan gambar yang realistis sesuai dengan judul artikel ini: \"{$title}\". "
            .'Gaya foto asli dengan pencahayaan alami, suasana musik di Indonesia, format lanskap 16:9. '
            .'Tanpa tulisan, huruf, logo, atau watermark. Jangan menampilkan tokoh terkenal.';
    }

    /**
     * @return array{title: string, excerpt: string, body: string, keywords: string}
     *
     * @throws RuntimeException with a message safe to show
     */
    public function article(string $topic, string $keywords): array
    {
        $key = $this->key();
        if (! $key) {
            throw new RuntimeException(__('Isi API key Gemini terlebih dahulu.'));
        }
        $counter = 'gemini.articles.'.today()->toDateString();
        if ((int) Cache::get($counter, 0) >= self::DAILY_LIMIT) {
            throw new RuntimeException(__('Batas :n artikel per hari sudah tercapai.', ['n' => self::DAILY_LIMIT]));
        }

        $system = self::ARTICLE_RULES
            .'Jawab hanya JSON: {"title": maksimal 70 karakter, "excerpt": maksimal 155 karakter, "keywords": kata kunci yang dipakai, dipisah koma, "body": Markdown dengan beberapa subjudul "##", tanpa judul utama}.';
        Cache::put($counter, (int) Cache::get($counter, 0) + 1, now()->endOfDay());

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => "Topik: {$topic}\nKata kunci: {$keywords}"]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.7],
        ];
        $response = $this->generate($payload);

        $data = json_decode((string) $response->json('candidates.0.content.parts.0.text'), true);
        foreach (['title', 'excerpt', 'body'] as $field) {
            if (! is_string($data[$field] ?? null) || trim($data[$field]) === '') {
                throw new RuntimeException(__('Jawaban Gemini tidak lengkap. Coba lagi.'));
            }
        }

        return [
            'title' => mb_substr(trim($data['title']), 0, 150),
            'excerpt' => mb_substr(trim($data['excerpt']), 0, 300),
            'body' => trim($data['body']),
            // Optional in the answer: the article derives its own when this is empty.
            'keywords' => mb_substr(trim(implode(', ', (array) ($data['keywords'] ?? '')) ?: $keywords), 0, 300),
        ];
    }
}
