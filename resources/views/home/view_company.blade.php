@extends('layouts.modernLanding')

@section('styles')
<link href="{{ asset('css/components/badges.css') }}" rel="stylesheet">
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
        padding: 0.5rem 1.75rem 0.25rem;
    }

    .company-details {
        margin: 0;
    }

    .company-details > div {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
        gap: 1rem;
        padding: 0.85rem 0;
        border-bottom: 1px solid #f1f3f5;
    }

    .company-details > div:last-child {
        border-bottom: none;
    }

    .company-details dt {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #6b7280;
        padding-top: 0.15rem;
    }

    .company-details dd {
        margin: 0;
        font-weight: 600;
        font-size: 0.9rem;
        color: var(--sg-black);
        overflow-wrap: anywhere;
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
        .company-details > div { grid-template-columns: 1fr; gap: 0.25rem; }
        .btn-company { width: 100%; }
    }
</style>
@endsection

@section('content')
<div class="row pt-4 pb-5 justify-content-center">
    <div class="col-lg-8 col-xl-6">
        <div class="company-card">

            <div class="company-card-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center bg-danger bg-opacity-10 text-danger rounded-circle flex-shrink-0" style="width: 40px; height: 40px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21l18 0" /><path d="M9 8l1 0" /><path d="M9 12l1 0" /><path d="M9 16l1 0" /><path d="M14 8l1 0" /><path d="M14 12l1 0" /><path d="M14 16l1 0" /><path d="M5 21v-16a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v16" /></svg>
                    </div>
                    <div>
                        <h1 class="h6 fw-bold mb-0 text-dark text-uppercase" style="letter-spacing: -0.2px;">Semakan Syarikat</h1>
                        <p class="text-muted small mb-0" style="font-size: 0.75rem;">Status Semakan Syarikat yang Berdaftar dengan Sistem Tender Online Selangor.</p>
                    </div>
                </div>
            </div>

            <div class="company-card-body">
                @if ($vendor)
                    <dl class="company-details">
                        <div>
                            <dt>Nama Syarikat</dt>
                            <dd>{{ $vendor->name }}</dd>
                        </div>
                        <div>
                            <dt>No. SSM</dt>
                            <dd>{{ $vendor->registration }}</dd>
                        </div>
                        <div>
                            <dt>Status Langganan</dt>
                            <dd>
                                @if ($vendor->status)
                                    <span class="badge-status badge-status-{{ ['Aktif' => 'success', 'Disenarai Hitam' => 'danger'][$vendor->status] ?? 'warning' }}">{{ $vendor->status }}</span>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>
                        @if ($vendor->expiry_date && $vendor->expiry_date != '1970-01-01')
                            <div>
                                <dt>Tarikh Tamat Langganan</dt>
                                <dd>{{ Carbon\Carbon::parse($vendor->expiry_date)->format('d/m/Y') }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>Alamat Emel Didaftarkan</dt>
                            <dd>{{ $vendor->user->hidden_email }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="text-muted my-3">Tiada syarikat yang didaftarkan berdasarkan maklumat yang diberikan.</p>
                @endif
            </div>

            <div class="company-card-footer">
                <a href="{{ asset('company_search') }}" class="btn-company btn-company-secondary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0" /><path d="M21 21l-6 -6" /></svg>
                    Semak Syarikat Lain
                </a>
                <a href="{{ asset('change_email') }}" class="btn-company btn-company-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10z" /><path d="M3 7l9 6l9 -6" /></svg>
                    Kemaskini Alamat Emel
                </a>
            </div>

        </div>
    </div>
</div>
@endsection

@section('scripts')
	<script src="{{ asset('js/news.js') }}"></script>
@endsection
