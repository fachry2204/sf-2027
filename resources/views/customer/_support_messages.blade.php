@forelse ($messages as $m)
    <div class="cs-b {{ $m->direction === 'in' ? 'out' : 'in' }}">
        <p>{{ $m->body }}</p>
        <span class="cs-meta"><span>{{ $m->direction === 'in' ? __('You') : 'SoundFresh' }}</span><time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->copy()->setTimezone('Asia/Jakarta')->translatedFormat('j M, H:i') }}</time></span>
    </div>
@empty
    <p class="cs-none">{{ __('Write your question below. Our team replies here.') }}</p>
@endforelse
