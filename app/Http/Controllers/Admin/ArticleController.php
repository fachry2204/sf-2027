<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Setting;
use App\Services\GeminiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Articles menu of the landing page panel. */
class ArticleController extends Controller
{
    public function index(GeminiService $gemini)
    {
        $ready = Schema::hasTable('articles');

        return view('admin.landing.articles', [
            'ready' => $ready,
            'articles' => $ready ? Article::orderByDesc('id')->paginate(20) : collect(),
            'hasKey' => $gemini->key() !== null,
            'model' => $gemini->model(),
        ]);
    }

    public function key(Request $request, GeminiService $gemini)
    {
        $data = $request->validate([
            'gemini_key' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-.]{20,}$/'],
            'gemini_model' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9.\-]+$/'],
            'remove' => ['nullable', 'boolean'],
        ]);
        if ($request->boolean('remove')) {
            Setting::write('gemini_key', null);
        } elseif (! empty($data['gemini_key'])) {
            Setting::write('gemini_key', Crypt::encryptString($data['gemini_key']));
        }
        Setting::write('gemini_model', $data['gemini_model'] ?? null);
        Log::info('Article generator settings saved.', ['user' => $request->user()->id]);

        $status = __('Pengaturan Gemini tersimpan.');
        if (empty($data['gemini_model']) && $gemini->key() !== null) {
            try {
                $status .= ' '.__('Model terdeteksi: :model.', ['model' => $gemini->detect()]);
            } catch (RuntimeException $e) {
                return back()->withErrors(['gemini_key' => $e->getMessage()]);
            }
        }

        return back()->with('status', $status);
    }

    public function generate(Request $request, GeminiService $gemini)
    {
        $data = $request->validate(['topic' => ['required', 'string', 'max:150'], 'keywords' => ['nullable', 'string', 'max:200']]);
        try {
            $draft = $gemini->article($data['topic'], $data['keywords'] ?? '');
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['topic' => $e->getMessage()]);
        }
        $article = Article::create($draft + ['slug' => Article::uniqueSlug($draft['title'])]);
        $article->saveKeywords($draft['keywords']);

        $status = __('Draf dibuat. Periksa isinya sebelum diterbitkan.');
        // A failed picture never loses the draft: the article keeps its automatic illustration.
        if ($problem = $this->makeImage($article, $gemini)) {
            $status .= ' '.__('Gambar belum dibuat: :reason', ['reason' => $problem]);
        }

        return redirect()->route('admin.articles.edit', $article)->with('status', $status);
    }

    public function image(Article $article, GeminiService $gemini)
    {
        $problem = $this->makeImage($article, $gemini);

        return $problem ? back()->withErrors(['image' => $problem]) : back()->with('status', __('Gambar baru sudah dibuat.'));
    }

    /** Returns why it failed, or null. */
    private function makeImage(Article $article, GeminiService $gemini): ?string
    {
        set_time_limit(300);
        $file = tempnam(sys_get_temp_dir(), 'art');
        try {
            file_put_contents($file, $gemini->image($article->title));
            $article->saveImage($file);

            return null;
        } catch (RuntimeException $e) {
            return $e->getMessage();
        } finally {
            unlink($file);
        }
    }

    public function topics(GeminiService $gemini)
    {
        return response()->json($gemini->topics());
    }

    /** An empty draft for writing by hand. */
    public function store()
    {
        $title = __('Artikel baru');
        $article = Article::create(['title' => $title, 'slug' => Article::uniqueSlug($title), 'excerpt' => '', 'body' => '-']);

        return redirect()->route('admin.articles.edit', $article);
    }

    public function edit(Article $article)
    {
        return view('admin.landing.article-edit', ['article' => $article]);
    }

    public function update(Request $request, Article $article)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'keywords' => ['nullable', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:60000'],
            'publish' => ['required', 'in:0,1'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'remove_image' => ['nullable', 'boolean'],
        ]);
        // The address is fixed once published, so links that search engines know keep working.
        if (! $article->published_at && $data['title'] !== $article->title) {
            $article->slug = Article::uniqueSlug($data['title']);
        }
        $article->fill(['excerpt' => (string) ($data['excerpt'] ?? '')] + $data);
        $article->published_at = $data['publish'] === '1' ? ($article->published_at ?? now()) : null;
        $article->save();
        if ($request->has('keywords')) {
            $article->saveKeywords($data['keywords'] ?? null);
        }

        if ($request->hasFile('image')) {
            try {
                $article->saveImage($request->file('image')->getRealPath());
            } catch (RuntimeException $e) {
                return back()->withErrors(['image' => $e->getMessage()]);
            }
        } elseif ($request->boolean('remove_image') && is_file($article->uploadPath())) {
            unlink($article->uploadPath());
        }

        return back()->with('status', $article->published_at ? __('Artikel terbit.') : __('Draf tersimpan.'));
    }

    public function destroy(Article $article)
    {
        if (is_file($article->uploadPath())) {
            unlink($article->uploadPath());
        }
        $article->saveKeywords(null);
        $article->delete();

        return redirect()->route('admin.articles.index')->with('status', __('Artikel dihapus.'));
    }
}
