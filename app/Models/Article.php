<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

class Article extends Model
{
    protected $fillable = ['title', 'slug', 'excerpt', 'body', 'published_at'];

    protected $casts = ['published_at' => 'datetime'];

    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** For public pages that must still load before the articles table is migrated. */
    public static function latestPublished(int $limit)
    {
        try {
            return static::published()->orderByDesc('published_at')->limit($limit)->get();
        } catch (QueryException $e) {
            return collect();
        }
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 150, '') ?: 'artikel';
        for ($slug = $base, $n = 2; static::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** The search result summary writes itself when left empty. */
    protected static function booted(): void
    {
        static::saving(function (Article $article) {
            if (in_array(trim((string) $article->excerpt), ['', '-'], true)) {
                $article->excerpt = Str::limit($article->text(), 152);
            }
        });
    }

    /** The body as plain text. */
    public function text(): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($this->html()), ENT_QUOTES)));
    }

    public function words(): int
    {
        return count(preg_split('/\s+/u', $this->text(), -1, PREG_SPLIT_NO_EMPTY));
    }

    /** At 200 words a minute. */
    public function minutes(): int
    {
        return max(1, (int) ceil($this->words() / 200));
    }

    /** Built-in illustrations in public/images/articles, matched on words in the title. */
    private const ILLUSTRATIONS = [
        'split' => 'split-sheet-lagu-untuk-pencipta',
        'royalt' => 'dari-mana-royalti-musik-berasal',
        'publishing|hak cipta|pencipta' => 'apa-itu-publishing-musik',
        'jadwal|promosi|dikenal|pendengar' => 'menyiapkan-jadwal-rilis-lagu',
        'rilis|spotify|unggah' => 'cara-merilis-lagu-ke-spotify-dan-platform-lain',
    ];

    public function uploadPath(): string
    {
        return public_path("images/articles/upload/{$this->id}.jpg");
    }

    /** The uploaded picture, else the illustration that fits the title, so no article is bare. */
    public function imageUrl(): string
    {
        if (is_file($this->uploadPath())) {
            return asset("images/articles/upload/{$this->id}.jpg").'?v='.filemtime($this->uploadPath());
        }
        $name = is_file(public_path("images/articles/{$this->slug}.jpg")) ? $this->slug : null;
        foreach (self::ILLUSTRATIONS as $words => $illustration) {
            $name ??= preg_match("~{$words}~i", $this->title) ? $illustration : null;
        }

        return asset('images/articles/'.($name ?? 'apa-itu-aggregator-musik').'.jpg');
    }

    /** Re-encodes an upload as a 1200x630 JPEG (cropped to the middle), which also drops anything hidden in the file. */
    public function saveImage(string $source): void
    {
        $image = @imagecreatefromstring(file_get_contents($source));
        if (! $image) {
            throw new \RuntimeException(__('Gambar tidak bisa dibaca. Coba file JPG atau PNG lain.'));
        }
        [$w, $h] = [imagesx($image), imagesy($image)];
        $cw = (int) min($w, round($h * 1200 / 630));
        $ch = (int) min($h, round($w * 630 / 1200));
        $out = imagecreatetruecolor(1200, 630);
        imagefill($out, 0, 0, imagecolorallocate($out, 15, 12, 14));
        imagecopyresampled($out, $image, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), 1200, 630, $cw, $ch);
        if (! is_dir(dirname($this->uploadPath()))) {
            mkdir(dirname($this->uploadPath()), 0755, true);
        }
        imagejpeg($out, $this->uploadPath(), 85);
    }

    /** Markdown to HTML; raw HTML in the text is shown as text, never run. */
    public function html(): string
    {
        return Str::markdown($this->body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
