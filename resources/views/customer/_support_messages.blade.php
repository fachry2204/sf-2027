@forelse ($messages as $m)
    <div class="cs-b {{ $m->direction === 'in' ? 'out' : 'in' }}">
        @if ($m->quoted && $m->quoted->direction !== 'int')<blockquote class="cs-quote">{{ Str::limit($m->quoted->body, 90) }}</blockquote>@endif
        <p>{{ $m->body }}</p>
        <span class="cs-meta"><span>{{ $m->direction === 'in' ? __('You') : ($m->sent_by ? 'SoundFresh' : 'Robot-SoundFresh') }}</span><time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->copy()->setTimezone('Asia/Jakarta')->translatedFormat('j M, H:i') }}</time><button type="button" class="cs-rep" data-reply="{{ $m->id }}" data-quote="{{ Str::limit($m->body, 90) }}">{{ __('Reply') }}</button></span>
    </div>
@empty
    <p class="cs-none">{{ __('Write your question below. Our team replies here.') }}</p>
@endforelse
