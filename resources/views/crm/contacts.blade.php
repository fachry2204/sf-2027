@extends('layouts.app')
@section('title')
{{ __('Contacts') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('Contacts') }}</h1>
            <p>{{ __('Artists and labels with a SoundFresh profile.') }}</p>
        </div>
        <form class="cs-find" method="GET" action="{{ route('crm.contacts.index') }}" role="search">
            <span class="material-icons-outlined" aria-hidden="true">search</span>
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search name, email or number...') }}" aria-label="{{ __('Search') }}">
        </form>
    </div>
    <nav class="cs-tabs cs-filter" aria-label="{{ __('Filter') }}">
        @foreach (['' => __('All'), 'new' => __('New artists'), 'active' => __('Active'), 'inactive' => __('Inactive'), 'label' => __('Label')] as $key => $label)
            <a href="{{ route('crm.contacts.index', array_filter(['segment' => $key, 'q' => $q])) }}" class="{{ $segment === $key && $tag === '' ? 'is-on' : '' }}">{{ $label }}</a>
        @endforeach
        @foreach ($allTags as $name)
            <a href="{{ route('crm.contacts.index', ['tag' => $name]) }}" class="{{ $tag === $name ? 'is-on' : '' }}">#{{ $name }}</a>
        @endforeach
    </nav>
    <section class="cs-tile cs-scroll">
        <table class="cs-tbl">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Type') }}</th><th>Status</th><th>{{ __('Releases') }}</th><th>{{ __('Last chat') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($contacts as $u)
                    <tr>
                        <td><b>{{ $u->profile->full_name }}</b><br><small>{{ $u->email }}</small></td>
                        <td>{{ $u->profile->is_company ? __('Company') : __('Individual') }}</td>
                        <td><span class="cs-pill {{ $u->profile->status === 'verified' ? 'is-art' : '' }}">{{ __(ucfirst((string) $u->profile->status)) }}</span></td>
                        <td>{{ number_format($u->profile->releases_count, 0, ',', '.') }}</td>
                        <td>{{ isset($lastChat[$u->id]) ? \Illuminate\Support\Carbon::parse($lastChat[$u->id])->translatedFormat('j M Y, H:i') : '-' }}</td>
                        <td><a class="cs-link" href="{{ route('crm.contacts.show', $u->id) }}">{{ __('View') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ __('No contacts match your search.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{ $contacts->links('pagination::bootstrap-5') }}
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
