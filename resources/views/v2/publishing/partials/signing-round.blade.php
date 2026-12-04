@props([
    'round',
    // Signatures are evidence for staff; the requester sees their own on their profile.
    'showSignatures' => false,
    // Route name (POST) for resending an invitation, or null when this side cannot resend.
    'resendRoute' => null,
    // Staff need to know which sheet this attempt writes to; its contents are not shown.
    'showSheetReference' => false,
    // Staff-only: offer to record a signature for a songwriter who has not signed.
    // A prop, not a @can — the partial is shared with the customer page, where a
    // staff member viewing their OWN request must not see a staff control.
    'allowSignOnBehalf' => false,
    // signee id => File, resolved by SignatureResolver in the controller.
    // Signatures are re-owned to the establishment record at approval, so reading
    // them off the signee reports "none" for exactly the rounds with the most
    // evidence. The view is handed the answer rather than querying for it.
    'signatures' => [],
])

@php
    // An established sheet used as is (and a sole writer signing their own request)
    // opens a round where everyone is already accepted and nothing is ever signed.
    // Asking whether a signature EVER existed, not whether one is attached now.
    $noSigningNeeded = $round->signees->isNotEmpty()
        && $signatures === []
        && $round->signees->every(fn ($s) => $s->status === 'accepted');
@endphp

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    @include('v2.publishing.partials.round-badge', ['status' => $round->status])
    <span class="text-muted small">{{ __('Opened :date', ['date' => $round->opened_at->translatedFormat('j F Y')]) }}</span>
    @if($round->closed_at)
        <span class="text-muted small">· {{ __('Closed :date', ['date' => $round->closed_at->translatedFormat('j F Y')]) }}</span>
    @endif
    @if($round->status === 'open')
        <span class="text-muted small">· {{ __('Due by :date', ['date' => $round->due_date->translatedFormat('j F Y')]) }}</span>
    @endif
    @if($showSheetReference)
        <span class="text-muted small">
            ·
            @if($round->splitSheet)
                {{ __('Split sheet :number', ['number' => $round->splitSheet->internal_number]) }}
            @else
                {{ __('New split sheet') }}
            @endif
        </span>
    @endif
</div>

@if($round->reason)
    <div class="alert alert-secondary py-2 small">
        <strong>{{ __('Reason:') }}</strong> {{ $round->reason }}
    </div>
@endif

@if($noSigningNeeded)
    <div class="alert alert-info py-2 small">
        {{ __('No signatures were collected — everyone had already agreed when the request was submitted.') }}
    </div>
@endif

@if($round->signees->isEmpty())
    <p class="text-muted small mb-0">{{ __('No songwriters recorded for this round.') }}</p>
@else
    <div class="accordion" id="round-{{ $round->id }}-songwriters">
        @foreach($round->signees as $index => $signee)
            <div class="accordion-item">
                <h2 class="accordion-header" id="heading-{{ $round->id }}-{{ $signee->id }}">
                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-{{ $round->id }}-{{ $signee->id }}" aria-expanded="false">
                        <div class="w-100">
                            <div class="d-flex align-items-center w-100">
                                <span class="badge rounded-pill text-bg-secondary">{{ $index + 1 }}</span>
                                <div class="d-flex flex-column flex-grow-1 ms-3">
                                    <div class="d-flex align-items-center gap-3 flex-wrap">
                                        <span class="fw-semibold">{{ $signee->full_name }}</span>
                                        <span class="text-muted small">{{ $signee->email }}</span>
                                    </div>
                                    <div class="d-flex align-items-center gap-3 mt-1 flex-wrap small">
                                        <span><span class="text-muted me-1">{{ __('Role:') }}</span>{{ $signee->role_name }}</span>
                                        <span><span class="text-muted me-1">{{ __('Share:') }}</span>{{ rtrim(rtrim(number_format($signee->share, 2), '0'), '.') }}%</span>
                                        @include('v2.publishing.partials.signee-badge', [
                                            'status' => $signee->status,
                                            'onBehalf' => $signee->signed_by_user_id !== null,
                                        ])
                                    </div>
                                </div>
                            </div>
                        </div>
                    </button>
                </h2>
                <div id="collapse-{{ $round->id }}-{{ $signee->id }}" class="accordion-collapse collapse" aria-labelledby="heading-{{ $round->id }}-{{ $signee->id }}" data-bs-parent="#round-{{ $round->id }}-songwriters">
                    <div class="accordion-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <strong class="d-block mb-2 text-primary">{{ __('Personal & Publishing Details') }}</strong>
                                <div class="mb-2"><strong>{{ __('Name:') }}</strong> {{ $signee->full_name }}</div>
                                <div class="mb-2"><strong>{{ __('Email:') }}</strong> {{ $signee->email }}</div>
                                @if($signee->ktp_num)<div class="mb-2"><strong>{{ __('NIK:') }}</strong> {{ $signee->ktp_num }}</div>@endif
                                @if($signee->phone)<div class="mb-2"><strong>{{ __('Phone:') }}</strong> {{ $signee->phone }}</div>@endif
                                <div class="mb-2"><strong>{{ __('Role:') }}</strong> {{ $signee->role_name }}</div>
                                <div class="mb-2"><strong>{{ __('Share:') }}</strong> {{ rtrim(rtrim(number_format($signee->share, 2), '0'), '.') }}%</div>
                                @if($signee->publisher)<div class="mb-2"><strong>{{ __('Publisher:') }}</strong> {{ $signee->publisher }}</div>@endif
                                @if($signee->lmk)<div class="mb-2"><strong>{{ __('LMK:') }}</strong> {{ $signee->lmk }}</div>@endif

                                @if($showSignatures)
                                    @php $signature = $signatures[(int) $signee->id] ?? null; @endphp
                                    <div class="mt-3">
                                        <strong class="d-block mb-2 text-primary">{{ __('Signature') }}</strong>
                                        @if(! $signature)
                                            <div class="text-muted small">{{ __('None Provided') }}</div>
                                        @else
                                            @php
                                                $signatureUrl = route('file.access', ['file' => $signature, 'hash' => sha1($signature->id . '|' . $signature->updated_at)]);
                                            @endphp
                                            <a href="{{ $signatureUrl }}" target="_blank" class="d-inline-block border rounded-3 p-2 bg-white">
                                                @if(Str::startsWith($signature->mime_type, 'image/'))
                                                    <img src="{{ $signatureUrl }}" alt="{{ __('Signature') }}" style="max-height: 120px; max-width: 100%; display: block; object-fit: contain;">
                                                @else
                                                    <span class="small">{{ $signature->original_name }}</span>
                                                @endif
                                            </a>
                                        @endif

                                        @if($signee->edited_after_signing_at)
                                            <div class="alert alert-warning py-2 small mt-2 mb-0">
                                                <strong class="d-block">{{ __('Edited after signing') }}</strong>
                                                {{ __('Staff changed these terms on :date, after this songwriter signed. The signature above was given for the earlier terms.', ['date' => \Carbon\Carbon::parse($signee->edited_after_signing_at)->translatedFormat('j F Y')]) }}
                                            </div>
                                        @endif

                                        @if($signee->signed_by_user_id)
                                            <div class="alert alert-secondary py-2 small mt-2 mb-0">
                                                <strong class="d-block">{{ __('Recorded by admin') }}</strong>
                                                {{ __(':name recorded this on the songwriter\'s behalf.', ['name' => $signee->signedBy?->full_name ?? __('A staff member')]) }}
                                                @if($signee->signed_on_behalf_reason)
                                                    <span class="d-block fst-italic mt-1">{{ $signee->signed_on_behalf_reason }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            <div class="col-md-6 mb-3">
                                <strong class="d-block mb-2 text-primary">{{ __('Timeline') }}</strong>

                                <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                                    <span class="badge text-bg-light border">{{ __('Invited') }}</span>
                                    <span class="text-muted small">{{ \Carbon\Carbon::parse($signee->created_at)->translatedFormat('j F Y, H:i') }}</span>
                                    {{-- A form, not a link: resending mails the songwriter, and a
                                         GET that sends mail can be fired by a prefetch or a forged
                                         cross-site request. --}}
                                    @if($signee->status === 'pending' && $resendRoute)
                                        <form method="POST" action="{{ route($resendRoute, $signee->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary">{{ __('Resend Request') }}</button>
                                        </form>
                                    @endif
                                </div>

                                @if($signee->status === 'accepted')
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="badge text-bg-success">{{ $signee->signed_by_user_id ? 'Signed by admin' : 'Signed' }}</span>
                                        <span class="text-muted small">{{ \Carbon\Carbon::parse($signee->accepted_at ?? $signee->updated_at)->translatedFormat('j F Y, H:i') }}</span>
                                    </div>
                                @elseif($signee->status === 'rejected')
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="badge text-bg-danger">{{ __('Rejected') }}</span>
                                        <span class="text-muted small">{{ \Carbon\Carbon::parse($signee->updated_at)->translatedFormat('j F Y, H:i') }}</span>
                                    </div>
                                @endif

                                {{-- Replaces the old link to the guest signing page. That page
                                     carries no admin scope, so a staff member who signed there
                                     was recorded as the songwriter. This records who actually
                                     did it, and why. --}}
                                @if($allowSignOnBehalf && $signee->status === 'pending')
                                    @can('sign-publishing-on-behalf')
                                        <form method="POST" enctype="multipart/form-data"
                                              action="{{ route('v2.admin.publishing.signee.sign', $signee->id) }}"
                                              class="border rounded p-3 mt-3"
                                              onsubmit="return confirm(@js(__('You are recording a signature for :name, who has not signed. This is attributed to you permanently, on the request and in the signed record. Only do this where you hold their consent.', ['name' => $signee->full_name])))">
                                            @csrf
                                            <label class="form-label small fw-semibold mb-1" for="sob-reason-{{ $signee->id }}">
                                                {{ __('Record signature on behalf') }} <span class="text-danger">*</span>
                                            </label>
                                            <textarea class="form-control form-control-sm mb-2" rows="2" required
                                                minlength="10" name="reason" id="sob-reason-{{ $signee->id }}"
                                                placeholder="{{ __('Why are you recording this for them?') }}"></textarea>
                                            <input type="file" name="signature" accept=".jpg,.jpeg,.png,.pdf"
                                                class="form-control form-control-sm mb-2">
                                            <div class="form-text mb-2">{{ __('Attach a scan if you hold one. Optional.') }}</div>
                                            <button type="submit" class="btn btn-sm btn-outline-primary">{{ __('Record signature') }}</button>
                                        </form>
                                    @endcan
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
