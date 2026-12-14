{{-- Chat bubbles; $prevDate is the date of the message before the first one, to place day dividers. --}}
@php $last = $prevDate ? \Illuminate\Support\Carbon::parse($prevDate)->toDateString() : null; @endphp
@foreach ($messages as $m)
    @php $day = $m->created_at->toDateString(); @endphp
    @if ($day !== $last)
        <div class="cs-day"><span>{{ $m->created_at->isToday() ? __('Today') : ($m->created_at->isYesterday() ? __('Yesterday') : $m->created_at->translatedFormat('j F Y')) }}</span></div>
        @php $last = $day; @endphp
    @endif
    <div class="cs-b {{ ['out' => 'out', 'int' => 'int'][$m->direction] ?? 'in' }} {{ $m->status === 'failed' ? 'is-bad' : '' }}" data-id="{{ $m->id }}">
        @if ($m->media_path)
            <a class="cs-img" href="{{ route('admin.cs.media', $m) }}" target="_blank" rel="noopener"><img src="{{ route('admin.cs.media', $m) }}" alt="{{ __('Image from the contact') }}" loading="lazy"></a>
        @endif
        @if ($m->direction === 'int')<small><b>{{ __('Internal note') }}</b> · {{ $m->sender?->name }}</small>@endif
        @if ($m->quoted)<blockquote class="cs-quote">{{ Str::limit($m->quoted->body ?? __('Image'), 90) }}</blockquote>@endif
        @if ($m->body !== null)<p>{{ $m->body }}</p>@endif
        <span class="cs-meta">
            @if ($m->direction === 'out')<span>{{ $m->sender?->name ?? 'Robot-SoundFresh' }}</span>@endif
            <time datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->format('H:i') }}</time>
            @if ($m->direction === 'out')
                @if ($m->status === 'sent')<span class="material-icons-outlined" title="{{ __('Sent') }}" aria-label="{{ __('Sent') }}">done</span>
                @elseif ($m->status === 'sending')<span class="material-icons-outlined" title="{{ __('Sending') }}" aria-label="{{ __('Sending') }}">schedule</span>
                @else<span class="cs-fail">{{ __('Failed') }}</span>@endif
            @endif
            @if ($m->direction !== 'int')<button type="button" class="cs-rep" data-reply="{{ $m->id }}" data-quote="{{ Str::limit($m->body ?? __('Image'), 90) }}">{{ __('Reply') }}</button>@endif
            <button type="button" class="cs-rep" data-bs-toggle="modal" data-bs-target="#cs-forward" data-url="{{ route('crm.team.forward', $m->id) }}">{{ __('Forward') }}</button>
        </span>
        @if ($m->status === 'failed')
            <form method="POST" action="{{ route('admin.cs.retry', [$m->conversation_id, $m]) }}" class="cs-retry">
                @csrf
                <small>{{ $m->error }}</small>
                <button type="submit">{{ __('Retry') }}</button>
            </form>
        @endif
    </div>
@endforeach
