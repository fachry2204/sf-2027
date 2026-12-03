@props([
    'sheet',
    'rounds',
    'showSignatures' => false,
    'resendRoute' => null,
    'showSheetReference' => false,
    'allowSignOnBehalf' => false,
    // round id => (signee id => File), from SignatureResolver::forRounds().
    'signatures' => [],
])

@php
    // Newest first: the attempt in progress (or the last one made) leads.
    $ordered = $rounds->sortByDesc('round_no')->values();
    $label = fn ($round) => match ($round->status) {
        'open' => 'awaiting signatures',
        'completed' => 'all signed',
        'rejected' => 'rejected by a songwriter',
        'admin_rejected' => 'rejected by admin',
        default => $round->status,
    };
@endphp

@if($ordered->isNotEmpty())
    <div class="card rounded-4">
        <div class="card-body p-4">
            <h6 class="fw-bold mb-3">{{ __('Songwriters & signing') }}</h6>
            {{-- Staff only. The requester does not see a split sheet until their
                 request establishes one, so that there are never two songwriter
                 lists on screen to tell apart. Same prop the per-round reference
                 below already uses. --}}
            @if($showSheetReference && $sheet)
                <div class="text-muted small mb-3">{{ __('Split sheet :number - :state', ['number' => $sheet->internal_number, 'state' => ucfirst($sheet->state)]) }}</div>
            @endif
            @if($ordered->count() === 1)
                @include('v2.publishing.partials.signing-round', [
                    'round' => $ordered->first(),
                    'showSignatures' => $showSignatures,
                    'resendRoute' => $resendRoute,
                    'showSheetReference' => $showSheetReference,
                    'allowSignOnBehalf' => $allowSignOnBehalf,
                    'signatures' => $signatures[$ordered->first()->id] ?? [],
                ])
            @else
                <ul class="nav nav-pills mb-3" role="tablist">
                    @foreach($ordered as $index => $round)
                        <li class="nav-item">
                            <a class="nav-link {{ $index === 0 ? 'active' : '' }}" data-bs-toggle="pill" href="#round-tab-{{ $round->id }}" role="tab">
                                {{ __('Attempt :number — :status', ['number' => $round->round_no, 'status' => $label($round)]) }}
                            </a>
                        </li>
                    @endforeach
                </ul>

                <div class="tab-content">
                    @foreach($ordered as $index => $round)
                        <div class="tab-pane fade {{ $index === 0 ? 'active show' : '' }}" id="round-tab-{{ $round->id }}" role="tabpanel">
                            @include('v2.publishing.partials.signing-round', [
                                'round' => $round,
                                // Only the latest attempt can still be chased up.
                                'showSignatures' => $showSignatures,
                                'resendRoute' => $index === 0 ? $resendRoute : null,
                                'showSheetReference' => $showSheetReference,
                                // Only the latest attempt can still be signed.
                                'allowSignOnBehalf' => $index === 0 ? $allowSignOnBehalf : false,
                                'signatures' => $signatures[$round->id] ?? [],
                            ])
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endif
