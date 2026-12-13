<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\LandingSettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/** Public article pages. */
class ArticleController extends Controller
{
    public function index(LandingSettings $settings)
    {
        $articles = Schema::hasTable('articles')
            ? Article::published()->orderByDesc('published_at')->paginate(12)
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 12);

        return view('articles.index', ['articles' => $articles, 'c' => $settings->content($settings->stored())]);
    }

    public function show(string $slug, LandingSettings $settings)
    {
        abort_unless(Schema::hasTable('articles'), 404);
        $article = Article::where('slug', $slug)->firstOrFail();
        $live = $article->published_at && $article->published_at->lte(now());
        // Drafts are visible to those who can edit them, as a preview.
        abort_unless($live || Gate::allows('manage-settings'), 404);
        $c = $settings->content($settings->stored());
        $c['btn_register'] = $c['btn_register'] ?: __('Daftar Gratis');

        $latest = Article::published()->whereKeyNot($article->id)->orderByDesc('published_at')->limit(8)->get();

        return view('articles.show', compact('article', 'live', 'c', 'latest'));
    }
}
