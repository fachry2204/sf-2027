@extends('layouts.app')
@section('title')
View Transaction
@endsection
@section('header')
    <div class="d-flex flex-row align-items-center justify-content-between mb-5">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('admin.releases.settlement.index') }}">{{ __('Aggregator Transactions') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page"></li>
                </ol>
            </nav>
            <h4 class="mb-0 font-weight-bold fs-2">{{ __('View Transaction') }}</h4>
        </div>
        @can('manage-generated-transactions')
            @if ($settlement->status == 'pending')
                <div class="d-flex justify-content-center mt-3">
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#complete-modal">{{ __('Mark as Transferred') }}</button>
                </div>
            @endif
        @endcan
    </div>
@endsection
@section('content')
    @include('components.settlement', ['transaction' => $settlement])
    @can('manage-generated-transactions')
        <form action="{{ route('admin.releases.settlement.upload', $settlement->id) }}" method="POST" class="d-none" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="type" id="type" required>
            <input type="file" name="file" id="file" required>
        </form>
    @endcan
@endsection
@push('modals')
    @can('manage-generated-transactions')
        <div class="modal fade" id="complete-modal" tabindex="-1" aria-labelledby="complete-modal-label" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="complete-modal-label">{{ __('Mark as Transferred') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p>{{ __('Are you sure you want to mark this transaction as transferred?') }}</p>
                        <form id="complete-form" action="{{ route('admin.releases.settlement.complete', $settlement->id) }}" method="post">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label for="complete-slip" class="form-label">{{ __('Transaction Slip') }} <span class="text-danger">*</span></label>
                                <input type="file" class="form-control" id="complete-slip" accept="image/*,application/pdf" required>
                                <div class="form-text">{{ __('Upload the transfer slip to mark this transaction as transferred.') }}</div>
                                <div class="text-danger small mt-1 d-none" id="complete-error" role="alert">{{ __('Upload failed. Please try again.') }}</div>
                            </div>
                            <div class="d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary btn-sm">{{ __('Mark as Transferred') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endpush

@push('script')
    <script>
        $(document).ready(function() {
            $('#upload-slip').on('click', function(e) {
                e.preventDefault();
                $('#type').val('slip');
                $('#file').click();
            });
            $('#upload-tax').on('click', function(e) {
                e.preventDefault();
                $('#type').val('tax');
                $('#file').click();
            });

            // The slip is uploaded first through the existing upload route; the transaction is only
            // completed once the redirected page shows the slip as uploaded.
            $('#complete-form').on('submit', async function(e) {
                e.preventDefault();
                const form = this, file = $('#complete-slip')[0].files[0], button = $(form).find('button[type=submit]');
                if (!file) return;
                const data = new FormData();
                data.append('_token', @json(csrf_token()));
                data.append('type', 'slip');
                data.append('file', file);
                button.prop('disabled', true);
                $('#complete-error').addClass('d-none');
                try {
                    const response = await fetch(@json(route('admin.releases.settlement.upload', $settlement->id)), { method: 'POST', body: data, credentials: 'same-origin' });
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    if (!response.ok || !page.querySelector('.tx-doc .tx-state--have')) throw new Error('upload');
                } catch (error) {
                    $('#complete-error').removeClass('d-none');
                    button.prop('disabled', false);
                    return;
                }
                form.submit();
            });

            $('#file').on('change', function(e) {
                e.preventDefault();
                var form = $(this).closest('form');
                form.submit();
            });
        });
    </script>
@endpush