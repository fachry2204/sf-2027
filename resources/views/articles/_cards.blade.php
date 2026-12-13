<ul class="posts">
    @foreach ($articles as $article)
        <li>
            <a href="{{ route('articles.show', $article->slug) }}">
                @if ($image = $article->imageUrl())<img src="{{ $image }}" alt="" width="1200" height="630" loading="lazy">@endif
                <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->locale(app()->getLocale())->translatedFormat('j F Y') }}</time>
                <h3>{{ $article->title }}</h3>
                <p>{{ $article->excerpt }}</p>
            </a>
        </li>
    @endforeach
</ul>
