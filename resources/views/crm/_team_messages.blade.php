@forelse ($messages as $m)
    <div class="cs-b {{ $m->from_id === current_user()->id ? 'out' : 'in' }}">
        @if ($m->quoted)<blockquote class="cs-quote">{{ Str::limit($m->quoted->body, 90) }}</blockquote>@endif
        <p>{{ $m->body }}</p>
        @if ($m->chat)<a class="cs-open" href="{{ route($m->chat->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index', ['c' => $m->chat->id]) }}">{{ __('Open chat') }}</a>@endif
        <span class="cs-meta">
            <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->copy()->setTimezone('Asia/Jakarta')->translatedFormat('j M, H:i') }}</time>
            <button type="button" class="cs-rep" data-reply="{{ $m->id }}" data-quote="{{ Str::limit($m->body, 90) }}">{{ __('Reply') }}</button>
        </span>
    </div>
@empty
    <p class="cs-none">{{ __('No messages yet.') }}</p>
@endforelse
