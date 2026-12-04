@extends('layouts.app')

@section('title', 'Profil saya')

@section('header')
<div class="ds pf-top">
    <div><p>{{ __('Workspace') }} <span aria-hidden="true">/</span> {{ __('Profil saya') }}</p><h1>{{ __('Profil saya') }}</h1></div>
    <a href="#profile-verification" class="ds-btn">{{ __('Kelola profil') }}</a>
</div>
@endsection

@section('content')
@php
    $profile = $user->profile;
    $fullName = trim($profile->firstname.' '.$profile->lastname) ?: $user->name;
    $mask = fn ($value) => filled($value) ? str_repeat('•', max(4, mb_strlen((string) $value) - 4)).mb_substr((string) $value, -4) : 'Belum diisi';
    $fields = [$user->email, $profile->phone, $profile->ktp_num, $profile->country, $profile->address1, $profile->bankname, $profile->accountnumber];
    $completion = (int) round(collect($fields)->filter(fn ($value) => filled($value))->count() / count($fields) * 100);
    $verified = $profile->status === 'verified';
    $taxNumber = $profile->is_company ? $profile->npwpcompany_num : $profile->npwppersonal_num;
    $contracts = $profile->contracts()->latest()->get();
    $uploadedDocuments = $profile->identities()->latest()->get();
@endphp

@php
    $pill = fn (string $color, string $text) => ['--pill:'.$color.';--pill-text:'.($color === '#facc15' ? '#1f1300' : '#fff'), $text];
    [$stateStyle, $stateText] = match ($profile->status) {
        'verified' => $pill('#15803d', 'Terverifikasi'),
        'blocked' => $pill('#b91c1c', 'Diblokir'),
        'needs_revision' => $pill('#1d4ed8', 'Perlu revisi'),
        default => $pill('#facc15', 'Menunggu verifikasi'),
    };
    $empty = 'Belum diisi';
    $groups = [
        ['mail', 'Informasi kontak', 'Untuk komunikasi penting dari Soundfresh.', [
            'Email' => $user->email ?: $empty, 'Nomor handphone' => $profile->phone ?: $empty, 'NIK' => $mask($profile->ktp_num),
            ($profile->is_company ? 'NPWP perusahaan' : 'NPWP pribadi') => $mask($taxNumber),
        ]],
        ['location_on', 'Alamat', 'Digunakan untuk administrasi dan kebutuhan pajak.', [
            'Negara' => $profile->country === 'ID' ? 'Indonesia' : ($profile->country ?: $empty),
            'Provinsi' => $profile->provinsi ?: $profile->state ?: $empty, 'Kota' => $profile->kota ?: $profile->city ?: $empty,
            'Kecamatan' => $profile->kecamatan ?: $empty, 'Kode pos' => $profile->zip ?: $empty,
            'Alamat lengkap' => collect([$profile->address1, $profile->address2])->filter()->join(', ') ?: $empty,
        ]],
        ['account_balance', 'Rekening payout', 'Digunakan untuk menerima pembayaran royalti Anda.', [
            'Nama bank' => $profile->bankname ?: $empty, 'Cabang bank' => $profile->bankbranch ?: $empty,
            'Nomor rekening' => $mask($profile->accountnumber), 'Nama pemilik rekening' => $profile->accountname ?: $empty,
        ]],
    ];
    $checks = [
        ['Identitas akun', $verified, $verified ? 'Data identitas telah diverifikasi.' : 'Menunggu proses verifikasi.', $verified ? 'Terverifikasi' : 'Diproses', 'schedule'],
        ['Rekening payout', filled($profile->accountnumber), filled($profile->accountnumber) ? 'Data rekening sudah tersedia.' : 'Tambahkan rekening untuk menerima payout.', filled($profile->accountnumber) ? 'Siap' : 'Perlu diisi', 'schedule'],
        ['Data pajak', filled($taxNumber), filled($taxNumber) ? 'Nomor pajak sudah dicatat.' : 'Lengkapi NPWP untuk kebutuhan payout.', filled($taxNumber) ? 'Tersedia' : 'Perlu diisi', 'warning_amber'],
    ];
@endphp

<div class="ds pf">
    <section class="ds-tile pf-hero">
        <div class="pf-who">
            <span class="ds-orb pf-avatar" aria-hidden="true">{{ strtoupper(mb_substr($profile->firstname ?: 'S', 0, 1).mb_substr($profile->lastname ?: 'F', 0, 1)) }}</span>
            <div>
                <h2>{{ $fullName }}</h2>
                <p>{{ $profile->is_company ? ($profile->companyname ?: 'Akun perusahaan') : 'Akun individu' }}</p>
                <span class="ds-pill" style="{{ $stateStyle }}">{{ $stateText }}</span>
            </div>
        </div>
        <div class="pf-progress">
            <div><strong>{{ __('Kelengkapan profil') }}</strong><strong>{{ $completion }}%</strong></div>
            <div class="pf-bar" role="progressbar" aria-label="{{ __('Kelengkapan profil') }}" aria-valuenow="{{ $completion }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ $completion }}%"></span></div>
            <p>{{ __('Lengkapi data untuk membuka seluruh fitur Soundfresh.') }}</p>
        </div>
        <a href="#profile-verification" class="ds-btn ds-primary"><span class="material-icons-outlined" aria-hidden="true">edit</span>{{ __('Edit profil') }}</a>
    </section>

    <div class="pf-grid">
        @foreach ($groups as [$icon, $name, $lead, $rows])
            <section class="ds-tile">
                <div class="pf-group"><span class="ds-orb material-icons-outlined" aria-hidden="true">{{ $icon }}</span><div><h3>{{ $name }}</h3><p>{{ $lead }}</p></div></div>
                <dl>
                    @foreach ($rows as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach
        <section class="ds-tile">
            <div class="pf-group"><span class="ds-orb material-icons-outlined" aria-hidden="true">verified_user</span><div><h3>{{ __('Status akun') }}</h3><p>{{ __('Pantau kelengkapan verifikasi akun Anda.') }}</p></div></div>
            <ul>
                @foreach ($checks as [$name, $done, $note, $label, $waitIcon])
                    <li>
                        <span class="material-icons-outlined {{ $done ? 'pf-done' : 'pf-wait' }}" aria-hidden="true">{{ $done ? 'check_circle' : $waitIcon }}</span>
                        <div><strong>{{ $name }}</strong><small>{{ $note }}</small></div>
                        <span class="ds-pill" style="{{ '--pill:'.($done ? '#15803d' : '#facc15').';--pill-text:'.($done ? '#fff' : '#1f1300') }}">{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>

<details id="profile-verification" class="profile-legacy-details"><summary><span class="material-icons-outlined">folder_shared</span><span><strong>{{ __('Dokumen verifikasi dan kontrak') }}</strong><small>{{ __('Kontrak yang telah dibuat serta dokumen pendukung akun.') }}</small></span><span class="material-icons-outlined arrow">expand_more</span></summary><div class="profile-contract-content"><h5>{{ __('Kontrak saya') }}</h5><p>{{ __('Semua perjanjian tersedia pada halaman kontrak.') }}</p><a class="btn btn-outline-primary mb-3" href="{{ route('profile.contracts') }}">{{ __('Lihat kontrak saya') }}</a><h5 class="profile-uploaded-title">{{ __('Dokumen yang telah diunggah') }}</h5><p>{{ __('File verifikasi yang tersimpan pada akun Anda.') }}</p><div class="profile-contract-list">@forelse($uploadedDocuments as $document)<a href="{{ $document->url }}" target="_blank" class="profile-contract-row"><span class="material-icons-outlined">{{ str_contains((string) $document->mime_type, 'pdf') ? 'picture_as_pdf' : 'image' }}</span><div><strong>{{ $identitymap[$document->type] ?? ucfirst($document->type ?: 'Dokumen verifikasi') }}</strong><small>{{ $document->original_name ?: 'Dokumen diunggah' }}</small></div><span class="profile-contract-open">{{ __('Buka') }} <span class="material-icons-outlined">open_in_new</span></span></a>@empty<div class="profile-contract-empty"><span class="material-icons-outlined">upload_file</span><div><strong>{{ __('Belum ada dokumen diunggah') }}</strong><small>{{ __('Dokumen yang Anda unggah akan muncul di sini.') }}</small></div></div>@endforelse</div></div></details>
@endsection

@push('css')
<style>
body:has(.profile-hero-card){background:#eff3f8}.profile-page-heading{display:flex;align-items:end;justify-content:space-between;margin-bottom:1.5rem}.profile-page-heading h4{margin:0;color:#172033!important;font-size:2rem;font-weight:800}.profile-page-heading p{margin:0 0 .35rem;color:#ff6a00!important;font-size:.78rem;font-weight:750}.profile-page-heading p span{color:#94a3b8;margin:0 .4rem}.profile-edit-link{display:none}.profile-hero-card{display:grid;grid-template-columns:1fr .7fr auto;gap:2rem;align-items:center;padding:1.5rem 1.7rem;background:transparent;border:0;border-radius:1.15rem;box-shadow:none}.profile-summary-grid{background:transparent!important}.profile-info-card{background:transparent;border:1px solid #cbd5e1;border-radius:1.15rem;box-shadow:none}.profile-identity{display:flex;align-items:center;gap:1rem}.profile-avatar{width:76px;height:76px;display:grid;place-items:center;border-radius:50%;background:linear-gradient(135deg,#c2410c,#9f1239 48%,#5b21b6);color:#fff;font-size:2rem;font-weight:800}.profile-identity h2{margin:0 0 .3rem;color:#172033!important;font-size:1.35rem;font-weight:800}.profile-identity p{display:flex;align-items:center;gap:.3rem;margin:0 0 .55rem;color:#64748b!important;font-size:.85rem}.profile-identity p span{font-size:1rem}.profile-verification{display:inline-flex;align-items:center;gap:.3rem;padding:.35rem .65rem;border-radius:999px;font-size:.74rem;font-weight:750}.profile-verification span{font-size:1rem}.is-verified{color:#047857;background:#d1fae5}.is-pending{color:#a16207;background:#fef3c7}.profile-completeness{padding-left:2rem;border-left:1px solid #e4eaf2}.profile-completeness>div:first-child{display:flex;justify-content:space-between;color:#172033;font-size:.88rem}.profile-progress{height:9px;margin:.65rem 0;overflow:hidden;border-radius:99px;background:#e5eaf2}.profile-progress span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#ff563f,#ff8b30)}.profile-completeness p{margin:0;color:#64748b!important;font-size:.76rem}.profile-edit-button{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;padding:.72rem 1rem;border:1.5px solid #ff6a00;border-radius:.72rem;color:#e95713!important;font-size:.82rem;font-weight:800;text-decoration:none}.profile-edit-button span{font-size:1rem}.profile-summary-grid{margin-top:1rem}.profile-info-card{padding:1.35rem;background:#fff;border:1px solid #e5ebf3;border-radius:1rem;box-shadow:0 8px 22px rgba(15,23,42,.04)}.profile-info-card header{display:flex;align-items:center;gap:.75rem;margin-bottom:1.1rem}.profile-card-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:.7rem;font-size:1.35rem}.contact{color:#ea580c;background:#fff0e5}.address{color:#2563eb;background:#e8f0ff}.bank{color:#7c3aed;background:#f0ebff}.status{color:#059669;background:#dcfce7}.profile-info-card h5{margin:0 0 .15rem;color:#172033!important;font-size:1rem;font-weight:800}.profile-info-card header p{margin:0;color:#718096!important;font-size:.76rem}.profile-detail-list{margin:0}.profile-detail-list>div{display:grid;grid-template-columns:.9fr 1.35fr;gap:1rem;padding:.58rem 0;border-bottom:1px solid #e9eef5}.profile-detail-list>div:last-child{border:0;padding-bottom:0}.profile-detail-list dt{color:#64748b;font-size:.82rem;font-weight:600}.profile-detail-list dd{margin:0;color:#172033!important;font-size:.84rem;font-weight:700;word-break:break-word}.profile-status-list>div{display:grid;grid-template-columns:auto 1fr auto;gap:.7rem;align-items:center;padding:.63rem 0;border-bottom:1px solid #e9eef5}.profile-status-list>div:last-child{border:0;padding-bottom:0}.profile-status-list>div>span{font-size:1.45rem}.profile-status-list strong,.profile-status-list small{display:block}.profile-status-list strong{color:#172033;font-size:.82rem}.profile-status-list small{margin-top:.12rem;color:#718096;font-size:.72rem}.profile-status-list em{padding:.28rem .5rem;border-radius:99px;font-size:.67rem;font-style:normal;font-weight:750;white-space:nowrap}.good{color:#047857!important}.material-icons-outlined.good{color:#10b981!important}.waiting{color:#a16207!important}.material-icons-outlined.waiting{color:#f59e0b!important}.profile-legacy-details{margin-top:1rem;background:#fff;border:1px solid #e5ebf3;border-radius:1rem}.profile-legacy-details summary{display:flex;align-items:center;gap:.75rem;padding:1rem 1.25rem;cursor:pointer;list-style:none;color:#172033}.profile-legacy-details summary::-webkit-details-marker{display:none}.profile-legacy-details summary>span:first-child{color:#ff6a00}.profile-legacy-details strong,.profile-legacy-details small{display:block}.profile-legacy-details strong{font-size:.88rem}.profile-legacy-details small{margin-top:.1rem;color:#718096;font-size:.73rem}.profile-legacy-details .arrow{margin-left:auto;color:#64748b}.profile-legacy-content{padding:0 1rem 1rem}@media(max-width:991px){.profile-hero-card{grid-template-columns:1fr;gap:1.2rem}.profile-completeness{padding:1.1rem 0 0;border-top:1px solid #e4eaf2;border-left:0}.profile-edit-button{width:100%}}@media(max-width:575px){.profile-page-heading h4{font-size:1.55rem}.profile-hero-card{padding:1.2rem}.profile-avatar{width:60px;height:60px;font-size:1.5rem}.profile-identity h2{font-size:1.08rem}.profile-detail-list>div{grid-template-columns:1fr;gap:.18rem}.profile-status-list>div{grid-template-columns:auto 1fr}.profile-status-list em{grid-column:2;justify-self:start}.profile-legacy-content{padding:0 .65rem .65rem}}
</style>
<style>
body .main-content .profile-page-heading h4{color:#f8fafc!important}.profile-contract-content{padding:0 1.25rem 1.25rem}.profile-contract-content>h5{margin:0;color:#172033!important;font-size:1rem;font-weight:800}.profile-contract-content>p{margin:.2rem 0 1rem;color:#64748b!important;font-size:.78rem}.profile-uploaded-title{margin-top:1.35rem!important;padding-top:1.15rem;border-top:1px solid #e5ebf3}.profile-contract-list{display:grid;gap:.65rem}.profile-contract-row,.profile-contract-empty{display:flex;align-items:center;gap:.75rem;padding:.85rem;border:1px solid #e5ebf3;border-radius:.75rem;color:#172033!important;background:#fbfdff;text-decoration:none}.profile-contract-row:hover{border-color:#ff6a00;background:#fff8f3}.profile-contract-row>span:first-child,.profile-contract-empty>span{display:grid;place-items:center;width:36px;height:36px;border-radius:.6rem;color:#ea580c;background:#fff0e5}.profile-contract-row div,.profile-contract-empty div{min-width:0;flex:1}.profile-contract-row strong,.profile-contract-row small,.profile-contract-empty strong,.profile-contract-empty small{display:block}.profile-contract-row strong,.profile-contract-empty strong{color:#172033!important;font-size:.84rem}.profile-contract-row small,.profile-contract-empty small{margin-top:.15rem;color:#64748b!important;font-size:.72rem}.profile-contract-open{display:flex;align-items:center;gap:.2rem;color:#e95713;font-size:.75rem;font-weight:800}.profile-contract-open .material-icons-outlined{font-size:.9rem}.profile-documents-details{margin-top:1rem;border-top:1px solid #e5ebf3}.profile-documents-details>summary{display:flex;justify-content:space-between;padding:1rem 0 0;color:#334155;font-size:.82rem;font-weight:750;cursor:pointer}.profile-documents-details>summary span{font-size:1rem}.profile-documents-details[open]>summary{padding-bottom:.85rem}@media(max-width:575px){.profile-contract-content{padding:0 .85rem .85rem}.profile-contract-open{font-size:0}.profile-contract-open .material-icons-outlined{font-size:1.1rem}}
body .main-content .profile-page-heading h4{color:#f8fafc!important}.profile-contract-content{display:flex;flex-direction:column;padding:0 1.25rem 1.25rem}.profile-contract-content>h5{margin:0;color:#172033!important;font-size:1rem;font-weight:800}.profile-contract-content>p{margin:.2rem 0 1rem;color:#64748b!important;font-size:.78rem}.profile-uploaded-title{order:1;margin-top:0!important;padding-top:0;border-top:0}.profile-uploaded-title+p{order:2}.profile-uploaded-title+p+.profile-contract-list{order:3}.profile-contract-content>h5:first-child{order:4;margin-top:1.35rem;padding-top:1.15rem;border-top:1px solid #e5ebf3}.profile-contract-content>p:first-of-type{order:5}.profile-contract-content>.profile-contract-list:first-of-type{order:6}.profile-contract-list{display:grid;gap:.65rem}.profile-contract-row,.profile-contract-empty{display:flex;align-items:center;gap:.75rem;padding:.85rem;border:1px solid #e5ebf3;border-radius:.75rem;color:#172033!important;background:#fbfdff;text-decoration:none}.profile-contract-row:hover{border-color:#ff6a00;background:#fff8f3}.profile-contract-row>span:first-child,.profile-contract-empty>span{display:grid;place-items:center;width:36px;height:36px;border-radius:.6rem;color:#ea580c;background:#fff0e5}.profile-contract-row div,.profile-contract-empty div{min-width:0;flex:1}.profile-contract-row strong,.profile-contract-row small,.profile-contract-empty strong,.profile-contract-empty small{display:block}.profile-contract-row strong,.profile-contract-empty strong{color:#172033!important;font-size:.84rem}.profile-contract-row small,.profile-contract-empty small{margin-top:.15rem;color:#64748b!important;font-size:.72rem}.profile-contract-open{display:flex;align-items:center;gap:.2rem;color:#e95713;font-size:.75rem;font-weight:800}.profile-contract-open .material-icons-outlined{font-size:.9rem}.profile-documents-details{margin-top:1rem;border-top:1px solid #e5ebf3}.profile-documents-details>summary{display:flex;justify-content:space-between;padding:1rem 0 0;color:#334155;font-size:.82rem;font-weight:750;cursor:pointer}.profile-documents-details>summary span{font-size:1rem}.profile-documents-details[open]>summary{padding-bottom:.85rem}@media(max-width:575px){.profile-contract-content{padding:0 .85rem .85rem}.profile-contract-open{font-size:0}.profile-contract-open .material-icons-outlined{font-size:1.1rem}}
/* Light skin: orange profile links darkened to burnt orange (5.2:1). */
html[data-bs-theme="light"] body.sf-app .main-content .profile-page a[class]:not(.btn):not(.nav-link),
html[data-bs-theme="light"] body.sf-app .main-content .profile-info-card a[class]:not(.btn):not(.nav-link) {
    color: #c2410c !important;
}
/* Dark skin: mint badges keep dark green text; green text on black uses a light green. */
html:not([data-bs-theme="light"]) body.sf-app .profile-identity .status,
html:not([data-bs-theme="light"]) body.sf-app .status {
    color: #065f46 !important;
}
html:not([data-bs-theme="light"]) body.sf-app .good {
    color: #6ee7b7 !important;
}
html:not([data-bs-theme="light"]) body.sf-app .profile-verification.is-verified {
    color: #065f46 !important;
}
/* Dark skin: cards were hard-coded white and header text was dark navy (#172033), unreadable on black. */
html:not([data-bs-theme="light"]) body.sf-app .profile-info-card,
html:not([data-bs-theme="light"]) body.sf-app .profile-legacy-details,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-row,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-empty {
    background: #0a0a0a !important;
    border-color: #262626 !important;
    box-shadow: none !important;
}
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-row:hover {
    background: #141414 !important;
    border-color: #ff6a00 !important;
}
html:not([data-bs-theme="light"]) body.sf-app .profile-identity h2,
html:not([data-bs-theme="light"]) body.sf-app .profile-completeness > div:first-child,
html:not([data-bs-theme="light"]) body.sf-app .profile-info-card h5,
html:not([data-bs-theme="light"]) body.sf-app .profile-detail-list dd,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-content > h5,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-row strong,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-empty strong,
html:not([data-bs-theme="light"]) body.sf-app .profile-status-list strong {
    color: #f1f5f9 !important;
}
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-content > p,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-row small,
html:not([data-bs-theme="light"]) body.sf-app .profile-contract-empty small,
html:not([data-bs-theme="light"]) body.sf-app .profile-info-card p,
html:not([data-bs-theme="light"]) body.sf-app .profile-detail-list dt,
html:not([data-bs-theme="light"]) body.sf-app .profile-identity p,
html:not([data-bs-theme="light"]) body.sf-app .profile-identity span:not(.status):not([class*="badge"]):not(.profile-verification),
html:not([data-bs-theme="light"]) body.sf-app .profile-completeness small,
html:not([data-bs-theme="light"]) body.sf-app .profile-completeness p,
html:not([data-bs-theme="light"]) body.sf-app .profile-status-list small {
    color: #a3a3a3 !important;
}
</style>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
<style>
.pf-top { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:12px; margin-bottom:18px; }
.pf-top p { margin:0 0 4px; font-size:12px; color:var(--ds-text-2); } .pf-top h1 { margin:0; font-size:30px; font-weight:800; padding-left:14px; border-left:5px solid var(--ds-orange); }
.pf { display:grid; gap:16px; margin-bottom:16px; min-width:0; }
.pf-hero { display:flex; flex-wrap:wrap; align-items:center; gap:24px; }
.pf-who { display:flex; flex:1 1 260px; align-items:center; gap:16px; min-width:0; } .pf-who > div { min-width:0; }
.pf-avatar { flex-basis:68px; width:68px; height:68px; border-radius:50%; font:800 22px var(--ds-font-title); }
.pf-who h2 { margin:0; font-size:20px; font-weight:800; overflow-wrap:anywhere; } .pf-who p { margin:2px 0 8px; color:var(--ds-text-2); font-size:13px; }
.pf-progress { flex:1 1 260px; } .pf-progress > div:first-child { display:flex; justify-content:space-between; font-size:13px; } .pf-progress p { margin:8px 0 0; font-size:12px; color:var(--ds-text-2); }
.pf-bar { height:10px; margin-top:8px; overflow:hidden; border-radius:99px; background:var(--ds-muted-surface); box-shadow:var(--ds-inset); } .pf-bar span { display:block; height:100%; border-radius:99px; background:var(--ds-gradient); }
.pf-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr)); gap:16px; }
.pf-group { display:flex; gap:14px; align-items:center; margin-bottom:14px; } .pf-group h3 { margin:0; font-size:16px; font-weight:700; } .pf-group p { margin:0; font-size:12px; color:var(--ds-text-2); }
.pf-group .ds-orb { font-size:24px; }
.pf dl, .pf ul { margin:0; padding:0; list-style:none; }
.pf dl > div { display:grid; grid-template-columns:minmax(0,160px) minmax(0,1fr); gap:12px; padding:10px 0; border-top:1px solid var(--ds-line); font-size:13px; }
.pf dt { color:var(--ds-text-2); font-weight:500; } .pf dd { margin:0; color:var(--ds-text); font-weight:600; overflow-wrap:anywhere; }
.pf li { display:flex; align-items:center; gap:12px; padding:12px 0; border-top:1px solid var(--ds-line); }
.pf li > div { flex:1; min-width:0; } .pf li strong { display:block; font-size:13px; } .pf li small { color:var(--ds-text-2); font-size:12px; }
.pf-done { color:#16a34a; } .pf-wait { color:#d97706; }
@media (max-width:575px) { .pf dl > div { grid-template-columns:minmax(0,1fr); gap:2px; } .pf-hero > .ds-btn { width:100%; } }
/* The documents and contracts section keeps its behaviour and takes the shared surface. */
html[data-bs-theme] body.sf-app :is(.profile-legacy-details,#_) { border:1px solid var(--ds-line) !important; border-radius:var(--ds-r-lg) !important; background:var(--ds-surface) !important; box-shadow:var(--ds-e2) !important; }
</style>
@endpush
