{{-- Conversation list; re-rendered by the poll. --}}
@forelse ($list as $c)
    @php
        $time = $c->last_message_at;
        $when = ! $time ? '' : ($time->isToday() ? $time->format('H:i') : ($time->isYesterday() ? __('Yesterday') : $time->translatedFormat('j M')));
    @endphp
    <a class="cs-item {{ $current?->id === $c->id ? 'is-on' : '' }} {{ $c->unread_count ? 'is-new' : '' }}"
       href="{{ route($inboxRoute, ['c' => $c->id] + array_filter(['q' => $filters['q'], 'tab' => $filters['tab'] === 'all' ? null : $filters['tab'], 'page' => $list->currentPage() > 1 ? $list->currentPage() : null])) }}">
        <span class="cs-av" aria-hidden="true">{{ $c->initials() }}@if ($c->channel === 'wa')<i class="cs-wa"></i>@endif</span>
        <span class="cs-txt">
            <span class="cs-row"><b class="cs-nm">{{ $c->displayName() }}</b><time>{{ $when }}</time></span>
            <span class="cs-row"><span class="cs-pv">{{ $c->last_preview }}</span>
                @if ($c->unread_count)<span class="cs-cnt" aria-label="{{ __(':n unread', ['n' => $c->unread_count]) }}">{{ $c->unread_count }}</span>@endif
                @if ($c->priority === 'high')<span class="cs-hi" title="{{ __('High priority') }}">!</span>@endif
            </span>
        </span>
    </a>
@empty
    <p class="cs-none">{{ $filters['q'] !== '' ? __('No conversations match your search.') : __('No conversations yet. Incoming messages appear here.') }}</p>
@endforelse

@if ($list->total() > 0)
    <div class="cs-pg">
        <small>{{ __('Showing :from–:to of :total conversations', ['from' => $list->firstItem(), 'to' => $list->lastItem(), 'total' => $list->total()]) }}</small>
        @if ($list->lastPage() > 1)
            <nav aria-label="{{ __('Pages') }}">
                <a href="{{ $list->previousPageUrl() ?? '#' }}" class="{{ $list->onFirstPage() ? 'is-off' : '' }}" aria-label="{{ __('Previous') }}">&lsaquo;</a>
                @foreach ($list->getUrlRange(max(1, $list->currentPage() - 2), min($list->lastPage(), $list->currentPage() + 2)) as $n => $url)
                    <a href="{{ $url }}" class="{{ $n === $list->currentPage() ? 'is-on' : '' }}" @if ($n === $list->currentPage()) aria-current="page" @endif>{{ $n }}</a>
                @endforeach
                <a href="{{ $list->nextPageUrl() ?? '#' }}" class="{{ $list->hasMorePages() ? '' : 'is-off' }}" aria-label="{{ __('Next') }}">&rsaquo;</a>
            </nav>
        @endif
    </div>
@endif
