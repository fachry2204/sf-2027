@extends('layouts.app')
@section('title')
View User
@endsection
@section('header')
    <div class="admin-user-hero">
        <nav aria-label="breadcrumb" class="admin-user-breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.users.index') }}">{{ __('User Management') }}</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ __('View User') }}</li>
            </ol>
        </nav>

        <div class="admin-user-summary">
            <div class="admin-user-avatar" aria-hidden="true">
                {{ Str::upper(Str::substr($user->profile ? $user->profile->full_name : $user->full_name, 0, 1)) }}
            </div>
            <div class="admin-user-summary-copy">
                <h1>{{ $user->profile ? $user->profile->full_name : $user->full_name }}</h1>
                <div class="admin-user-contact">
                    <span>{{ $user->email }}</span>
                    @if($user->profile && $user->profile->phone)
                        <span class="admin-user-contact-separator">•</span>
                        <a href="https://wa.me/{{ $user->profile->phone[0] == '0' ? '62' . substr($user->profile->phone, 1) : $user->profile->phone }}" target="_blank" rel="noopener">{{ $user->profile->phone }} <i class='bx bxl-whatsapp'></i></a>
                    @endif
                </div>
                <div class="admin-user-statuses">
                    @if($user->is_admin)
                        <span class="admin-user-status admin-user-status--admin">Admin</span>
                    @endif
                    @if ($user->profile)
                        <span class="admin-user-status admin-user-status--{{ $user->profile->status }}">{{ Str::headline($user->profile->status) }}</span>
                    @endif
                </div>
            </div>
            @can('manage-user-status')
                @if($user->profile && $user->profile->status == 'pending')
                    <div class="btn-group admin-user-actions">
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#verify-modal">{{ __('Verify User') }}</button>
                        <button type="button" class="btn btn-outline-success split-bg-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="visually-hidden">{{ __('Toggle Dropdown') }}</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-right dropdown-menu-lg-end" style="">
                            <a href="{{ route('admin.users.edit', $user->id) }}" class="dropdown-item text-primary">{{ __('Edit User') }}</a>
                            <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#block-modal">{{ __('Block User') }}</button>
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#notify-modal">{{ __('Send Notification') }}</button>
                            @can('delete-users')
                                <div class="dropdown-divider"></div>
                                <button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#delete-modal">{{ __('Delete') }}</button>
                            @endcan
                        </div>
                    </div>
                @endif
            @endcan
            @if($user->profile && $user->profile->status != 'pending')
                <div class="admin-user-action-buttons">
                    @can('manage-user-status')
                        @if($user->profile->status == 'blocked')
                            <button type="button" class="btn admin-user-action-btn is-success" data-bs-toggle="modal" data-bs-target="#unblock-modal"><i class="material-icons-outlined">lock_open</i> {{ __('Unblock') }}</button>
                        @else
                            <button type="button" class="btn admin-user-action-btn is-warning" data-bs-toggle="modal" data-bs-target="#block-modal"><i class="material-icons-outlined">block</i> {{ __('Block') }}</button>
                        @endif
                        @if($user->email_verified_at == null)
                            <button type="button" class="btn admin-user-action-btn" data-bs-toggle="modal" data-bs-target="#verify-email-modal"><i class="material-icons-outlined">verified</i> {{ __('Verify email') }}</button>
                        @endif
                        <button type="button" class="btn admin-user-action-btn" data-bs-toggle="modal" data-bs-target="#notify-modal"><i class="material-icons-outlined">send</i> {{ __('Message') }}</button>
                    @endcan
                    @can('impersonate-users')
                        <button type="button" class="btn admin-user-action-btn" data-bs-toggle="modal" data-bs-target="#impersonate-modal"><i class="material-icons-outlined">visibility</i> {{ __('Impersonate') }}</button>
                    @endcan
                    @can('edit-users')
                        <a href="{{ route('admin.users.edit', $user->id) }}" class="btn admin-user-action-btn"><i class="material-icons-outlined">edit</i> {{ __('Edit') }}</a>
                    @endcan
                    @can('delete-users')
                        @if(auth()->user()->id != $user->id)
                            <button type="button" class="btn admin-user-action-btn is-danger" data-bs-toggle="modal" data-bs-target="#delete-modal"><i class="material-icons-outlined">delete</i> {{ __('Delete') }}</button>
                        @endif
                    @endcan
                </div>
            @endif
        </div>
    </div>
@endsection
@section('content')

    {{-- Profile Details --}}
    @if($user->profile)

        @include('admin.user.partials.revision')

        {{-- Display identity documents --}}
        <section class="admin-user-documents">
            <div class="admin-user-section-heading">
                <div>
                    <h2>{{ __('Identity Documents') }}</h2>
                    <p>{{ __('Review the verification files submitted by this user.') }}</p>
                </div>
                <span class="admin-user-document-count">{{ $user->profile->identities->count() }} uploaded</span>
            </div>
        <div class="row g-3 justify-content-center">
            @if ($user->profile->identities->count() > 0)
                @foreach ($required as $req)
                    @php
                        $identity = $user->profile->identities->where('type', $req)->first();
                    @endphp
                    @if ($identity)
                        @if(Str::startsWith($identity->mime_type, 'image/'))
                            <div class="col-lg-4 col-md-6">
                                <a href="{{ $identity->url }}" target="_blank" rel="noopener" class="identity-document-card">
                                    <div class="identity-document-preview">
                                    <img alt="{{ $identity->type }}" class="document d-none" id="{{ $identity->type }}" data-url="{{ $identity->url }}" @if($identity->type == 'signature') style="background-color: #ffffff" @endif>
                                    <div class="document" id="{{ $identity->type }}-spinner">
                                        <div class="spinner-grow " style="width: 3rem; height: 3rem;">
                                            <span class="visually-hidden">{{ __('Loading...') }}</span>
                                        </div>
                                    </div>
                                    </div>
                                    <div class="identity-document-meta"><span>{{ $identitymap[$identity->type] }}</span><i class="material-icons-outlined">open_in_new</i></div>
                                </a>
                            </div>
                        @else
                            <div class="col-lg-4 col-md-6">
                                <a href="{{ $identity->url }}" target="_blank" rel="noopener" class="identity-document-card">
                                    <div class="identity-document-preview document flex-column justify-content-end" id="{{ $identity->type }}-spinner">
                                        <div class="d-flex flex-grow-1">
                                            <i class="material-icons-outlined" style="margin: auto; font-size: 6.5rem">file_present</i>
                                        </div>
                                    </div>
                                    <div class="identity-document-meta"><span>{{ $identitymap[$identity->type] }}</span><i class="material-icons-outlined">open_in_new</i></div>
                                </a>
                            </div>
                        @endif
                    @endif
                @endforeach
            @else
                <div class="d-flex align-items-center justify-content-center w-100">
                    <h6 class="text-muted">{{ __('No identity documents found') }}</h6>
                </div>
            @endif
        </div>
        </section>

        {{-- Display blocked reason --}}
        @if($user->profile->reason && $user->profile->status == 'blocked')
            <div class="alert alert-danger">
                <div class="d-flex align-items-center">
                    <div class="ms-3">
                        <h6 class="mb-0 text-danger">{{ __('Blocked Reason') }}</h6>
                        <div>
                            {{ $user->profile->reason }}
                        </div>
                    </div>
                </div>
            </div>
        @endif
        
        {{-- Display profile details --}}
        <ul class="nav nav-pills admin-user-tabs mb-4">
            <li class="nav-item">
                <a class="nav-link active" data-bs-toggle="pill" href="#tabs-details" role="tab" aria-selected="true">
                    <div class="d-flex align-items-center">
                        <div class="tab-icon"><i class="material-icons-outlined me-1">info</i>
                        </div>
                        <div class="tab-title">{{ __('Profile Details') }}</div>
                    </div>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="pill" href="#tabs-contracts" role="tab" aria-selected="true">
                    <div class="d-flex align-items-center">
                        <div class="tab-icon"><i class="material-icons-outlined me-1">description</i>
                        </div>
                        <div class="tab-title">{{ __('Contracts') }}</div>
                    </div>
                </a>
            </li>
        </ul>
        <div class="tab-content">

            {{-- Registration Info --}}
            <div class="tab-pane fade show active pb-5" id="tabs-details" role="tabpanel" aria-labelledby="tabs-details-tab">
                <div class="row detail-blocks">

                    {{-- Address --}}
                    <div class="col-lg-6">
                        <div class="row">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <h5 class="fw-bold">{{ __('Personal Info') }}</h5>
                                        <table class="table table-sm table-borderless mb-0">
                                            <tr><td class="text-muted">{{ __('First Name') }}</td><td>{{ $user->profile->firstname }}</td></tr>
                                            <tr><td class="text-muted">{{ __('Last Name') }}</td><td>{{ $user->profile->lastname }}</td></tr>
                                            <tr><td class="text-muted">Email</td><td>{{ $user->email }}</td></tr>
                                            <tr>
                                                <td class="text-muted">{{ __('Phone') }}</td>
                                                <td>
                                                    {{ $user->profile->phone }}
                                                    <a href="https://wa.me/{{ $user->profile->phone[0] == '0' ? '62' . substr($user->profile->phone, 1) : $user->profile->phone }}" target="_blank">
                                                        <i class='bx bxl-whatsapp'></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <h5 class="fw-bold">{{ __('Address') }}</h5>
                                        <table class="table table-sm table-borderless mb-0">
                                            <tr><td class="text-muted">{{ __('Address 1') }}</td><td>{{ $user->profile->address1 }}</td></tr>
                                            <tr><td class="text-muted">{{ __('Address 2') }}</td><td>{{ $user->profile->address2 }}</td></tr>

                                            @if($user->profile->country == 'ID')
                                                <tr><td class="text-muted">{{ __('Kecamatan') }}</td><td>{{ $user->profile->kecamatan }}</td></tr>
                                                <tr><td class="text-muted">{{ __('Kelurahan') }}</td><td>{{ $user->profile->kelurahan }}</td></tr>
                                                <tr><td class="text-muted">{{ __('Kota') }}</td><td>{{ $user->profile->kota }}</td></tr>
                                                <tr><td class="text-muted">{{ __('Provinsi') }}</td><td>{{ $user->profile->provinsi }}</td></tr>
                                                <tr><td class="text-muted">{{ __('Kode Pos') }}</td><td>{{ $user->profile->zip }}</td></tr>
                                            @else
                                                <tr><td class="text-muted">{{ __('City') }}</td><td>{{ $user->profile->city }}</td></tr>
                                                <tr><td class="text-muted">{{ __('State') }}</td><td>{{ $user->profile->state }}</td></tr>
                                                <tr><td class="text-muted">{{ __('Zip') }}</td><td>{{ $user->profile->zip }}</td></tr>
                                            @endif
                                            <tr><td class="text-muted">{{ __('Country') }}</td><td>{{ $user->profile->countryname }}</td></tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <h5 class="fw-bold">{{ __('Bank Account') }}</h5>
                                        <table class="table table-sm table-borderless mb-0">
                                            <tr><td class="text-muted">{{ __('Nama Bank') }}</td><td>{{ $user->profile->bankname }}</td></tr>
                                            <tr><td class="text-muted">{{ __('Cabang Bank') }}</td><td>{{ $user->profile->bankbranch }}</td></tr>
                                            <tr><td class="text-muted">{{ __('Nama Pemilik Rekening') }}</td><td>{{ $user->profile->accountname }}</td></tr>
                                            <tr><td class="text-muted">{{ __('Nomor Rekening') }}</td><td>{{ $user->profile->accountnumber }}</td></tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="row">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <h5 class="fw-bold">{{ __('Registration Info') }}</h5>
                                        <table class="table table-sm table-borderless mb-0">
                                            <tr>
                                                <td class="text-muted">{{ __('Type') }}</td><td>{{ $user->profile->is_company ? 'Company' : 'Personal' }}</td>
                                            </tr>
                                            @if($user->profile->is_company)
                                                <tr><td class="text-muted">{{ __('Company Name') }}</td><td>{{ $user->profile->companyname }}</td></tr>
                                            @endif
                                            <tr>
                                                <td class="text-muted">{{ __('Features') }}</td>
                                                <td>
                                                    <ul class="list-unstyled">
                                                        @if($user->profile->feature_aggregator)
                                                            <li>Aggregator</li>
                                                        @endif
                                                        @if($user->profile->feature_publishing)
                                                            <li>Publishing</li>
                                                        @endif
                                                        @if($user->profile->feature_mcn)
                                                            <li>{{ __('Multi-Channel Network') }}</li>
                                                        @endif
                                                    </ul>
                                                </td>
                                            </tr>

                                            @can('manage-user-features')
                                                @if(!$user->profile->feature_aggregator)
                                                    <tr><td colspan="2"><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#enable-aggregator-modal">{{ __('Enable aggregator feature') }}</a></td></tr>
                                                @endif
                                                @if($user->profile->feature_aggregator)
                                                    <tr><td colspan="2"><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#disable-aggregator-modal">{{ __('Disable aggregator feature') }}</a></td></tr>
                                                @endif
                                                @if(!$user->profile->feature_publishing)
                                                    <tr><td colspan="2"><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#enable-publishing-modal">{{ __('Enable publishing feature') }}</a></td></tr>
                                                @endif
                                                @if($user->profile->feature_publishing)
                                                    <tr><td colspan="2"><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#disable-publishing-modal">{{ __('Disable publishing feature') }}</a></td></tr>
                                                @endif
                                                @if(!$user->profile->feature_mcn)
                                                    <tr><td colspan="2"><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#enable-mcn-modal">{{ __('Enable Multi-Channel Network feature') }}</a></td></tr>
                                                @endif
                                                @if($user->profile->feature_mcn)
                                                    <tr><td colspan="2"><a href="javascript:;" data-bs-toggle="modal" data-bs-target="#disable-mcn-modal">{{ __('Disable Multi-Channel Network feature') }}</a></td></tr>
                                                @endif
                                            @endcan
                                        </table>
                                    </div>
                                </div>
                            </div>
                            {{-- <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <h5 class="fw-bold">Documents</h5>
                                        <table class="table table-sm table-borderless mb-0">
                                            @if($user->profile->dir_root)
                                                <tr><td><a href="https://drive.google.com/drive/folders/{{ $user->profile->dir_root }}" target="_blank">Google Drive Folder</a></td></tr>
                                                @if($user->profile->dir_aggregator)
                                                    <tr><td><a href="https://drive.google.com/drive/folders/{{ $user->profile->dir_aggregator }}" target="_blank">Surat Perjanjian Aggregator</a></td></tr>
                                                @endif
                                                @if($user->profile->dir_publishing)
                                                    <tr><td><a href="https://drive.google.com/drive/folders/{{ $user->profile->dir_publishing }}" target="_blank">Surat Perjanjian Publishing</a></td></tr>
                                                @endif
                                                @if($user->profile->dir_mcn)
                                                    <tr><td><a href="https://drive.google.com/drive/folders/{{ $user->profile->dir_mcn }}" target="_blank">Surat Perjanjian MCN</a></td></tr>
                                                @endif
                                            @endif
                                        </table>
                                    </div>
                                </div>
                            </div> --}}
                        </div>
                    </div>
                </div>
            </div>

            {{-- Contracts --}}
            <div class="tab-pane fade pb-5" id="tabs-contracts" role="tabpanel" aria-labelledby="tabs-contracts-tab">
                @php
                    // One list, the same way the customer sees it. Three cards
                    // asked the reader to know which product a document belonged
                    // to before they could find it.
                    $types = [
                        'aggregator' => 'Aggregator',
                        'publishing' => 'Publishing',
                        'mcn' => 'Multi-Channel Network',
                    ];
                    $contracts = $user->profile->contracts
                        ->whereIn('type', array_keys($types))
                        ->sortByDesc('created_at');
                @endphp
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h5 class="fw-bold mb-0">{{ __('Contracts') }}</h5>
                            @can('generate-contracts')
                                <div class="d-flex flex-wrap justify-content-end" style="gap: 8px">
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#aggregator-contract-modal">{{ __('New Aggregator Contract') }}</button>
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#publishing-contract-modal">{{ __('New Publishing Contract') }}</button>
                                </div>
                            @endcan
                        </div>
                        @if ($contracts->count() > 0)
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Document Number') }}</th>
                                            <th>{{ __('Type') }}</th>
                                            <th>{{ __('Date Created') }}</th>
                                            <th class="text-center">{{ __('Actions') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($contracts as $contract)
                                            @php
                                                // MCN has no contract routes at all, so those rows
                                                // carry no actions.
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
                                                        {{-- Which songs it covers: the whole catalogue for an
                                                             agreement raised against the profile, one song for
                                                             one raised from a request. Deleting the wrong one
                                                             is otherwise easy. --}}
                                                        <small class="d-block text-muted">{{ $contract->subject }}</small>
                                                    @endif
                                                </td>
                                                <td>{{ $types[$contract->type] }}</td>
                                                <td>{{ $contract->created_at }}</td>
                                                <td class="text-center">
                                                    @if ($actions)
                                                        <i class="bx bx-dots-vertical-rounded" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 1.5em; cursor: pointer"></i>
                                                        <div class="dropdown-menu dropdown-menu-right dropdown-menu-lg-end">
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
                                                                <form action="{{ $actions['destroy'] }}" method="POST">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="dropdown-item text-danger">{{ __('Delete') }}</button>
                                                                </form>
                                                            @endcan
                                                        </div>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="d-flex align-items-center justify-content-center w-100" style="height: 200px">
                                <h6 class="text-muted">{{ __('No contract found') }}</h6>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif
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
    <style>
        :root {
            --user-detail-surface: #0d2842;
            --user-detail-surface-strong: #0a2138;
            --user-detail-border: #245981;
            --user-detail-text: #f4f8ff;
            --user-detail-muted: #9ec7ed;
            --user-detail-accent: #ff7048;
        }

        .admin-user-hero {
            margin-bottom: 2.25rem;
        }

        .admin-user-breadcrumb .breadcrumb-item,
        .admin-user-breadcrumb .breadcrumb-item.active {
            color: var(--user-detail-muted);
            font-size: .86rem;
            font-weight: 600;
        }

        .admin-user-breadcrumb .breadcrumb-item + .breadcrumb-item::before {
            color: #5781a4;
        }

        .admin-user-breadcrumb a { color: #ff9a45; }

        .admin-user-summary {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.45rem 1.55rem;
            margin-top: .85rem;
            color: var(--user-detail-text);
            background: linear-gradient(110deg, rgba(27,27,27,.98), rgba(19,19,19,.96));
            border: 1px solid var(--user-detail-border);
            border-radius: 16px;
            box-shadow: 0 14px 32px rgba(0, 0, 0, .18);
        }

        .admin-user-avatar {
            display: grid;
            flex: 0 0 58px;
            width: 58px;
            height: 58px;
            place-items: center;
            border-radius: 50%;
            color: #0a0a0a;
            background: #ff6a00;
            box-shadow: 0 0 0 5px rgba(255, 112, 72, .12);
            font-size: 1.35rem;
            font-weight: 800;
        }

        .admin-user-summary-copy { min-width: 0; }
        .admin-user-summary h1 {
            margin: 0 0 .3rem;
            color: var(--user-detail-text);
            font-size: clamp(1.45rem, 2.2vw, 2rem);
            font-weight: 800;
            letter-spacing: -.025em;
        }

        .admin-user-contact,
        .admin-user-statuses {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .45rem;
        }

        .admin-user-contact { color: var(--user-detail-muted); font-size: .92rem; }
        .admin-user-contact a { color: #7fc4ff; }
        .admin-user-contact-separator { color: #527796; }
        .admin-user-statuses { margin-top: .7rem; }

        .admin-user-status,
        .admin-user-document-count {
            display: inline-flex;
            align-items: center;
            min-height: 25px;
            padding: .22rem .62rem;
            border-radius: 999px;
            font-size: .73rem;
            font-weight: 800;
            letter-spacing: .01em;
        }

        .admin-user-status--pending { color: #4e3400; background: #ffd15c; }
        .admin-user-status--verified { color: #063f30; background: #50dfaa; }
        .admin-user-status--blocked { color: #fff; background: #ef5c6d; }
        .admin-user-status--admin { color: #0a3152; background: #dceeff; }
        .admin-user-status--unknown { color: #fff; background: #537795; }

        .admin-user-actions { margin-left: auto; }
        .admin-user-actions .btn {
            min-height: 39px;
            padding: .55rem .95rem;
            border-radius: 9px 0 0 9px;
            font-size: .86rem;
            font-weight: 800;
        }
        .admin-user-actions .dropdown-toggle-split { border-radius: 0 9px 9px 0; }

        .admin-user-action-buttons {
            display: flex;
            flex: 0 1 auto;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: .45rem;
            margin-left: auto;
        }
        .admin-user-action-btn {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            min-height: 34px;
            padding: .42rem .65rem;
            border: 1px solid #407aa5;
            border-radius: 8px;
            color: #d9edff;
            background: rgba(36,36,36,.55);
            font-size: .76rem;
            font-weight: 800;
            line-height: 1;
        }
        .admin-user-action-btn:hover { color: #fff; border-color: #75bfff; background: #313131; }
        .admin-user-action-btn .material-icons-outlined { font-size: .95rem; }
        .admin-user-action-btn.is-warning { color: #ffd09a; border-color: #a56735; background: rgba(112, 61, 29, .42); }
        .admin-user-action-btn.is-success { color: #a7ebcc; border-color: #3f9475; background: rgba(23, 102, 74, .38); }
        .admin-user-action-btn.is-danger { color: #ffc0c8; border-color: #a64d5d; background: rgba(117, 38, 52, .4); }

        .admin-user-documents {
            padding: 1.45rem;
            margin: 0 0 1.65rem;
            background: rgba(23,23,23,.92);
            border: 1px solid var(--user-detail-border);
            border-radius: 16px;
        }

        .admin-user-section-heading {
            display: flex;
            justify-content: space-between;
            align-items: start;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .admin-user-section-heading h2 {
            margin: 0;
            color: var(--user-detail-text);
            font-size: 1.08rem;
            font-weight: 800;
        }
        .admin-user-section-heading p { margin: .25rem 0 0; color: var(--user-detail-muted); font-size: .83rem; }
        .admin-user-document-count { color: #b9daf6; background: rgba(68, 134, 184, .18); white-space: nowrap; }

        .identity-document-card {
            display: block;
            overflow: hidden;
            color: var(--user-detail-text);
            background: var(--user-detail-surface-strong);
            border: 1px solid #275d85;
            border-radius: 12px;
            text-decoration: none;
            transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
        }
        .identity-document-card:hover {
            color: var(--user-detail-text);
            border-color: #58a9e8;
            box-shadow: 0 12px 22px rgba(0, 0, 0, .2);
            transform: translateY(-2px);
        }
        .identity-document-preview {
            display: grid;
            width: 100%;
            height: 168px;
            place-items: center;
            overflow: hidden;
            background: #141414;
        }
        .identity-document-preview .document { width: 100%; height: 100%; }
        .identity-document-preview .spinner-grow { color: #69b8f3; }
        .identity-document-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            min-height: 47px;
            padding: .7rem .85rem;
            color: #d9ebfb;
            font-size: .84rem;
            font-weight: 700;
        }
        .identity-document-meta i { color: #7abcf1; font-size: 1.05rem; }

        .admin-user-tabs {
            gap: .55rem;
            padding: .38rem;
            width: fit-content;
            border: 1px solid #24577e;
            border-radius: 11px;
            background: #161616;
        }
        .admin-user-tabs .nav-link {
            padding: .55rem .85rem;
            border-radius: 8px;
            color: #a8ceed;
            font-size: .86rem;
            font-weight: 800;
        }
        .admin-user-tabs .nav-link.active { color: #fff; background: var(--user-detail-accent); box-shadow: 0 6px 15px rgba(255, 112, 72, .22); }
        .admin-user-tabs .tab-icon { display: inline-flex; }

        .detail-blocks { --bs-gutter-x: 1rem; --bs-gutter-y: 1rem; }
        .detail-blocks > div > .row { --bs-gutter-y: 1rem; }
        .detail-blocks .card,
        #tabs-contracts .card {
            height: 100%;
            color: var(--user-detail-text);
            background: linear-gradient(145deg, rgba(25,25,25,.98), rgba(19,19,19,.98));
            border: 1px solid #22577f;
            border-radius: 14px;
            box-shadow: none;
        }
        .detail-blocks .card-body,
        #tabs-contracts .card-body { padding: 1.25rem; }
        .detail-blocks h5,
        #tabs-contracts h5 { margin-bottom: 1rem; color: var(--user-detail-text); font-size: 1rem; }
        .detail-blocks .table,
        #tabs-contracts .table { --bs-table-bg: transparent; --bs-table-color: #eaf5ff; margin: 0; }
        .detail-blocks .table tr + tr td,
        #tabs-contracts .table tr + tr td { border-top: 1px solid rgba(94, 157, 202, .14); }
        .detail-blocks .table td,
        #tabs-contracts .table td { padding: .55rem .25rem; vertical-align: top; }
        .detail-blocks .table td:first-child { color: #91b9dc !important; width: 43%; }
        .detail-blocks .table td:last-child { font-weight: 600; }
        .detail-blocks .table a,
        #tabs-contracts .table a { color: #75bcf4; }
        .detail-blocks .list-unstyled { margin: 0; }
        .detail-blocks .list-unstyled li + li { margin-top: .25rem; }

        /* Contracts are one vertical list instead of separate oversized cards. */
        .admin-user-contract-list {
            overflow: hidden;
            margin: 0;
            border: 1px solid #22577f;
            border-radius: 14px;
            background: linear-gradient(145deg, rgba(25,25,25,.98), rgba(19,19,19,.98));
        }
        .admin-user-contract-list > .col-12 { padding: 0; }
        .admin-user-contract-list > .col-12 + .col-12 { border-top: 1px solid rgba(94, 157, 202, .22); }
        .admin-user-contract-list .card {
            height: auto !important;
            background: transparent !important;
            border: 0 !important;
            border-radius: 0 !important;
        }
        .admin-user-contract-list .card-body {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: .7rem 1.15rem;
            padding: 1.05rem 1.25rem !important;
        }
        .admin-user-contract-list h5 { grid-column: 1; grid-row: 1; margin: 0 !important; font-size: .95rem !important; }
        .admin-user-contract-list .table-responsive {
            grid-column: 1 / -1;
            grid-row: 2;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }
        .admin-user-contract-list .table { width: 100%; }
        .admin-user-contract-list .table td { padding-top: .35rem !important; padding-bottom: .35rem !important; }
        .admin-user-contract-list .table td:last-child { white-space: nowrap; }
        .admin-user-contract-list .table-responsive > .d-flex {
            min-height: 0 !important;
            justify-content: flex-start !important;
        }
        .admin-user-contract-list .table-responsive h6 { margin: 0; color: #91b9dc !important; font-size: .84rem; }
        .admin-user-contract-list .card-body > .d-flex {
            grid-column: 2;
            grid-row: 1;
            width: auto !important;
        }
        .admin-user-contract-list .btn { min-width: 128px; padding: .48rem .75rem; font-size: .8rem; font-weight: 800; white-space: nowrap; }

        @media (max-width: 767.98px) {
            .admin-user-contract-list .card-body { display: block; padding: 1rem !important; }
            .admin-user-contract-list .table-responsive { margin-top: .7rem; }
            .admin-user-contract-list .btn { margin-top: .75rem; }
        }

        @media (min-width: 992px) {
            body:has(.admin-user-hero) .main-wrapper .main-content { max-width: 1440px; }

            .detail-blocks {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 1rem;
                margin: 0;
            }

            .detail-blocks > .col-lg-6,
            .detail-blocks > .col-lg-6 > .row { display: contents; }

            .detail-blocks > .col-lg-6 > .row > .col-12 {
                width: auto;
                padding: 0;
            }

            /* Personal and registration are balanced on the first row. */
            .detail-blocks > .col-lg-6:first-child > .row > .col-12:nth-child(1) { grid-column: 1; grid-row: 1; }
            .detail-blocks > .col-lg-6:nth-child(2) > .row > .col-12:nth-child(1) { grid-column: 2; grid-row: 1; }

            /* Address and bank details share the second row. */
            .detail-blocks > .col-lg-6:first-child > .row > .col-12:nth-child(2) { grid-column: 1; }
            .detail-blocks > .col-lg-6:first-child > .row > .col-12:nth-child(3) { grid-column: 2; }
            .detail-blocks > .col-lg-6:nth-child(2) > .row > .col-12:nth-child(2) { grid-column: 1 / -1; }
            .detail-blocks > .col-lg-6:first-child > .row > .col-12:nth-child(2) { grid-row: 2; }
            .detail-blocks > .col-lg-6:first-child > .row > .col-12:nth-child(3) { grid-row: 2; }
            .detail-blocks > .col-lg-6:nth-child(2) > .row > .col-12:nth-child(2) { grid-row: 3; }
        }

        .detail-blocks table tr td:first-child {
            text-wrap: nowrap;
            padding-left: 0;
            max-width: fit-content;
        }
        .document {
            width: 300px;
            height: 200px;
            max-width: 100%;
            max-height: 100%;
        }
        div.document {
            display: flex;
            justify-content: center;
            align-items: center;
        }
        img.document {
            object-fit: cover;
        }

        @media (max-width: 767.98px) {
            .admin-user-summary { align-items: flex-start; padding: 1.1rem; }
            .admin-user-avatar { flex-basis: 46px; width: 46px; height: 46px; font-size: 1.05rem; }
            .admin-user-actions { margin-left: 0; }
            .admin-user-summary { flex-wrap: wrap; }
            .admin-user-summary-copy { width: calc(100% - 62px); }
            .admin-user-actions { width: 100%; }
            .admin-user-action-buttons { width: 100%; justify-content: flex-start; margin-left: 0; }
            .admin-user-actions .btn:first-child { width: calc(100% - 42px); }
            .admin-user-section-heading { flex-direction: column; }
            .identity-document-preview { height: 150px; }
            .admin-user-tabs { width: 100%; }
            .admin-user-tabs .nav-item { flex: 1; }
            .admin-user-tabs .nav-link { justify-content: center; }
        }
    </style>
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
