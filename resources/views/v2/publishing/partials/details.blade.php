@props([
    'publishing',
    // The licensing type is negotiated between the publisher and the requester;
    // only staff see it on a request page.
    'showSyncLicense' => false,
])

<div class="row justify-content-center">
    <div class="col-lg-5 p-2 flex-grow-1">
        <table class="table table-sm table-borderless table-details mb-0">
            <tr>
                <td>{{ __('Song Title') }}</td>
                <td>{{ $publishing->title }}</td>
            </tr>
            <tr>
                <td>{{ __('Spotify Song Link') }}</td>
                <td><a href="{{ $publishing->sample }}" target="_blank">{{ $publishing->sample }}</a></td>
            </tr>
            <tr>
                <td>ISRC</td>
                <td>{{ $publishing->isrc }}</td>
            </tr>
            <tr>
                <td>{{ __('ISWC') }}</td>
                <td>{{ $publishing->iswc }}</td>
            </tr>
            <tr>
                <td>{{ __('Performer/Artist') }}</td>
                <td>{{ $publishing->performer }}</td>
            </tr>
            <tr>
                <td>{{ __('Duration') }}</td>
                <td>
                    {{ $publishing->duration_minute }}:{{ str_pad((string) $publishing->duration_second, 2, '0', STR_PAD_LEFT) }}
                </td>
            </tr>
            <tr>
                <td>{{ __('Language') }}</td>
                <td>{{ $publishing->language_name }}</td>
            </tr>
            <tr>
                <td>{{ __('Genre') }}</td>
                <td>{{ $publishing->genre_name }}</td>
            </tr>
        </table>
    </div>
    <div class="col-lg-5 p-2 flex-grow-1">
        <div class="alert alert-info">
            <small>
                {{ __('This request automatically includes the following rights:') }}
                <ul class="mb-0">
                    <li>{{ __('Synchronization') }}</li>
                    <li>{{ __('Mechanical') }}</li>
                    <li>{{ __('Performing') }}</li>
                    <li>{{ __('Print') }}</li>
                    <li>{{ __('Other') }}</li>
                </ul>
            </small>
        </div>

        @if($showSyncLicense)
            <div class="fw-normal">{{ __('Synchronization Licensing Type:') }}</div>
            <div>
                @if($publishing->sync_license_type === 'exclusive')
                    <span class="fw-bold">{{ __('Exclusive') }}</span></br>
                    <small class="fw-normal">{{ __('Only the Publisher shall have the exclusive right to negotiate synchronization licensing of the Composition with third parties, subject to written notice to the Author/Composer.') }}</small>
                @else
                    <span class="fw-bold">{{ __('Non-Exclusive') }}</span></br>
                    <small class="fw-normal">{{ __('The Author/Composer may negotiate synchronization licensing of the Composition with third parties, subject to written notice to the Publisher.') }}</small>
                @endif
            </div>
        @endif
    </div>
</div>
