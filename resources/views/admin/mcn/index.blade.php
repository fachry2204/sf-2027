@extends('layouts.app')
@section('title')
MCN
@endsection
@section('header')
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="mb-0 fs-2 fw-bold">MCN</h1>
            <p class="mb-0 text-muted">{{ __('Ringkasan jaringan kreator MCN.') }}</p>
        </div>
    </div>
@endsection
@section('content')
    <div class="card">
        <div class="card-body text-center py-5">
            <span class="material-icons-outlined fs-1 mb-2">hub</span>
            <h5 class="mb-1">{{ __('Belum ada data MCN') }}</h5>
            <p class="text-muted mb-0">{{ __('Halaman ini menampilkan kreator MCN ketika data sudah tersedia.') }}</p>
        </div>
    </div>
@endsection
