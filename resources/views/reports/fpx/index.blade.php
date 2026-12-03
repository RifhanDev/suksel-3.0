@extends('layouts.v3.master')

@section('content')
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center mb-4">
        <div>
            <h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">Laporan B2B &amp; B2C</h3>
            <p class="text-muted small m-0">Penjanaan laporan transaksi FPX Business to Business (B2B) dan Business to Consumer (B2C) dalam format Excel.</p>
        </div>
    </div>

    @if (session('report_fpx_error'))
        <div class="alert alert-danger" role="alert">{{ session('report_fpx_error') }}</div>
    @endif
    @if (session('report_fpx_empty'))
        <div class="alert alert-info" role="status">{{ session('report_fpx_empty') }}</div>
    @endif
    <div class="alert alert-success d-none" id="fpx-report-success" role="status" aria-live="polite"></div>

    <div class="row g-4">
        @foreach (['b2b' => ['title' => 'Laporan B2B', 'description' => 'Laporan transaksi FPX Business to Business (B2B).', 'button' => 'Muat Turun Excel B2B'], 'b2c' => ['title' => 'Laporan B2C', 'description' => 'Laporan transaksi FPX Business to Consumer (B2C).', 'button' => 'Muat Turun Excel B2C']] as $type => $card)
            @php
                $selection = $selections[$type] ?? [];
                $selectedMonth = (int) ($selection['month'] ?? $current->month);
                $selectedYear = (int) ($selection['year'] ?? $current->year);
            @endphp
            <div class="col-12 col-lg-6">
                <section class="content-card h-100 p-4 fpx-report-card" aria-labelledby="fpx-title-{{ $type }}">
                    <h4 class="fw-bold text-dark mb-2" id="fpx-title-{{ $type }}">{{ $card['title'] }}</h4>
                    <p class="text-muted mb-4">{{ $card['description'] }}</p>

                    <form class="fpx-report-form" action="{{ route('reports.fpx.excel', ['type' => $type]) }}" data-check-url="{{ route('reports.fpx.check', ['type' => $type]) }}" method="GET" data-allow-double-submit>
                        <div class="row g-3 mb-4">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold" for="{{ $type }}-month">Bulan</label>
                                <select class="form-select" id="{{ $type }}-month" name="month" required>
                                    @foreach ($months as $monthNumber => $monthName)
                                        <option value="{{ $monthNumber }}" @selected($selectedMonth === $monthNumber)>{{ $monthName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold" for="{{ $type }}-year">Tahun</label>
                                <select class="form-select" id="{{ $type }}-year" name="year" required>
                                    @foreach ($years as $year)
                                        <option value="{{ $year }}" @selected($selectedYear === $year)>{{ $year }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <input type="hidden" name="download_token" value="">
                        <button class="btn btn-form btn-form-primary w-100 fpx-report-button" type="submit">
                            <span class="fpx-report-button-label"><i class="bi bi-file-earmark-excel me-2" aria-hidden="true"></i>{{ $card['button'] }}</span>
                            <span class="fpx-report-loading d-none"><span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Menjana laporan...</span>
                        </button>
                    </form>
                </section>
            </div>
        @endforeach
    </div>
@endsection

@push('styles')
    <link href="{{ asset('css/components/bq-upload-tokens.css') }}" rel="stylesheet">
    <style>
        .fpx-report-card { border-radius: 1rem; }
        .btn-form-primary.fpx-report-button {
            min-height: 46px; justify-content: center; text-align: center;
            color: #fff; background: var(--sg-red, #c41e3a); border: 1px solid var(--sg-red, #c41e3a);
        }
        .btn-form-primary.fpx-report-button:hover {
            color: #fff; background: var(--sg-red-dark, #8b1428); border-color: var(--sg-red-dark, #8b1428);
        }
        .fpx-report-button-label, .fpx-report-loading {
            display: inline-flex; align-items: center; justify-content: center;
        }
        .fpx-report-button:disabled { cursor: wait; opacity: .8; }
        .fpx-report-swal-container.swal2-backdrop-show,
        .fpx-report-swal-container.fpx-report-backdrop-in,
        .fpx-report-swal-container.fpx-report-backdrop-out { background: var(--bq-overlay); }
        .fpx-report-swal.fpx-report-fade-in,
        .fpx-report-swal-container.fpx-report-backdrop-in { animation: fpx-report-dialog-appear 220ms ease-out both; }
        .fpx-report-swal.fpx-report-fade-out,
        .fpx-report-swal-container.fpx-report-backdrop-out { animation: fpx-report-dialog-disappear 180ms ease-in both; }
        @keyframes fpx-report-dialog-appear { from { opacity: 0; } to { opacity: 1; } }
        @keyframes fpx-report-dialog-disappear { from { opacity: 1; } to { opacity: 0; } }
        .fpx-report-swal.swal2-popup {
            width: min(480px, calc(100% - 32px)); padding: 32px; border: 1px solid var(--bq-border);
            border-radius: 16px; background: var(--bq-paper); color: var(--bq-ink);
            font-family: var(--bq-font); box-shadow: var(--bq-shadow); text-align: left;
        }
        .fpx-report-swal .swal2-title {
            min-width: 0; margin: 20px 0 0; padding: 0; color: var(--bq-ink);
            font-size: 22px; font-weight: 600; line-height: 1.4; text-align: left; overflow-wrap: break-word;
        }
        .fpx-report-swal .swal2-html-container {
            margin: 12px 0 0; padding: 0; color: var(--bq-muted); font-size: 14px;
            line-height: 1.8; text-align: left; overflow-wrap: anywhere;
        }
        .fpx-report-swal .swal2-icon {
            width: 48px; height: 48px; margin: 0; border-width: 1px;
            color: var(--bq-accent); border-color: var(--bq-accent); font-size: 12px;
        }
        .fpx-report-swal .swal2-icon.swal2-success { color: var(--bq-success); border-color: var(--bq-success); }
        .fpx-report-swal .swal2-actions {
            width: 100%; justify-content: flex-end; gap: 10px; margin: 28px 0 0;
            padding-top: 20px; border-top: 1px solid var(--bq-border);
        }
        .fpx-report-swal-button {
            min-height: 44px; margin: 0; padding: 10px 20px; border: 1px solid var(--bq-accent);
            border-radius: 7px; background: var(--bq-accent); color: var(--bq-paper);
            font: 600 14px/1.5 var(--bq-font); cursor: pointer;
        }
        .fpx-report-swal-button:focus-visible { outline: 3px solid var(--bq-accent); outline-offset: 4px; }
        @media (hover: hover) { .fpx-report-swal-button:hover { background: var(--bq-accent-hover); } }
        @media (max-width: 575.98px) {
            .fpx-report-card { padding: 1.25rem !important; }
            .fpx-report-swal.swal2-popup { padding: 24px; }
            .fpx-report-swal .swal2-actions { display: flex; flex-wrap: wrap; }
            .fpx-report-swal-button { flex: 1; }
        }
        @media (prefers-reduced-motion: reduce) {
            .fpx-report-swal-container, .fpx-report-swal, .fpx-report-swal * { animation: none !important; transition: none !important; }
        }
    </style>
@endpush

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
    <script src="{{ asset('js/report-fpx.js') }}?v={{ filemtime(public_path('js/report-fpx.js')) }}" defer></script>
@endpush
