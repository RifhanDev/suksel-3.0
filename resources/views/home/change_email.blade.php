@extends('layouts.modernLanding')

@section('styles')
<style>
    .company-card {
        background: #fff;
        border-radius: var(--radius-lg);
        box-shadow: 0 4px 20px -5px rgba(0, 0, 0, 0.06);
        border: 1px solid rgba(0, 0, 0, 0.06);
        position: relative;
        overflow: hidden;
    }

    .company-card::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(to right, var(--sg-red) 50%, var(--sg-yellow) 50%);
    }

    .company-card-header {
        padding: 1.5rem 1.75rem 1.25rem;
        border-bottom: 1px dashed #e5e7eb;
    }

    .company-card-body {
        padding: 1.25rem 1.75rem 0.5rem;
    }

    .company-summary {
        display: grid;
        grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
        gap: 1rem;
        margin: 0 0 1.25rem;
        padding-bottom: 1.25rem;
        border-bottom: 1px solid #f1f3f5;
    }

    .company-summary dt {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #6b7280;
        margin-bottom: 0.2rem;
    }

    .company-summary dd {
        margin: 0;
        font-weight: 600;
        font-size: 0.9rem;
        color: var(--sg-black);
        overflow-wrap: anywhere;
    }

    .form-label {
        font-weight: 700;
        font-size: 0.75rem;
        color: #374151;
        margin-bottom: 0.3rem;
    }

    .form-control {
        background-color: #f9fafb;
        border: 1px solid #e5e7eb;
        padding: 0.55rem 0.8rem;
        border-radius: var(--radius-sm);
        font-weight: 600;
        font-size: 0.85rem;
        color: var(--sg-black);
        width: 100%;
        transition: border-color 0.2s, box-shadow 0.2s, background-color 0.2s;
    }

    .form-control:focus {
        border-color: var(--sg-red);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(196, 30, 58, 0.1);
        outline: none;
    }

    .form-control[type="file"] {
        padding: 0.35rem 0.5rem;
        font-weight: 500;
    }

    .form-control::file-selector-button {
        margin-right: 0.75rem;
        padding: 0.3rem 0.85rem;
        border: 1px solid #e5e7eb;
        border-radius: var(--radius-sm);
        background: #fff;
        color: #374151;
        font-weight: 600;
        font-size: 0.8rem;
        cursor: pointer;
    }

    .form-control::file-selector-button:hover {
        background: #f3f4f6;
    }

    .form-text {
        font-size: 0.7rem;
        color: #6b7280;
        margin-top: 0.25rem;
    }

    .form-alert {
        display: flex;
        align-items: flex-start;
        gap: 0.6rem;
        margin-bottom: 1.25rem;
        padding: 0.75rem 1rem;
        background: #fef2f2;
        border: 1px solid #fecaca;
        border-radius: var(--radius-sm);
        color: #991b1b;
        font-size: 0.85rem;
        line-height: 1.4;
    }

    .company-card-footer {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding: 1.25rem 1.75rem 1.5rem;
        border-top: 1px dashed #e5e7eb;
    }

    .btn-company {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.65rem 1.25rem;
        font-size: 0.85rem;
        font-weight: 700;
        border-radius: var(--radius-sm);
        text-decoration: none;
        transition: background-color 0.2s, border-color 0.2s, color 0.2s;
    }

    .btn-company:focus-visible {
        outline: 2px solid var(--sg-red);
        outline-offset: 2px;
    }

    .btn-company-primary {
        background: var(--sg-red);
        border: 1px solid var(--sg-red);
        color: #fff;
    }

    .btn-company-primary:hover {
        background: var(--sg-red-dark);
        border-color: var(--sg-red-dark);
        color: #fff;
    }

    .btn-company-secondary {
        background: #fff;
        border: 1px solid #e5e7eb;
        color: #374151;
    }

    .btn-company-secondary:hover {
        border-color: #d1d5db;
        background: #f9fafb;
        color: var(--sg-black);
    }

    @media (max-width: 576px) {
        .company-card-header, .company-card-body, .company-card-footer { padding-left: 1.25rem; padding-right: 1.25rem; }
        .company-summary { grid-template-columns: 1fr; gap: 0.75rem; }
        .btn-company { width: 100%; }
    }
</style>
@endsection

@section('content')
<div class="row pt-4 pb-5 justify-content-center">
    <div class="col-lg-8 col-xl-6">
        <form class="company-card" action="{{ action('HomeController@doChangeEmail') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <div class="company-card-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center bg-danger bg-opacity-10 text-danger rounded-circle flex-shrink-0" style="width: 40px; height: 40px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10z" /><path d="M3 7l9 6l9 -6" /></svg>
                    </div>
                    <div>
                        <h1 class="h6 fw-bold mb-0 text-dark text-uppercase" style="letter-spacing: -0.2px;">Kemaskini Alamat Emel</h1>
                        <p class="text-muted small mb-0" style="font-size: 0.75rem;">Sila masukkan alamat emel baru dan dokumen-dokumen berikut.</p>
                    </div>
                </div>
            </div>

            <div class="company-card-body">
                <dl class="company-summary">
                    <div>
                        <dt>Nama Syarikat</dt>
                        <dd>{{ $vendor->name }}</dd>
                    </div>
                    <div>
                        <dt>No. SSM</dt>
                        <dd>{{ $vendor->registration }}</dd>
                    </div>
                </dl>

                @if ($errors->any())
                    <div class="form-alert" role="alert">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1"><path d="M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0 -18 0" /><path d="M12 9v4" /><path d="M12 16h.01" /></svg>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mb-3">
                    <label for="new_email" class="form-label">Alamat Emel Baru <span class="text-danger">*</span></label>
                    <input type="email" class="form-control" id="new_email" name="new_email" value="{{ old('new_email') }}" placeholder="contoh@email.com" autocomplete="email" required>
                </div>

                <div class="mb-3">
                    <label for="sijil_ssm" class="form-label">Salinan Sijil SSM <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" id="sijil_ssm" name="sijil_ssm" accept="application/pdf" required>
                    <div class="form-text">Format PDF sahaja.</div>
                </div>

                <div class="mb-3">
                    <label for="sijil_ic" class="form-label">Salinan Kad Pengenalan Pemilik / Pengarah <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" id="sijil_ic" name="sijil_ic" accept="application/pdf" required>
                    <div class="form-text">Format PDF sahaja.</div>
                </div>

                <div class="mb-3">
                    <label for="sijil_auth" class="form-label">Surat Kebenaran <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" id="sijil_auth" name="sijil_auth" accept="application/pdf" required>
                    <div class="form-text">Format PDF sahaja.</div>
                </div>
            </div>

            <div class="company-card-footer">
                <a href="{{ asset('company_search?kembali=1') }}" class="btn-company btn-company-secondary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14l-4 -4l4 -4" /><path d="M5 10h11a4 4 0 1 1 0 8h-1" /></svg>
                    Kembali
                </a>
                <button type="submit" class="btn-company btn-company-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 14l11 -11" /><path d="M21 3l-6.5 18a.55 .55 0 0 1 -1 0l-3.5 -7l-7 -3.5a.55 .55 0 0 1 0 -1l18 -6.5" /></svg>
                    Kemaskini
                </button>
            </div>

        </form>
    </div>
</div>
@endsection

@section('scripts')
	<script src="{{ asset('js/news.js') }}"></script>
@endsection
