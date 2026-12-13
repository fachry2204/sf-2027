<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Setting;
use App\Models\User\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Needs a migrated soundfresh_test_* database. */
class LandingArticleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_admins_generate_and_drafts_stay_private_until_published(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
            'title' => 'Cara Rilis Lagu Uji', 'excerpt' => 'Ringkasan uji', 'keywords' => ['rilis lagu uji', 'distribusi musik uji'], 'body' => "## Langkah\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))",
        ])]]]]]])]);

        $this->actingAs(User::factory()->create())->post(route('admin.articles.generate'), ['topic' => 'x'])->assertForbidden();

        Gate::before(fn () => true);
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('admin.articles.key'), ['gemini_key' => 'kunci-uji-1234567890abcdef', 'gemini_model' => 'gemini-2.5-flash'])
            ->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('kunci-uji', Setting::read('gemini_key'));
        $this->actingAs($admin)->get(route('admin.articles.index'))->assertOk()->assertDontSee('kunci-uji');

        $this->actingAs($admin)->post(route('admin.articles.generate'), ['topic' => 'cara rilis'])->assertSessionHasNoErrors();
        $article = Article::where('slug', 'cara-rilis-lagu-uji')->firstOrFail();
        $this->assertNull($article->published_at);
        $this->assertSame('rilis lagu uji, distribusi musik uji', $article->keywords());
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'kunci-uji-1234567890abcdef'));

        $this->app['auth']->forgetGuards();
        $this->get('/artikel/cara-rilis-lagu-uji')->assertNotFound(); // a guest cannot open a draft
        $this->get('/')->assertDontSee('Cara Rilis Lagu Uji');
        $this->get('/sitemap.xml')->assertDontSee('cara-rilis-lagu-uji');

        $this->actingAs($admin)->post(route('admin.articles.update', $article), [
            'title' => $article->title, 'excerpt' => $article->excerpt, 'body' => $article->body, 'publish' => '1',
        ])->assertSessionHasNoErrors();
        $this->get('/artikel/cara-rilis-lagu-uji')->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertDontSee('href="javascript:', false);
        $this->get('/')->assertSee('Cara Rilis Lagu Uji');
        $this->get('/sitemap.xml')->assertSee('cara-rilis-lagu-uji');
    }

    public function test_starting_articles_are_published_with_pictures_and_kept_when_edited(): void
    {
        $this->seed(\Database\Seeders\ArticleSeeder::class);
        $article = Article::where('slug', 'apa-itu-publishing-musik')->firstOrFail();
        $article->update(['title' => 'Sudah diedit']);
        $this->seed(\Database\Seeders\ArticleSeeder::class);

        $this->assertSame('Sudah diedit', $article->fresh()->title);
        foreach (Article::all() as $a) {
            $this->assertNotNull($a->imageUrl(), $a->slug);
        }
        $this->get('/artikel/apa-itu-publishing-musik')->assertOk()->assertSee('images/articles/apa-itu-publishing-musik.jpg', false);
    }

    public function test_seo_fills_itself_from_the_body(): void
    {
        $body = "## Satu\n\nPembuka artikel uji yang menjelaskan isinya.\n\n## Dua\n\nPenutup.";
        $article = Article::create(['title' => 'Otomatis', 'slug' => 'otomatis-uji', 'excerpt' => '', 'body' => $body, 'published_at' => now()]);

        $this->assertStringContainsString('Pembuka artikel uji', $article->excerpt);
        $this->get('/artikel/otomatis-uji')->assertOk()
            ->assertSee('property="og:type" content="article"', false)
            ->assertSee('"@type":"BreadcrumbList"', false);
        $this->get('/sitemap.xml')->assertSee('<lastmod>', false);
    }

    public function test_model_is_detected_when_the_saved_one_is_gone(): void
    {
        $text = fn ($n) => ['name' => "models/{$n}", 'supportedGenerationMethods' => ['generateContent']];
        Http::fake([
            '*/models?*' => Http::response(['models' => [$text('gemini-3-flash-image'), $text('gemini-3-flash'), $text('gemini-9-flash-preview'), $text('gemini-2.5-flash')]]),
            '*gemini-2.5-flash:generateContent' => Http::response([], 404),
            '*gemini-3-flash:generateContent' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"title":"T","excerpt":"E","body":"B"}']]]]]]),
        ]);
        Setting::write('gemini_key', \Illuminate\Support\Facades\Crypt::encryptString('kunci-uji-1234567890abcdef'));
        Setting::write('gemini_model', 'gemini-2.5-flash');

        $this->assertSame('T', app(\App\Services\GeminiService::class)->article('x', '')['title']);
        $this->assertSame('gemini-3-flash', Setting::read('gemini_model'));
    }

    public function test_upload_replaces_the_automatic_picture(): void
    {
        // A throwaway public folder, so the test never touches real uploads.
        $public = sys_get_temp_dir().'/sf-article-'.uniqid();
        $this->app->usePublicPath($public);
        Gate::before(fn () => true);
        $article = Article::create(['title' => 'Cara membagi split', 'slug' => 'unggah-uji', 'excerpt' => '', 'body' => 'isi']);
        $this->assertStringContainsString('split-sheet-lagu-untuk-pencipta.jpg', $article->imageUrl());

        $send = fn (array $extra) => $this->actingAs(User::factory()->create())->post(route('admin.articles.update', $article),
            ['title' => $article->title, 'excerpt' => '', 'body' => 'isi', 'publish' => '0'] + $extra);
        $send(['image' => \Illuminate\Http\UploadedFile::fake()->image('a.png', 800, 800)])->assertSessionHasNoErrors();
        $this->assertSame([1200, 630], array_slice(getimagesize($article->uploadPath()), 0, 2));
        $this->assertStringContainsString("upload/{$article->id}.jpg", $article->imageUrl());

        $send(['image' => \Illuminate\Http\UploadedFile::fake()->create('x.php', 1)])->assertSessionHasErrors('image');
        $send(['remove_image' => '1']);
        $this->assertFileDoesNotExist($article->uploadPath());

        \Illuminate\Support\Facades\File::deleteDirectory($public);
    }

    public function test_guest_cannot_read_a_draft(): void
    {
        Article::create(['title' => 'Rahasia', 'slug' => 'rahasia-uji', 'excerpt' => '-', 'body' => '-']);

        $this->get('/artikel/rahasia-uji')->assertNotFound();
        $this->get('/artikel')->assertOk()->assertDontSee('Rahasia');
    }

    public function test_keywords_are_picked_from_the_article_when_none_are_saved(): void
    {
        $article = Article::create(['title' => 'Promosi Lagu Baru', 'slug' => 'promosi-lagu-baru-uji', 'excerpt' => '',
            'body' => 'Playlist playlist playlist untuk pendengar yang baru.', 'published_at' => now()->subMinute()]);

        $this->assertStringStartsWith('promosi, lagu, baru, playlist', $article->keywords());
        $this->get('/artikel/promosi-lagu-baru-uji')->assertOk()->assertSee('<meta name="keywords" content="promosi, lagu, baru, playlist', false);
        // Edit and delete appear on the article only for those who may manage it.
        $this->get('/artikel/promosi-lagu-baru-uji')->assertDontSee('post-tools', false)->assertSee('join-card', false);
        $this->actingAs(User::factory()->create())->get('/artikel/promosi-lagu-baru-uji')->assertDontSee('join-card', false);
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create())->get('/artikel/promosi-lagu-baru-uji')->assertSee(route('admin.articles.edit', $article), false)->assertSee('join-card', false);
        $this->get(route('admin.articles.index'))->assertSee('row-item', false);
        $this->get(route('admin.articles.edit', $article))->assertSee('toastui-editor-all.min.js', false)
            ->assertSee('gemini.google.com/app', false)->assertSee('judul artikel ini: &quot;__TITLE__&quot;', false);
        $this->get(route('admin.articles.index'))->assertSee('Topik: __TOPIC__', false);
        $article->saveKeywords('kata saya');
        $this->assertSame('kata saya', $article->keywords());
    }

    public function test_gemini_draws_the_article_picture_and_a_refusal_keeps_the_old_one(): void
    {
        $png = imagecreatetruecolor(32, 18);
        ob_start();
        imagepng($png);
        $png = base64_encode(ob_get_clean());
        Http::fake([
            '*v1beta/models?*' => Http::response(['models' => [['name' => 'models/gemini-2.5-flash-image', 'supportedGenerationMethods' => ['generateContent']]]]),
            '*gemini-2.5-flash-image:generateContent' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => $png]]]]]]])
                ->push([], 429),
        ]);
        Gate::before(fn () => true);
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('admin.articles.key'), ['gemini_key' => 'kunci-uji-1234567890abcdef', 'gemini_model' => 'gemini-2.5-flash']);
        // A high id so the test can never overwrite a real upload in public/.
        $article = (new Article)->forceFill(['id' => 990000001, 'title' => 'Foto Uji', 'slug' => 'foto-uji', 'excerpt' => 'x', 'body' => 'x']);
        $article->save();

        try {
            $this->actingAs($admin)->post(route('admin.articles.image', $article))->assertSessionHasNoErrors();
            $this->assertSame([1200, 630], array_slice(getimagesize($article->uploadPath()), 0, 2));
            Http::assertSent(fn ($r) => str_contains(json_encode($r->data()), 'Foto Uji'));

            $this->actingAs($admin)->post(route('admin.articles.image', $article))->assertSessionHasErrors('image');
            $this->assertFileExists($article->uploadPath());
        } finally {
            @unlink($article->uploadPath());
        }
    }

    public function test_topic_ideas_come_from_gemini_or_the_built_in_list(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('admin.articles.topics'))->assertForbidden();
        Gate::before(fn () => true);
        $admin = User::factory()->create();
        Setting::write('gemini_key', null);
        $this->actingAs($admin)->postJson(route('admin.articles.topics'))->assertOk()->assertJsonPath('source', 'list')->assertJsonCount(8, 'topics');

        Http::fake(['*generateContent' => Http::sequence()->push([], 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => "Berikut topiknya:\n1. Aturan baru royalti streaming\n- Publishing untuk pencipta lagu"]]]]]])]);
        Setting::write('gemini_key', \Illuminate\Support\Facades\Crypt::encryptString('kunci-uji-1234567890abcdef'));
        Setting::write('gemini_model', 'gemini-2.5-flash');
        // Search is refused, so the plain request answers.
        $this->actingAs($admin)->postJson(route('admin.articles.topics'))->assertOk()
            ->assertExactJson(['source' => 'model', 'topics' => ['Aturan baru royalti streaming', 'Publishing untuk pencipta lagu']]);
    }
}
