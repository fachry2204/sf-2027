{{-- Shared header of the Communication menu. Broadcast Messages and Announcements stay on their own
     routes; the tabs only link between them. Props: $active = 'broadcast' | 'announcement'. --}}
@php
    $tabs = [
        'broadcast' => [__('Broadcast Messages'), 'campaign', __('Sent to users as a notification'), route('admin.broadcast.index')],
        'announcement' => [__('Announcements'), 'push_pin', __('Shown on the user Overview page during the active dates'), route('admin.announcement.index')],
    ];
    $create = $active === 'broadcast'
        ? [route('admin.broadcast.create'), __('Create Broadcast')]
        : [route('admin.announcement.create'), __('Create Announcement')];
@endphp
<header class="cm-top">
    <div>
        <h1>{{ __('Communication') }}</h1>
        <p>{{ __('Send messages to users or show announcements on their Overview page.') }}</p>
    </div>
    @can('broadcast')
        <a href="{{ $create[0] }}" class="cm-primary"><span class="material-icons-outlined" aria-hidden="true">add</span>{{ $create[1] }}</a>
    @endcan
</header>
<nav class="cm-tabs" aria-label="{{ __('Communication') }}">
    @foreach ($tabs as $key => [$name, $icon, $hint, $url])
        <a href="{{ $url }}" @if ($key === $active) aria-current="page" @endif>
            <span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span>
            <span><strong>{{ $name }}</strong><small>{{ $hint }}</small></span>
        </a>
    @endforeach
</nav>
