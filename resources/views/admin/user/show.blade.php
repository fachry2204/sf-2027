@extends('layouts.app')
@section('title')
View User
@endsection
@section('header')
    <nav aria-label="breadcrumb" class="ud-crumb">
        <a href="{{ route('admin.users.index') }}">&lsaquo; {{ __('User Management') }}</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ __('View User') }}</span>
    </nav>
@endsection
@section('content')
    @php
        $profile = $user->profile;
        $name = $profile ? $profile->full_name : $user->full_name;
        $phone = $profile?->phone;
        $whatsapp = $phone ? 'https://wa.me/' . preg_replace('/\D/', '', str_starts_with($phone, '0') ? '62' . substr($phone, 1) : $phone) : null;
        $dash = fn ($value) => filled($value) ? $value : '-';
        $statusLabels = ['pending' => __('Pending'), 'verified' => __('Verified'), 'blocked' => __('Blocked'), 'needs_revision' => __('Needs Revision')];
        $isSelf = auth()->id() === $user->id;
    @endphp

    <div class="ud">
        <section class="ud-id">
            <div class="ud-ava" aria-hidden="true">{{ Str::upper(Str::substr($name, 0, 1)) }}</div>
            <div class="ud-who">
                <h1>
                    {{ $name }}
                    @if ($profile)
                        <span class="ud-flag ud-flag--{{ $profile->status }}">{{ $statusLabels[$profile->status] ?? Str::headline($profile->status) }}</span>
                        <span class="ud-flag ud-flag--plain">{{ $profile->is_company ? __('Company') : __('Personal') }}</span>
                    @endif
                    @if ($user->is_admin)
                        <span class="ud-flag ud-flag--plain">Admin</span>
                    @endif
                </h1>
                <div class="ud-meta">
                    <span>{{ $user->email }}</span>
                    @if ($whatsapp)
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener">{{ $phone }} <i class="bx bxl-whatsapp"></i></a>
                    @endif
                    <span>{{ __('Joined') }} {{ $user->created_at?->translatedFormat('d M Y') }}</span>
                </div>
            </div>

            @if ($profile)
                @php
                    $canVerifyEmail = $user->email_verified_at == null;
                    $canBlock = $profile->status != 'blocked';
                    $canDelete = ! $isSelf;
                @endphp
                <div class="ud-acts">
                    @can('manage-user-status')
                        @if ($profile->status == 'pending')
                            <button type="button" class="ud-btn ud-btn--main" data-bs-toggle="modal" data-bs-target="#verify-modal">{{ __('Verify User') }}</button>
                        @elseif ($profile->status == 'blocked')
                            <button type="button" class="ud-btn ud-btn--main" data-bs-toggle="modal" data-bs-target="#unblock-modal">{{ __('Unblock') }}</button>
                        @endif
                    @endcan
                    @can('edit-users')
                        <a href="{{ route('admin.users.edit', $user->id) }}" class="ud-btn">{{ __('Edit') }}</a>
                    @endcan
                    @can('manage-user-status')
                        <button type="button" class="ud-btn" data-bs-toggle="modal" data-bs-target="#notify-modal">{{ __('Message') }}</button>
                    @endcan
                    @if ($profile->status != 'pending')
                        @can('impersonate-users')
                            <button type="button" class="ud-btn" data-bs-toggle="modal" data-bs-target="#impersonate-modal">{{ __('Impersonate') }}</button>
                        @endcan
                    @endif
                    @if ((auth()->user()->can('manage-user-status') && ($canVerifyEmail || $canBlock)) || (auth()->user()->can('delete-users') && $canDelete))
                        <div class="dropdown">
                            <button type="button" class="ud-btn" data-bs-toggle="dropdown" aria-expanded="false">{{ __('More') }} &#9662;</button>
                            <div class="dropdown-menu dropdown-menu-end">
                                @can('manage-user-status')
                                    @if ($canVerifyEmail)
                                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#verify-email-modal">{{ __('Verify email') }}</button>
                                    @endif
                                    @if ($canBlock)
                                        <button type="button" class="dropdown-item text-warning" data-bs-toggle="modal" data-bs-target="#block-modal">{{ __('Block') }}</button>
                                    @endif
                                @endcan
                                @can('delete-users')
                                    @if ($canDelete)
                                        <div class="dropdown-divider"></div>
                                        <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#delete-modal">{{ __('Delete') }}</button>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </section>

        @if ($profile)
            @if ($profile->reason && $profile->status == 'blocked')
                <section class="ud-note ud-note--red" role="alert">
                    <div><strong>{{ __('Blocked Reason') }}</strong><div>{{ $profile->reason }}</div></div>
                </section>
            @endif

            @if ($duplicates->isNotEmpty())
                <section class="ud-note ud-note--red" role="alert">
                    <div>
                        <strong>{{ __('KTP number is used by another account') }}</strong>
                        <div>
                            {{ __('Same as') }}:
                            @foreach ($duplicates as $other)
                                <a href="{{ route('admin.users.show', $other['id']) }}">{{ $other['name'] }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @include('admin.user.partials.revision')

            @php
                $docsHave = collect($required)->filter(fn ($type) => $profile->identities->where('type', $type)->isNotEmpty())->count();
            @endphp

            <nav class="ud-tabs" role="tablist">
                <button type="button" class="active" role="tab" data-bs-toggle="pill" data-bs-target="#ud-info" aria-selected="true">{{ __('Summary') }}</button>
                <button type="button" role="tab" data-bs-toggle="pill" data-bs-target="#ud-docs" aria-selected="false">{{ __('Documents') }} {{ $docsHave }}/{{ count($required) }}</button>
                <button type="button" role="tab" data-bs-toggle="pill" data-bs-target="#ud-contracts" aria-selected="false">{{ __('Contracts') }}</button>
            </nav>

            <div class="tab-content">
                {{-- Summary --}}
                <div class="tab-pane fade show active" id="ud-info" role="tabpanel">
                    <div class="ud-cols">
                        <div class="ud-stack">
                            <section class="ud-sec">
                                <h2>{{ __('Personal Info') }}</h2>
                                <dl>
                                    <div><dt>{{ __('First Name') }}</dt><dd>{{ $dash($profile->firstname) }}</dd></div>
                                    <div><dt>{{ __('Last Name') }}</dt><dd>{{ $dash($profile->lastname) }}</dd></div>
                                    <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                                    <div><dt>{{ __('Phone') }}</dt><dd>{{ $dash($phone) }}</dd></div>
                                    @if ($profile->is_company)
                                        <div class="ud-full"><dt>{{ __('Company Name') }}</dt><dd>{{ $dash($profile->companyname) }}</dd></div>
                                    @endif
                                </dl>
                            </section>
                            <section class="ud-sec">
                                <h2>{{ __('Address') }}</h2>
                                <dl>
                                    <div class="ud-full"><dt>{{ __('Address 1') }}</dt><dd>{{ $dash($profile->address1) }}</dd></div>
                                    @if (filled($profile->address2))
                                        <div class="ud-full"><dt>{{ __('Address 2') }}</dt><dd>{{ $profile->address2 }}</dd></div>
                                    @endif
                                    @if ($profile->country == 'ID')
                                        <div><dt>{{ __('Kelurahan') }}</dt><dd>{{ $dash($profile->kelurahan) }}</dd></div>
                                        <div><dt>{{ __('Kecamatan') }}</dt><dd>{{ $dash($profile->kecamatan) }}</dd></div>
                                        <div><dt>{{ __('Kota') }}</dt><dd>{{ $dash($profile->kota) }}</dd></div>
                                        <div><dt>{{ __('Provinsi') }}</dt><dd>{{ $dash($profile->provinsi) }}</dd></div>
                                        <div><dt>{{ __('Kode Pos') }}</dt><dd>{{ $dash($profile->zip) }}</dd></div>
                                    @else
                                        <div><dt>{{ __('City') }}</dt><dd>{{ $dash($profile->city) }}</dd></div>
                                        <div><dt>{{ __('State') }}</dt><dd>{{ $dash($profile->state) }}</dd></div>
                                        <div><dt>{{ __('Zip') }}</dt><dd>{{ $dash($profile->zip) }}</dd></div>
                                    @endif
                                    <div><dt>{{ __('Country') }}</dt><dd>{{ $dash($profile->countryname) }}</dd></div>
                                </dl>
                            </section>
                            <section class="ud-sec">
                                <h2>{{ __('Bank Account') }}</h2>
                                <dl>
                                    <div><dt>{{ __('Nama Bank') }}</dt><dd>{{ $dash($profile->bankname) }}</dd></div>
                                    <div><dt>{{ __('Cabang Bank') }}</dt><dd>{{ $dash($profile->bankbranch) }}</dd></div>
                                    <div><dt>{{ __('Nama Pemilik Rekening') }}</dt><dd>{{ $dash($profile->accountname) }}</dd></div>
                                    <div><dt>{{ __('Nomor Rekening') }}</dt><dd>{{ $dash($profile->accountnumber) }}</dd></div>
                                </dl>
                            </section>
                        </div>

                        <div class="ud-stack">
                            <section class="ud-sec">
                                <h2>{{ __('Features') }}</h2>
                                @php
                                    $features = [
                                        ['aggregator', 'Aggregator', $profile->feature_aggregator],
                                        ['publishing', 'Publishing', $profile->feature_publishing],
                                        ['mcn', __('Multi-Channel Network'), $profile->feature_mcn],
                                    ];
                                @endphp
                                @foreach ($features as [$key, $label, $on])
                                    <div class="ud-line">
                                        <span>{{ $label }}</span>
                                        @can('manage-user-features')
                                            <button type="button" class="ud-sw" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}" data-bs-toggle="modal" data-bs-target="#{{ $on ? 'disable' : 'enable' }}-{{ $key }}-modal"></button>
                                        @else
                                            <span class="{{ $on ? 'ud-ok' : 'ud-no' }}">{{ $on ? __('Active') : __('Inactive') }}</span>
                                        @endcan
                                    </div>
                                @endforeach
                            </section>
                            <section class="ud-sec">
                                <h2>{{ __('Document Completeness') }}</h2>
                                @foreach ($required as $type)
                                    @php $has = $profile->identities->where('type', $type)->isNotEmpty(); @endphp
                                    <div class="ud-line">
                                        <span>{{ $identitymap[$type] }}</span>
                                        <span class="{{ $has ? 'ud-ok' : 'ud-no' }}">{{ $has ? '✓ ' . __('Uploaded') : '✕ ' . __('Not uploaded yet') }}</span>
                                    </div>
                                @endforeach
                            </section>
                        </div>
                    </div>
                </div>

                {{-- Documents --}}
                <div class="tab-pane fade" id="ud-docs" role="tabpanel">
                    <div class="ud-docs">
                        @foreach ($required as $req)
                            @php $identity = $profile->identities->where('type', $req)->first(); @endphp
                            @if (! $identity)
                                <div class="ud-doc ud-doc--missing">
                                    <div class="ud-thumb">{{ __('Not uploaded yet') }}</div>
                                    <div class="ud-doc-meta"><span>{{ $identitymap[$req] }}</span></div>
                                </div>
                            @elseif (Str::startsWith($identity->mime_type, 'image/'))
                                <a href="{{ $identity->url }}" target="_blank" rel="noopener" class="ud-doc">
                                    <div class="ud-thumb">
                                        <img alt="{{ $identitymap[$req] }}" class="document d-none" id="{{ $identity->type }}" data-url="{{ $identity->url }}" @if($identity->type == 'signature') style="background-color: #ffffff" @endif>
                                        <div class="document" id="{{ $identity->type }}-spinner">
                                            <div class="spinner-grow" style="width: 3rem; height: 3rem;"><span class="visually-hidden">{{ __('Loading...') }}</span></div>
                                        </div>
                                    </div>
                                    <div class="ud-doc-meta"><span>{{ $identitymap[$req] }}</span><i class="material-icons-outlined">open_in_new</i></div>
                                </a>
                            @else
                                <a href="{{ $identity->url }}" target="_blank" rel="noopener" class="ud-doc">
                                    <div class="ud-thumb" id="{{ $identity->type }}-spinner"><i class="material-icons-outlined" style="font-size: 5rem">file_present</i></div>
                                    <div class="ud-doc-meta"><span>{{ $identitymap[$req] }}</span><i class="material-icons-outlined">open_in_new</i></div>
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>

                {{-- Contracts --}}
                <div class="tab-pane fade" id="ud-contracts" role="tabpanel">
                    @php
                        // One list, the same way the customer sees it.
                        $types = [
                            'aggregator' => 'Aggregator',
                            'publishing' => 'Publishing',
                            'mcn' => 'Multi-Channel Network',
                        ];
                        $contracts = $profile->contracts
                            ->whereIn('type', array_keys($types))
                            ->sortByDesc('created_at');
                    @endphp
                    <section class="ud-sec ud-sec--flush">
                        @can('generate-contracts')
                            <div class="ud-bar">
                                <button type="button" class="ud-btn ud-btn--main" data-bs-toggle="modal" data-bs-target="#aggregator-contract-modal">+ {{ __('New Aggregator Contract') }}</button>
                                <button type="button" class="ud-btn ud-btn--main" data-bs-toggle="modal" data-bs-target="#publishing-contract-modal">+ {{ __('New Publishing Contract') }}</button>
                            </div>
                        @endcan
                        @if ($contracts->count() > 0)
                            <div class="ud-scroll">
                                <table class="ud-grid">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Document Number') }}</th>
                                            <th>{{ __('Type') }}</th>
                                            <th>{{ __('Date Created') }}</th>
                                            <th>{{ __('Actions') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($contracts as $contract)
                                            @php
                                                // MCN has no contract routes at all, so those rows carry no actions.
                                                $actions = match ($contract->type) {
                                                    'aggregator' => [
                                                        'raw' => route('admin.releases.contract.view_raw', ['id' => $contract->id]),
                                                        'rawv2' => route('v2.admin.contract.pdf', ['contract' => $contract->id]),
                                                        'uploaded' => route('admin.releases.contract.view_uploaded', ['id' => $contract->id]),
                                                        'upload' => route('admin.releases.contract.pdf_upload', ['id' => $contract->id]),
                                                        'upload_method' => null,
                                                        'destroy' => route('admin.releases.contract.destroy', ['id' => $contract->id]),
                                                    ],
                                                    'publishing' => [
                                                        'raw' => route('admin.publishing.contract.view', ['id' => $contract->id]),
                                                        'rawv2' => route('v2.admin.contract.pdf', ['contract' => $contract->id]),
                                                        'uploaded' => route('admin.publishing.contract.view_uploaded', ['id' => $contract->id]),
                                                        'upload' => route('admin.publishing.contract.upload', ['id' => $contract->id]),
                                                        'upload_method' => 'PUT',
                                                        'destroy' => route('admin.publishing.contract.destroy', ['id' => $contract->id]),
                                                    ],
                                                    default => null,
                                                };
                                            @endphp
                                            <tr>
                                                <td>
                                                    {{ $contract->docnum ?: '-' }}
                                                    @if ($contract->type == 'publishing')
                                                        {{-- Which songs it covers: the whole catalogue or one song. Deleting the wrong one is otherwise easy. --}}
                                                        <small class="d-block ud-muted">{{ $contract->subject }}</small>
                                                    @endif
                                                </td>
                                                <td>{{ $types[$contract->type] }}</td>
                                                <td>{{ $contract->created_at }}</td>
                                                <td>
                                                    @if ($actions)
                                                        <div class="dropdown">
                                                            <button type="button" class="ud-btn" data-bs-toggle="dropdown" aria-expanded="false">{{ __('Actions') }} &#9662;</button>
                                                            <div class="dropdown-menu dropdown-menu-end">
                                                                @can('view-contracts')
                                                                    <a class="dropdown-item" href="{{ $actions['raw'] }}" target="_blank">{{ __('Print Raw') }}</a>
                                                                    <a class="dropdown-item" href="{{ $actions['rawv2'] }}" target="_blank">{{ __('Print Raw (v2)') }}</a>
                                                                    @if ($contract->file)
                                                                        <a class="dropdown-item" href="{{ $actions['uploaded'] }}" target="_blank">{{ __('Print Uploaded') }}</a>
                                                                    @endif
                                                                @endcan
                                                                @can('upload-contracts')
                                                                    <form action="{{ $actions['upload'] }}" method="POST" enctype="multipart/form-data" class="upload-pdf-form">
                                                                        @csrf
                                                                        @if ($actions['upload_method'])
                                                                            @method($actions['upload_method'])
                                                                        @endif
                                                                        <label for="upload-pdf-{{ $contract->id }}" class="dropdown-item text-primary">{{ __('Upload document') }}</label>
                                                                        <input name="file" id="upload-pdf-{{ $contract->id }}" type="file" class="d-none upload-pdf-input" accept=".pdf">
                                                                    </form>
                                                                @endcan
                                                                @can('delete-contracts')
                                                                    <div class="dropdown-divider"></div>
                                                                    <form action="{{ $actions['destroy'] }}" method="POST" onsubmit='return confirm(@json(__("Delete this contract? This cannot be undone.")))'>
                                                                        @csrf
                                                                        @method('DELETE')
                                                                        <button type="submit" class="dropdown-item text-danger">{{ __('Delete') }}</button>
                                                                    </form>
                                                                @endcan
                                                            </div>
                                                        </div>
                                                    @else
                                                        <span class="ud-muted">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="ud-empty">{{ __('No contract found') }}</p>
                        @endif
                    </section>
                </div>
            </div>
        @endif
    </div>
@endsection
@push('modals')
    @if($user->profile)
        @can('generate-contracts')
            {{-- Aggregator Contract Modal --}}
            <div class="modal fade" id="aggregator-contract-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0 py-2">
                            <h5 class="modal-title">{{ __('Aggregator Contract') }}</h5>
                            <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                <i class="material-icons-outlined">close</i>
                            </a>
                        </div>
                        <div class="modal-body">
                            <p>{{ __('Please input the contract details') }}</p>
                            <form id="aggregator-contract-form" action="{{ route('admin.releases.contract.store') }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                <input type="hidden" name="profileid" value="{{ $user->profile->id }}">
                                <input type="hidden" name="type" value="aggregator">
                                <div class="row">
                                    <div class="col-md-5 mb-3">
                                        <label for="number">{{ __('Document Number') }} <span class="text-danger">*</span></label>
                                        <input type="number" name="number" class="form-control" required>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="month">{{ __('Month') }} <span class="text-danger">*</span></label>
                                        <select type="text" name="month" class="form-control" required>
                                            <option value="1">{{ __('January (I)') }}</option>
                                            <option value="2">{{ __('February (II)') }}</option>
                                            <option value="3">{{ __('March (III)') }}</option>
                                            <option value="4">{{ __('April (IV)') }}</option>
                                            <option value="5">{{ __('May (V)') }}</option>
                                            <option value="6">{{ __('June (VI)') }}</option>
                                            <option value="7">{{ __('July (VII)') }}</option>
                                            <option value="8">{{ __('August (VIII)') }}</option>
                                            <option value="9">{{ __('September (IX)') }}</option>
                                            <option value="10">{{ __('October (X)') }}</option>
                                            <option value="11">{{ __('November (XI)') }}</option>
                                            <option value="12">{{ __('December (XII)') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="year">{{ __('Year') }} <span class="text-danger">*</span></label>
                                        <input type="text" name="year" class="form-control" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label for="pdf">{{ __('PDF file (optional)') }}</label>
                                        <input type="file" name="pdf" class="form-control" accept="application/pdf">
                                    </div>
                                </div>

                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button class="btn btn-primary" type="submit" form="aggregator-contract-form">{{ __('Create Contract') }}</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Publishing Contract Modal --}}
            <div class="modal fade" id="publishing-contract-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0 py-2">
                            <h5 class="modal-title">{{ __('Publishing Contract') }}</h5>
                            <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                <i class="material-icons-outlined">close</i>
                            </a>
                        </div>
                        <div class="modal-body">
                            <p>{{ __('Please input the contract details') }}</p>
                            <form id="publishing-contract-form" action="{{ route('admin.publishing.contract.store') }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                <input type="hidden" name="profileid" value="{{ $user->profile->id }}">
                                <input type="hidden" name="type" value="publishing">
                                <div class="row">
                                    <div class="col-md-5 mb-3">
                                        <label for="number">{{ __('Document Number') }} <span class="text-danger">*</span></label>
                                        <input type="number" name="number" class="form-control" required>
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label for="month">{{ __('Month') }} <span class="text-danger">*</span></label>
                                        <select type="text" name="month" class="form-control" required>
                                            <option value="1">{{ __('January (I)') }}</option>
                                            <option value="2">{{ __('February (II)') }}</option>
                                            <option value="3">{{ __('March (III)') }}</option>
                                            <option value="4">{{ __('April (IV)') }}</option>
                                            <option value="5">{{ __('May (V)') }}</option>
                                            <option value="6">{{ __('June (VI)') }}</option>
                                            <option value="7">{{ __('July (VII)') }}</option>
                                            <option value="8">{{ __('August (VIII)') }}</option>
                                            <option value="9">{{ __('September (IX)') }}</option>
                                            <option value="10">{{ __('October (X)') }}</option>
                                            <option value="11">{{ __('November (XI)') }}</option>
                                            <option value="12">{{ __('December (XII)') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="year">{{ __('Year') }} <span class="text-danger">*</span></label>
                                        <input type="text" name="year" class="form-control" required>
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label for="pdf">{{ __('PDF file (optional)') }}</label>
                                        <input type="file" name="pdf" class="form-control" accept="application/pdf">
                                    </div>
                                </div>

                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button class="btn btn-primary" type="submit" form="publishing-contract-form">{{ __('Create Contract') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        @endcan

        @can('manage-user-status')
            {{-- Verify Modal --}}
            @if($user->profile->status == 'pending')
                <div class="modal fade" id="verify-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Verify User') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.verify', $user->id) }}" method="POST" id="verify-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to verify this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-success" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-success" form="verify-form">{{ __('Verify User') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Verify Email Modal --}}
            @if($user->email_verified_at == null)
                <div class="modal fade" id="verify-email-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Verify Email') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.verify_email', $user->id) }}" method="POST" id="verify-email-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to verify this user\'s email?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-success" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-success" form="verify-email-form">{{ __('Verify Email') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Block Modal --}}
            @if($user->profile->status != 'blocked')
                <div class="modal fade" id="block-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Block User') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.block', $user->id) }}" method="POST" id="block-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to block this user?') }}</p>
                                    <textarea class="form-control" name="reason" id="" cols="30" rows="3" placeholder="Provide your message to the user" required></textarea>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger" form="block-form">{{ __('Block User') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Notify User Modal --}}
            <div class="modal fade" id="notify-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0 py-2">
                            <h5 class="modal-title">{{ __('Notify User') }}</h5>
                            <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                <i class="material-icons-outlined">close</i>
                            </a>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('admin.users.notify', $user->id) }}" method="POST" id="notify-form">
                                @csrf
                                @method('PUT')
                                <textarea class="form-control" name="reason" id="" cols="30" rows="3" placeholder="Provide your message to the user" required></textarea>
                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-primary" form="notify-form">{{ __('Notify User') }}</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Unblock Modal --}}
            @if($user->profile->status == 'blocked')
                <div class="modal fade" id="unblock-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Unblock User') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.unblock', $user->id) }}" method="POST" id="unblock-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to unblock this user?') }}</p>
                                    <textarea class="form-control" name="reason" id="" cols="30" rows="3" placeholder="Provide your message to the user" required></textarea>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger" form="unblock-form">{{ __('Unblock User') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endcan

        @can('manage-user-features')
            {{-- Enable aggregator modal --}}
            @if(!$user->profile->feature_aggregator)
                <div class="modal fade" id="enable-aggregator-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Enable aggregator feature') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.aggregator.enable', [$user->id]) }}" method="POST" id="enable-aggregator-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to enable aggregator feature for this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-primary" form="enable-aggregator-form">{{ __('Enable aggregator') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- disable aggregator modal --}}
            @if($user->profile->feature_aggregator)
                <div class="modal fade" id="disable-aggregator-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Disable aggregator feature') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.aggregator.disable', [$user->id]) }}" method="POST" id="disable-aggregator-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to disable aggregator feature for this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger" form="disable-aggregator-form">{{ __('Disable feature') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Publishing Enable Modal --}}
            @if(!$user->profile->feature_publishing)
                <div class="modal fade" id="enable-publishing-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Enable publishing feature') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.publishing.enable', [$user->id]) }}" method="POST" id="enable-publishing-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to enable publishing feature for this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-primary" form="enable-publishing-form">{{ __('Enable publishing') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Publishing Disable Modal --}}
            @if($user->profile->feature_publishing)
                <div class="modal fade" id="disable-publishing-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Disable publishing feature') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.publishing.disable', [$user->id]) }}" method="POST" id="disable-publishing-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to disable publishing feature for this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger" form="disable-publishing-form">{{ __('Disable feature') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Multi-Channel Network Enable Modal --}}
            @if(!$user->profile->feature_mcn)
                <div class="modal fade" id="enable-mcn-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Enable Multi-Channel Network feature') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.mcn.enable', [$user->id]) }}" method="POST" id="enable-mcn-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to enable Multi-Channel Network feature for this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-primary" form="enable-mcn-form">{{ __('Enable mcn') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Multi-Channel Network Disable Modal --}}
            @if($user->profile->feature_mcn)
                <div class="modal fade" id="disable-mcn-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Disable Multi-Channel Network feature') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.mcn.disable', [$user->id]) }}" method="POST" id="disable-mcn-form">
                                    @csrf
                                    @method('PUT')
                                    <p>{{ __('Are you sure you want to disable Multi-Channel Network feature for this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger" form="disable-mcn-form">{{ __('Disable feature') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endcan

        @can('impersonate-users')
            {{-- Impersonate Modal --}}
            <div class="modal fade" id="impersonate-modal">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-bottom-0 py-2">
                            <h5 class="modal-title">{{ __('Impersonate User') }}</h5>
                            <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                <i class="material-icons-outlined">close</i>
                            </a>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('admin.impersonate', $user->id) }}" method="POST" id="impersonate-form">
                                @csrf
                                <p>{{ __('Do you want to impersonate this user?') }}</p>
                            </form>
                        </div>
                        <div class="modal-footer border-top-0">
                            <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-danger" form="impersonate-form">{{ __('Impersonate User') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        @endcan

        @can('delete-users')
            {{-- Delete Modal --}}
            @if(auth()->user()->id != $user->id)
                <div class="modal fade" id="delete-modal">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-bottom-0 py-2">
                                <h5 class="modal-title">{{ __('Delete User') }}</h5>
                                <a href="javascript:;" class="primaery-menu-close" data-bs-dismiss="modal">
                                    <i class="material-icons-outlined">close</i>
                                </a>
                            </div>
                            <div class="modal-body">
                                <form action="{{ route('admin.users.destroy', $user->id) }}" method="POST" id="delete-form">
                                    @csrf
                                    @method('DELETE')
                                    <p>{{ __('Are you sure you want to delete this user?') }}</p>
                                </form>
                            </div>
                            <div class="modal-footer border-top-0">
                                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-danger" form="delete-form">{{ __('Delete User') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endcan
    @endif
@endpush
@push('css')
    <link href="{{ URL::asset('css/sf-user-detail.css') }}?v={{ filemtime(public_path('css/sf-user-detail.css')) }}" rel="stylesheet">
@endpush
@push('script')
    <script>
        function loadImageAsync(target) {
            if (!$(target).data('url')) {
                return;
            }
            const url = $(target).data('url');
            const downloadingImage  = new Image();
            downloadingImage.crossOrigin = "anonymous";
            downloadingImage.onload = function() {
                const canvas = document.createElement('canvas');
                canvas.width = this.width;
                canvas.height = this.height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(this, 0, 0);

                canvas.toBlob(blob => {
                    if (blob) {
                        const objectURL = URL.createObjectURL(blob);
                        $(target).attr('src', objectURL);
                        $(target).removeClass('d-none');
                        $(target + '-spinner').addClass('d-none');
                    }
                }, 'image/png');
            };
            downloadingImage.src = url;
        }

        $(document).ready(function() {
            var documents = ['#ktp','#npwppersonal','#npwpcompany','#nibcompany','#deed','#establishment','#signature'];
            documents.forEach(document => {
                loadImageAsync(document)
            });

            $('.upload-pdf-input').on('change', function(e) {
                var form = $(this).closest('form');
                form.submit();
            });
        });
    </script>
@endpush
