{{--
    The request's audit trail.

    Built on Bootstrap utilities rather than the release page's .release-timeline
    classes. Those are defined in a @push('css') block inside
    v2/releases/partials/release.blade.php, which this page does not include — so
    the markup rendered unstyled here while looking correct in the source. Nothing
    is pushed from this file; if it renders, it is styled.
--}}
@if($publishing->histories && $publishing->histories->isNotEmpty())
    <div class="card rounded-4">
        <div class="card-body p-4">
            <h6 class="fw-bold mb-3">{{ __('Request History') }}</h6>
            <div class="list-group list-group-flush">
                <div class="release-timeline">
                    @foreach($publishing->histories as $history)
                        @php
                            $variant = match ($history->type) {
                                'waiting' => 'warning',
                                'rejected' => 'danger',
                                'accepted' => 'success',
                                default => 'secondary',
                            };
                        @endphp
                        <div class="release-timeline-item">
                            <div class="release-timeline-marker release-timeline-marker--{{ $variant }}"aria-hidden="true"></div>
                            <div class="release-timeline-content">
                                    <div class="release-timeline-header">
                                        <span class="release-timeline-action" style="white-space:pre-wrap">{{ $history->message }}</span>
                                        <span class="release-timeline-date">{{ $history->created_at?->isoFormat('dddd, LL HH:mm') }}</span>
                                    </div>
                                    {{-- @if($history->user)
                                        <div class="release-timeline-by" style="font-size:12px">by {{ $history->user->full_name }}</div>
                                    @endif --}}
                                </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
@endif

@push('css')
    <style>
        /* Release history timeline */
        .release-timeline {
            position: relative;
            padding-left: 1.5rem;
        }

        .release-timeline::before {
            content: '';
            position: absolute;
            left: 0.375rem;
            top: 0.5rem;
            bottom: 0.5rem;
            width: 2px;
            background: var(--bs-border-color);
            border-radius: 1px;
        }

        .release-timeline-item {
            position: relative;
            padding-bottom: 1.25rem;
        }

        .release-timeline-item:last-child {
            padding-bottom: 0;
        }

        .release-timeline-marker {
            position: absolute;
            left: -1.5rem;
            top: 0.25rem;
            width: 0.75rem;
            height: 0.75rem;
            border-radius: 50%;
            border: 2px solid var(--bs-body-bg);
            box-shadow: 0 0 0 1px var(--bs-border-color);
        }

        .release-timeline-marker--warning {
            background-color: var(--bs-warning);
        }

        .release-timeline-marker--danger {
            background-color: var(--bs-danger);
        }

        .release-timeline-marker--success {
            background-color: var(--bs-success);
        }

        .release-timeline-marker--secondary {
            background-color: var(--bs-secondary);
        }

        .release-timeline-header {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 0.35rem 0.75rem;
        }

        .release-timeline-by {
            font-size: 0.9em;
        }

        .release-timeline-date {
            font-size: 0.85em;
            color: var(--bs-secondary-color);
            margin-left: auto;
        }

        .release-timeline-message {
            margin-top: 0.25rem;
        }
    </style>
@endpush