@extends($layout ?? 'layouts.v3.master')

@section('styles')
    <link href="{{ asset('css/components/bq-upload-tokens.css') }}" rel="stylesheet">
    <link href="{{ asset('css/components/bq-upload.css') }}" rel="stylesheet">
    <link href="{{ asset('css/components/badges.css') }}" rel="stylesheet">
    <link href="{{ asset('css/components/custom-table.css') }}" rel="stylesheet">
    <link href="{{ asset('css/components/guideline-card.css') }}" rel="stylesheet">
    <style>
        /* Full grid borders — outer table + column separators */
        #dt_sow_items {
            border: 1px solid #e2e8f0;
        }

        #dt_sow_items th,
        #dt_sow_items td {
            border-right: 1px solid #e2e8f0 !important;
        }

        #dt_sow_items th:last-child,
        #dt_sow_items td:last-child {
            border-right: none !important;
        }

        /* Alternating group background for each SOW item and its detail rows */
        #dt_sow_items tbody .group-alt td {
            background-color: #f8fafc;
        }

        /* Merge the first column visually between an item and its SOW details */
        #dt_sow_items tbody .sow-item-row td:first-child,
        #dt_sow_items tbody .sow-detail-row td:first-child {
            border-bottom: none !important;
        }

        /* ── Tree connector lines ─────────────────────────────────────────────────── */

        /* Item row with SOW details: horizontal branch and vertical connector */
        #dt_sow_items tbody .item-has-sow-details>td:first-child {
            position: relative;
        }

        /* Horizontal branch pointing right to the item input (─) */
        #dt_sow_items tbody .item-has-sow-details>td:first-child::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 50%;
            width: 7px;
            height: 1.5px;
            background: #cbd5e1;
            transform: translateY(-50%);
        }

        /* Vertical line going down to the first SOW detail row */
        #dt_sow_items tbody .item-has-sow-details>td:first-child::after {
            content: '';
            position: absolute;
            left: 10px;
            top: 50%;
            bottom: 0;
            width: 1.5px;
            background: #cbd5e1;
        }

        /* SOW detail row: full-height vertical line and horizontal branch */
        #dt_sow_items tbody .sow-detail-row>td:first-child {
            position: relative;
        }

        #dt_sow_items tbody .sow-detail-row>td:first-child::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 1.5px;
            background: #cbd5e1;
        }

        #dt_sow_items tbody .sow-detail-row>td:first-child::after {
            content: '';
            position: absolute;
            left: 10px;
            top: 50%;
            width: 18px;
            height: 1.5px;
            background: #cbd5e1;
            transform: translateY(-50%);
        }

        /* Last SOW detail row: vertical line stops at the midpoint */
        #dt_sow_items tbody .sow-detail-last>td:first-child::before {
            bottom: 50%;
        }

        #dt_sow_items .sow-row-number {
            display: inline-block;
            flex: 0 0 30px;
            padding-top: 7px;
            color: #64748b;
            font-size: 0.78rem;
            font-weight: 700;
            text-align: right;
        }

        #dt_sow_items tbody .sow-item-row textarea {
            font-weight: 800;
        }

        #dt_sow_items tbody .sow-detail-row textarea,
        #dt_sow_items tbody .sow-detail-row input {
            font-weight: 400;
        }

        #dt_sow_items tfoot td {
            background-color: #f8fafc;
            color: #64748b;
            border-top: 2px solid #e2e8f0;
        }

        .sow-summary-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.65rem;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            background: #fff;
            color: #64748b;
            font-size: 0.75rem;
        }

        .sow-summary-pill strong {
            color: #0f172a;
        }

        .sow-empty-state-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #fff1f2;
            color: #e11d48;
        }

        /* Vendor response table: make parent items and answerable details easy to scan. */
        #dt_sow_items.sow-vendor-table {
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            border-collapse: separate;
            border-spacing: 0;
            overflow: hidden;
        }

        #dt_sow_items.sow-vendor-table thead th {
            padding: 0.9rem 1rem;
            background: #f8fafc;
            color: #475569;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.045em;
            text-transform: uppercase;
            border-bottom: 1px solid #dbe3ee;
        }

        #dt_sow_items.sow-vendor-table tbody td {
            padding: 0.85rem 1rem;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
        }

        #dt_sow_items.sow-vendor-table tbody tr.sow-vendor-main-row > td {
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
        }

        #dt_sow_items.sow-vendor-table tbody tr.sow-vendor-main-row td:first-child {
            padding-top: 1rem;
            padding-bottom: 1rem;
        }

        #dt_sow_items.sow-vendor-table .sow-row-number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-basis: 34px;
            min-width: 34px;
            padding: 0.25rem 0;
            border-radius: 0.5rem;
            background: #eaf0f8;
            color: #334155;
            font-size: 0.75rem;
            text-align: center;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-main-content {
            min-width: 0;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-main-title {
            color: #172033;
            font-size: 0.92rem;
            font-weight: 700;
            line-height: 1.45;
            overflow-wrap: anywhere;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-parent-note {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.3rem 0.55rem;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            background: #fff;
            color: #64748b;
            font-size: 0.68rem;
            white-space: nowrap;
        }

        #dt_sow_items.sow-vendor-table tbody tr.sow-vendor-detail-row > td {
            background: #fff;
        }

        #dt_sow_items.sow-vendor-table tbody tr.sow-vendor-detail-row:last-of-type > td {
            border-bottom-color: #e2e8f0;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-detail-description {
            color: #334155;
            font-size: 0.875rem;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-answer-wrap {
            min-width: 140px;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-answer {
            min-height: 42px;
            border: 1px solid #cbd5e1;
            border-radius: 0.65rem;
            background-color: #fff;
            color: #334155;
            font-size: 0.84rem;
            font-weight: 600;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-answer:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.14);
        }

        #dt_sow_items.sow-vendor-table tr.sow-answer-yes .sow-vendor-answer {
            border-color: #86efac;
            background-color: #f0fdf4;
            color: #166534;
        }

        #dt_sow_items.sow-vendor-table tr.sow-answer-no .sow-vendor-answer {
            border-color: #fda4af;
            background-color: #fff1f2;
            color: #9f1239;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-answer:disabled {
            cursor: not-allowed;
            background-color: #f1f5f9;
            color: #64748b;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-note {
            min-height: 42px;
            border: 1px solid #cbd5e1;
            border-radius: 0.65rem;
            color: #334155;
            font-size: 0.82rem;
            line-height: 1.45;
            resize: vertical;
        }

        #dt_sow_items.sow-vendor-table .sow-vendor-note:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.14);
        }

        .sow-vendor-instructions {
            display: flex;
            align-items: flex-start;
            gap: 0.7rem;
            margin-bottom: 1rem;
            padding: 0.85rem 1rem;
            border: 1px solid #c7d2fe;
            border-radius: 0.75rem;
            background: #eef2ff;
            color: #3730a3;
            font-size: 0.82rem;
            line-height: 1.5;
        }

        .sow-vendor-instructions svg {
            flex: 0 0 auto;
            margin-top: 0.08rem;
        }

        @media (max-width: 575.98px) {
            #dt_sow_items.sow-vendor-table {
                min-width: 760px;
            }

            #dt_sow_items.sow-vendor-table tbody td {
                padding: 0.7rem;
            }

            #dt_sow_items.sow-vendor-table .sow-vendor-answer-wrap {
                min-width: 125px;
            }
        }
    </style>
@endsection

@section('content')
    <!-- HEADER -->
    <div class="d-flex flex-column flex-lg-row justify-content-start align-items-start align-items-lg-center mb-4">
        <div>
            <h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">{{ $vendorId ? 'Jawapan Skop Kerja (SOW)' : 'Cipta Skop Kerja (SOW)' }}</h3>
            <p class="text-muted small m-0">{{ $vendorId ? 'Jawab setiap butiran SOW yang ditetapkan oleh urus setia.' : 'Sediakan maklumat Skop Kerja (SOW) bagi tender / sebutharga ini.' }}</p>
        </div>
    </div>

    <!-- TENDER INFO CARD -->
    <div class="content-card mb-4 p-0">
        <div class="content-card-body p-4">

            <!-- Tajuk Tender -->
            <div class="mb-3 pb-3 border-bottom">
                <span class="text-muted fw-semibold text-uppercase d-block mb-1"
                    style="font-size: 0.67rem; letter-spacing: 0.5px;">Tajuk Tender</span>
                <h5 class="fw-bold text-dark mb-0" style="line-height: 1.45; font-size: 1rem;">
                    {{ $tender->tajuk_tender ?? $tender->name ?? '-' }}
                    <span class="fw-normal text-muted fst-italic" style="font-size: 0.85rem;">({{ $tender->kategori_perolehan_name ?? '-' }})</span>
                </h5>
            </div>

            <!-- Metadata -->
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <span class="text-muted fw-semibold text-uppercase d-block mb-1"
                        style="font-size: 0.67rem; letter-spacing: 0.5px;">No. Tender</span>
                    <span class="fw-semibold text-dark" style="font-size: 0.875rem;">{{ $tender->no_tender ?? '-' }}</span>
                </div>
                <div class="col-6 col-md-3">
                    <span class="text-muted fw-semibold text-uppercase d-block mb-1"
                        style="font-size: 0.67rem; letter-spacing: 0.5px;">PTJ</span>
                    <span class="fw-semibold text-dark" style="font-size: 0.875rem;">{{ optional($tender->tenderer)->name ?? '-' }}</span>
                </div>
            </div>

        </div>
    </div>

    <!-- ===================== SECTION 2: ITEM SKOP KERJA SOW (table) ===================== -->
    <div class="content-card mb-4 p-0">
        <div class="content-card-header p-4 pb-3 border-bottom">
            <div class="d-flex align-items-center gap-3 w-100">
                <div class="content-card-icon" style="width: 38px; height: 38px;">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                        <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                        <line x1="8" y1="6" x2="16" y2="6"></line>
                        <line x1="8" y1="10" x2="16" y2="10"></line>
                    </svg>
                </div>
                <h3 class="content-card-title mb-0" style="font-size: 1rem;">Item Skop Kerja (SOW)</h3>
                @if ($vendorId)
                    <span id="sow-vendor-submission-status" class="badge-status {{ $vendorStatus['status_class'] ?? 'badge-status-warning' }} ms-auto">
                        {{ $vendorStatus['label'] ?? 'Belum Selesai' }}
                    </span>
                @endif
            </div>
        </div>
        <div class="content-card-body p-3">

            @if (!$vendorId)
            <!-- Excel actions -->
            <div class="border rounded-3 p-3 p-lg-4 mb-3" style="background:#f8fafc;">
                <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                    <div class="d-flex align-items-start gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-white border text-success flex-shrink-0"
                            style="width:36px;height:36px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="8" y1="13" x2="16" y2="13"></line>
                                <line x1="8" y1="17" x2="16" y2="17"></line>
                            </svg>
                        </span>
                        <div>
                            <div class="fw-bold text-dark" style="font-size:0.9rem;">Pengurusan Fail Excel</div>
                            <div class="small text-muted">Muat turun templat kosong untuk diisi atau import fail .xlsx.</div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" id="btn-muat-turun-kosong"
                            class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1"
                            title="Muat turun struktur kosong untuk diisi dalam Excel">
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                <polyline points="7 10 12 15 17 10"></polyline>
                                <line x1="12" y1="15" x2="12" y2="3"></line>
                            </svg>
                            Templat Kosong
                        </button>
                        <label class="btn btn-sm btn-success d-inline-flex align-items-center gap-1 mb-0"
                            style="cursor:pointer;" title="Import fail .xlsx ke dalam jadual SOW">
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                <polyline points="17 8 12 3 7 8"></polyline>
                                <line x1="12" y1="3" x2="12" y2="15"></line>
                            </svg>
                            Import Fail Excel
                            <input type="file" id="input-muat-naik-sow" name="sow_file" accept=".xlsx" hidden>
                        </label>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-2 border-top mt-3 pt-2 small text-warning-emphasis">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1">
                        <path d="M10.3 3.9 2.5 17.4A2 2 0 0 0 4.2 20h15.6a2 2 0 0 0 1.7-2.6L13.7 3.9a2 2 0 0 0-3.4 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                    <span>Import fail akan menggantikan semua item yang sedang dipaparkan.</span>
                </div>
            </div>
            @endif

            <!-- Manual item entry -->
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                @if (!$vendorId)<div class="d-flex flex-wrap gap-2">
                    <span class="sow-summary-pill"><strong id="sow-item-count">0</strong> item utama</span>
                    <span class="sow-summary-pill"><strong id="sow-detail-count">0</strong> butiran SOW</span>
                </div>@endif
                @if (!$vendorId)<button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center justify-content-center gap-1 flex-shrink-0 add_btn_item">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    Tambah Item
                </button>@endif
            </div>

            @if ($vendorId)
            <div class="sow-vendor-instructions" role="note">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"></circle>
                    <path d="M12 16v-4"></path>
                    <path d="M12 8h.01"></path>
                </svg>
                <span><strong>Cara menjawab:</strong> pilih Ya atau Tidak bagi setiap butiran skop kerja. Isi Cadangan Petender jika ada maklumat tambahan; item utama tidak memerlukan jawapan.</span>
            </div>
            @endif

            <div class="table-responsive">
                <table id="dt_sow_items" class="table table-modern w-100 mb-0 {{ $vendorId ? 'sow-vendor-table' : '' }}">
                    <thead>
                        <tr>
                            <th>
                                {{ $vendorId ? 'Butiran Skop Kerja' : 'Item' }}
                                <div style="font-size: 0.68rem; font-weight: 600; text-transform: none; letter-spacing: 0; color: #94a3b8; margin-top: 2px;">
                                    {{ $vendorId ? 'Jawapan diperlukan bagi setiap butiran' : 'Butiran SOW' }}
                                </div>
                            </th>
                            <th class="text-center" style="width: 180px;">{{ $vendorId ? 'Jawapan Petender' : 'Penetapan Skema' }}</th>
                            <th class="text-center" style="width: 240px;">{{ $vendorId ? 'Cadangan Petender' : 'Penetapan Skor' }}</th>
                            <th class="text-center {{ $vendorId ? 'd-none' : '' }}" style="width: 150px;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr id="tbl-no-data">
                            <td colspan="{{ $vendorId ? 3 : 4 }}" class="text-center py-5">
                                <div class="d-flex flex-column align-items-center gap-2">
                                    <span class="sow-empty-state-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                                            fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                                            <line x1="8" y1="7" x2="16" y2="7"></line>
                                            <line x1="8" y1="11" x2="16" y2="11"></line>
                                        </svg>
                                    </span>
                                    <div>
                                        <div class="fw-semibold text-dark">Tiada rekod tersedia</div>
                                        <div class="small text-muted">Tambah item secara manual atau import fail Excel untuk bermula.</div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    @if (!$vendorId)<tfoot>
                        <tr>
                            <td colspan="2" class="text-end py-3 pe-3 {{ $vendorId ? 'd-none' : '' }}">
                                <span class="small fw-semibold text-muted text-uppercase" style="letter-spacing:0.5px;">Jumlah Penetapan Skor</span>
                            </td>
                            <td class="text-center py-3 fw-bold {{ $vendorId ? 'd-none' : '' }}" id="sow-total-score">0</td>
                            <td class="{{ $vendorId ? 'd-none' : '' }}"></td>
                        </tr>
                    </tfoot>@endif
                </table>
            </div>
            @if (!$vendorId)<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mt-3">
                <div class="small text-muted">Muat turun salinan Excel bagi item dan butiran SOW yang dipaparkan dalam jadual ini.</div>
                <button type="button" id="btn-muat-turun-templat"
                    class="btn btn-sm btn-outline-success d-inline-flex align-items-center justify-content-center gap-1 flex-shrink-0"
                    title="Muat turun item dan butiran SOW semasa ke fail Excel">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24"
                        fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                        stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="7 10 12 15 17 10"></polyline>
                        <line x1="12" y1="15" x2="12" y2="3"></line>
                    </svg>
                    Muat Turun Data SOW (Excel)
                </button>
            </div>@endif
        </div>
    </div>

    <!-- BOTTOM ACTION BUTTONS -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <a href="{{ $vendorId ? (request('return') ?: route('tenders.show', $tender->id) . '#vt-dokumen-tawaran') : route('senaraiTeknikal', $tender->uuid) }}"
            class="btn-form btn-form-secondary">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="19" y1="12" x2="5" y2="12"></line>
                <polyline points="12 19 5 12 12 5"></polyline>
            </svg>
            Kembali
        </a>
        <div class="d-flex gap-2">
            @if ($vendorId)
            <button type="button" id="btn-draf" class="btn-form btn-form-primary" {{ !$isVendorEditable ? 'disabled' : '' }}>
                <span id="btn-draf-label">{{ ($vendorStatus['status'] ?? '') === 'submitted' ? 'Simpan Perubahan' : 'Simpan Draf' }}</span>
            </button>
            <button type="button" id="btn-selesai" class="btn-form btn-form-success" {{ !$isVendorEditable ? 'disabled' : '' }}>
                Hantar
            </button>
            @else
            <button type="button" id="btn-draf" class="btn-form btn-form-primary">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                Simpan Draf
            </button>
            <button type="button" id="btn-selesai" class="btn-form btn-form-success">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"></path></svg>
                Selesai
            </button>
            @endif
        </div>
    </div>
@endsection



@section('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/exceljs@4.3.0/dist/exceljs.min.js"></script>
    <script>
        $(function () {
            const sowDialog = Swal.mixin({
                buttonsStyling: false,
                heightAuto: false,
                scrollbarPadding: false,
                showClass: { popup: 'bq-dialog-fade-in', backdrop: 'bq-backdrop-fade-in' },
                hideClass: { popup: 'bq-dialog-fade-out', backdrop: 'bq-backdrop-fade-out' },
                customClass: {
                    container: 'bq-dialog-container',
                    popup: 'bq-dialog',
                    confirmButton: 'bq-dialog-button',
                    cancelButton: 'bq-dialog-button bq-dialog-cancel'
                }
            });

            var SOW_VENDOR_VIEW = @json((bool) $vendorId);
            var SOW_VENDOR_MODE = @json((bool) $isVendorEditable);
            var SOW_INITIAL_ITEMS = @json($sowData['items'] ?? []);
            var SOW_VENDOR_RESPONSES = @json($vendorResponses ?? []);
            var SOW_SAVE_URL = @json(route('senaraiTeknikal.skopKerja.store', $tender->uuid));
            var SOW_CHECKLIST_URL = @json(route('senaraiTeknikal', $tender->uuid));
            var SOW_CSRF = @json(csrf_token());

            function escapeHtml(value) {
                return $('<div>').text(value == null ? '' : String(value)).html();
            }

            function syncSowItemEmptyState() {
                var itemCount = $('#dt_sow_items tbody tr.sow-item-row').length;
                var detailCount = $('#dt_sow_items tbody tr.sow-detail-row').length;
                var hasItems = itemCount > 0;

                $('#tbl-no-data').toggle(!hasItems);
                $('#sow-item-count').text(itemCount);
                $('#sow-detail-count').text(detailCount);
            }

            function updateSowTotalScore() {
                var total = 0;
                $('#dt_sow_items tbody .sow-detail-row input[name="sow_detail_score[]"]').each(function () {
                    total += parseFloat($(this).val()) || 0;
                });

                $('#sow-total-score').text(Number(total.toFixed(2)));
            }

            var SOW_EXCEL_HEADERS = ['Item', 'Butiran SOW', 'Penetapan Skema', 'Penetapan Skor'];

            function downloadSowExcel(filename, includeCurrentData) {
                if (typeof ExcelJS === 'undefined') {
                    window.alert('Fungsi Excel tidak dapat dimuatkan. Sila muat semula halaman dan cuba lagi.');
                    return;
                }

                var workbook = new ExcelJS.Workbook();
                var worksheet = workbook.addWorksheet('Skop Kerja SOW');
                worksheet.columns = [
                    { width: 40 },
                    { width: 55 },
                    { width: 22 },
                    { width: 18 },
                ];

                var header = worksheet.addRow(SOW_EXCEL_HEADERS);
                header.height = 24;
                header.eachCell(function (cell) {
                    cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFCC0000' } };
                    cell.font = { bold: true, color: { argb: 'FFFFFFFF' }, size: 10 };
                    cell.alignment = { vertical: 'middle', horizontal: 'center', wrapText: true };
                });
                worksheet.getCell('A1').note = 'Masukkan tajuk item utama SOW di sini.';
                worksheet.getCell('B1').note = 'Masukkan butiran di baris selepas item. Biarkan lajur Item kosong untuk mengaitkan butiran dengan item di atas.';
                worksheet.getCell('C1').note = 'Skema ditetapkan oleh sistem kepada Ya/Tidak. Nilai dalam lajur ini tidak akan digunakan semasa import.';
                worksheet.getCell('D1').note = 'Masukkan skor. Jika kosong, skor akan ditetapkan kepada 1.';

                if (includeCurrentData) {
                    $('#dt_sow_items tbody tr.sow-item-row').each(function () {
                        var $item = $(this);
                        var itemTitle = $.trim($item.find('textarea[name="sow_item_title[]"]').val() || '');
                        var $details = getSowDetails($item);
                        var firstRowNumber = worksheet.rowCount + 1;

                        worksheet.addRow([itemTitle, '', '', '']);

                        $details.each(function () {
                            var $detail = $(this);
                            var description = $.trim($detail.find('textarea[name="sow_detail_description[]"]').val() || '');
                            var score = $detail.find('input[name="sow_detail_score[]"]').val();
                            var detailRow = worksheet.addRow(['', description, 'Ya/Tidak', score === '' ? 1 : Number(score)]);
                            detailRow.getCell(2).alignment = { vertical: 'top', wrapText: true };
                        });

                        var lastRowNumber = worksheet.rowCount;
                        if ($details.length > 0) {
                            worksheet.mergeCells(firstRowNumber, 1, lastRowNumber, 1);
                        }
                        worksheet.getCell(firstRowNumber, 1).alignment = { vertical: 'top', wrapText: true };
                    });
                }

                workbook.xlsx.writeBuffer().then(function (buffer) {
                    var blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
                    var url = URL.createObjectURL(blob);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = filename;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    window.setTimeout(function () { URL.revokeObjectURL(url); }, 0);
                }).catch(function (error) {
                    console.error('SOW Excel export error:', error);
                    window.alert('Templat Excel SOW gagal dijana. Sila cuba lagi.');
                });
            }

            function sowExcelCellText(row, columnNumber) {
                var cell = row.getCell(columnNumber);
                if (cell.master && cell.master !== cell) return '';

                var value = cell.value;
                if (value === null || value === undefined) return '';
                if (typeof value === 'object' && value.richText) {
                    return value.richText.map(function (part) { return part.text; }).join('').trim();
                }
                if (typeof value === 'object' && value.text !== undefined) return String(value.text).trim();
                if (typeof value === 'object' && value.result !== undefined) return String(value.result).trim();
                return String(value).trim();
            }

            function importSowExcel(file) {
                if (typeof ExcelJS === 'undefined') {
                    window.alert('Fungsi Excel tidak dapat dimuatkan. Sila muat semula halaman dan cuba lagi.');
                    return;
                }

                var reader = new FileReader();
                reader.onload = function (event) {
                    var workbook = new ExcelJS.Workbook();
                    workbook.xlsx.load(event.target.result).then(async function () {
                        var worksheet = workbook.worksheets[0];
                        if (!worksheet) throw new Error('Fail Excel tidak mempunyai helaian untuk SOW.');

                        var actualHeaders = SOW_EXCEL_HEADERS.map(function (_, index) {
                            return sowExcelCellText(worksheet.getRow(1), index + 1).toLowerCase();
                        });
                        var expectedHeaders = SOW_EXCEL_HEADERS.map(function (header) { return header.toLowerCase(); });
                        if (actualHeaders.some(function (header, index) { return header !== expectedHeaders[index]; })) {
                            throw new Error('Format lajur tidak sepadan. Sila gunakan Templat SOW yang disediakan.');
                        }

                        var groups = [];
                        var currentGroup = null;
                        var invalidRow = null;

                        worksheet.eachRow(function (row, rowNumber) {
                            if (rowNumber === 1) return;
                            var itemTitle = sowExcelCellText(row, 1);
                            var description = sowExcelCellText(row, 2);
                            var scoreText = sowExcelCellText(row, 4);
                            if (!itemTitle && !description && !sowExcelCellText(row, 3) && !scoreText) return;
                            if (itemTitle.indexOf('[CONTOH]') === 0 || description.indexOf('[CONTOH]') === 0) return;

                            if (itemTitle && itemTitle !== '-') {
                                currentGroup = { title: itemTitle, details: [] };
                                groups.push(currentGroup);
                            }

                            if (description && description !== '-') {
                                if (!currentGroup) {
                                    invalidRow = rowNumber;
                                    return;
                                }
                                var score = scoreText === '' || scoreText === '-' ? 1 : Number(scoreText);
                                if (!Number.isFinite(score) || score < 0) {
                                    invalidRow = rowNumber;
                                    return;
                                }
                                currentGroup.details.push({ description: description, score: score });
                            }
                        });

                        if (invalidRow !== null) {
                            throw new Error('Data SOW tidak sah pada baris ' + invalidRow + '. Pastikan butiran mempunyai item utama dan skor ialah nombor sifar atau lebih.');
                        }
                        if (groups.length === 0) {
                            throw new Error('Tiada item SOW untuk diimport. Sila isi templat terlebih dahulu.');
                        }

                        var hasExistingRows = $('#dt_sow_items tbody tr.sow-item-row').length > 0;
                        if (hasExistingRows) {
                            var confirmation = await sowDialog.fire({
                                title: 'Gantikan Item Skop Kerja?',
                                text: 'Import ini akan menggantikan semua item skop kerja yang sedang dipaparkan. Teruskan?',
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonText: 'Ya, teruskan',
                                cancelButtonText: 'Batal',
                                reverseButtons: true
                            });
                            if (!confirmation.isConfirmed) return;
                        }

                        $('#dt_sow_items tbody tr.sow-item-row, #dt_sow_items tbody tr.sow-detail-row').remove();
                        groups.forEach(function (group) {
                            var $item = buildSowItemRow();
                            $item.find('textarea[name="sow_item_title[]"]').val(group.title);
                            $('#dt_sow_items tbody').append($item);

                            group.details.forEach(function (detail) {
                                var $detail = buildSowDetailRow();
                                $detail.find('textarea[name="sow_detail_description[]"]').val(detail.description);
                                $detail.find('input[name="sow_detail_score[]"]').val(detail.score);
                                var $siblings = getSowDetails($item);
                                ($siblings.length ? $siblings.last() : $item).after($detail);
                            });
                        });

                        syncSowItemEmptyState();
                        reindexSowRows();
                        updateSowTotalScore();
                        await sowDialog.fire({
                            title: 'Import Berjaya',
                            text: 'Data skop kerja berjaya dimuat naik ke dalam borang. Data ini belum disimpan ke dalam sistem.',
                            icon: 'success',
                            confirmButtonText: 'OK'
                        });
                    }).catch(function (error) {
                        console.error('SOW Excel import error:', error);
                        window.alert(error.message || 'Gagal membaca fail Excel SOW. Sila pastikan fail .xlsx adalah sah.');
                    }).finally(function () {
                        $('#input-muat-naik-sow').val('');
                    });
                };
                reader.onerror = function () {
                    window.alert('Fail Excel SOW tidak dapat dibaca.');
                    $('#input-muat-naik-sow').val('');
                };
                reader.readAsArrayBuffer(file);
            }

            $('#btn-muat-turun-kosong').on('click', function () {
                downloadSowExcel('templat_sow_kosong.xlsx', false);
            });

            $('#btn-muat-turun-templat').on('click', function () {
                downloadSowExcel('templat_sow.xlsx', true);
            });

            $('#input-muat-naik-sow').on('change', function () {
                var file = this.files && this.files[0];
                if (!file) return;
                if (!/\.xlsx$/i.test(file.name)) {
                    window.alert('Sila pilih fail Excel dalam format .xlsx.');
                    $(this).val('');
                    return;
                }
                importSowExcel(file);
            });

            function buildSowItemRow(item) {
                item = item || {};
                var titleCell = SOW_VENDOR_VIEW
                    ? '<div class="sow-vendor-main-content"><div class="sow-vendor-main-title">' + escapeHtml(item.title || '') + '</div></div>'
                    : '<textarea name="sow_item_title[]" class="form-control form-control-sm" rows="1" placeholder="Tajuk item..." style="resize:vertical;min-height:32px;"></textarea>';
                var actionCell = SOW_VENDOR_VIEW ? '' : '<div class="d-flex flex-column gap-1"><button type="button" class="btn btn-sm btn-primary btn-tambah-sow-detail" style="font-size:0.72rem;white-space:nowrap;">+ Tambah Butiran</button><button type="button" class="btn btn-sm btn-outline-danger btn-hapus-sow-item" style="font-size:0.72rem;">Hapus Item</button></div>';
                var vendorParentClass = SOW_VENDOR_VIEW ? ' sow-vendor-main-row' : '';
                var parentResponse = SOW_VENDOR_VIEW
                    ? '<span class="sow-vendor-parent-note">Tidak perlu dijawab</span>'
                    : '-';
                var $row = $('<tr class="sow-item-row' + vendorParentClass + '" data-item-uuid="' + escapeHtml(item.uuid || '') + '">' +
                    '<td><div class="d-flex align-items-start gap-2"><span class="sow-row-number"></span>' + titleCell + '</div></td>' +
                    '<td class="text-center text-muted small">' + parentResponse + '</td>' +
                    '<td class="text-center text-muted small">-</td>' +
                    '<td class="text-center ' + (SOW_VENDOR_VIEW ? 'd-none' : '') + '">' + actionCell + '</td>' +
                    '</tr>');
                if (!SOW_VENDOR_VIEW) $row.find('textarea').val(item.title || '');
                return $row;
            }

            function buildSowDetailRow(detail) {
                detail = detail || {};
                var answer = SOW_VENDOR_RESPONSES[detail.uuid || ''] || {};
                var descriptionCell = SOW_VENDOR_VIEW
                    ? '<div class="sow-vendor-detail-description">' + escapeHtml(detail.description || '') + '</div>'
                    : '<textarea name="sow_detail_description[]" class="form-control form-control-sm" rows="1" placeholder="Butiran skop kerja..." style="resize:vertical;min-height:32px;"></textarea>';
                var schemaCell = SOW_VENDOR_VIEW
                    ? '<div class="sow-vendor-answer-wrap"><select name="sow_answer[' + escapeHtml(detail.uuid || '') + ']" class="form-select form-select-sm sow-vendor-answer" aria-label="Jawapan bagi butiran skop kerja"><option value="">Sila Pilih...</option><option value="yes">Ya</option><option value="no">Tidak</option></select></div>'
                    : '<span class="small fw-semibold">Ya/Tidak</span><input type="hidden" name="sow_detail_type[]" value="yes_no">';
                var scoreCell = SOW_VENDOR_VIEW
                    ? ''
                    : '<input type="number" name="sow_detail_score[]" class="form-control form-control-sm text-center" value="' + escapeHtml(detail.max_score == null ? 1 : detail.max_score) + '" min="0" step="any" aria-label="Penetapan skor" style="max-width:90px;margin:0 auto;">';
                var vendorNoteCell = SOW_VENDOR_VIEW
                    ? '<textarea name="sow_cadangan[' + escapeHtml(detail.uuid || '') + ']" class="form-control form-control-sm sow-vendor-note" rows="2" maxlength="2000" placeholder="Cadangan atau catatan tambahan (pilihan)" aria-label="Cadangan petender bagi butiran skop kerja">' + escapeHtml(answer.cadangan || '') + '</textarea>'
                    : '';
                var actionCell = SOW_VENDOR_VIEW ? '' : '<button type="button" class="btn btn-sm btn-outline-danger btn-hapus-sow-detail" style="font-size:0.72rem;width:100%;">Hapus</button>';
                var vendorDetailClass = SOW_VENDOR_VIEW ? ' sow-vendor-detail-row' : '';
                var $row = $('<tr class="sow-detail-row' + vendorDetailClass + '" data-detail-uuid="' + escapeHtml(detail.uuid || '') + '">' +
                    '<td style="padding-left:28px;"><div class="d-flex align-items-start gap-2"><span class="sow-row-number"></span>' + descriptionCell + '</div></td>' +
                    '<td class="text-center">' + schemaCell + '</td>' +
                    '<td class="' + (SOW_VENDOR_VIEW ? '' : 'text-center') + '">' + (SOW_VENDOR_VIEW ? vendorNoteCell : scoreCell) + '</td>' +
                    '<td class="text-center ' + (SOW_VENDOR_VIEW ? 'd-none' : '') + '">' + actionCell + '</td>' +
                    '</tr>');
                if (!SOW_VENDOR_VIEW) $row.find('textarea').val(detail.description || '');
                else {
                    $row.find('.sow-vendor-answer').val(answer.pematuhan || '');
                    syncVendorAnswerState($row.find('.sow-vendor-answer'));
                    if (!SOW_VENDOR_MODE) $row.find('.sow-vendor-answer').prop('disabled', true);
                    if (!SOW_VENDOR_MODE) $row.find('.sow-vendor-note').prop('disabled', true);
                }
                return $row;
            }

            function syncVendorAnswerState($select) {
                var $row = $select.closest('tr');
                $row.removeClass('sow-answer-yes sow-answer-no');
                if ($select.val() === 'yes') $row.addClass('sow-answer-yes');
                if ($select.val() === 'no') $row.addClass('sow-answer-no');
            }

            function updateVendorSubmitState() {
                if (!SOW_VENDOR_VIEW || !SOW_VENDOR_MODE) return;

                var $answers = $('#dt_sow_items .sow-vendor-answer');
                var allAnswered = $answers.length > 0;
                $answers.each(function () {
                    if (!['yes', 'no'].includes($(this).val())) allAnswered = false;
                });

                $('#btn-selesai').prop('disabled', !allAnswered);
            }

            function renderInitialSow() {
                if (!Array.isArray(SOW_INITIAL_ITEMS)) return;
                SOW_INITIAL_ITEMS.forEach(function (item) {
                    var $item = buildSowItemRow(item);
                    $('#dt_sow_items tbody').append($item);
                    var $anchor = $item;
                    (item.details || []).forEach(function (detail) {
                        var $detail = buildSowDetailRow(detail);
                        $anchor.after($detail);
                        $anchor = $detail;
                    });
                });
                syncSowItemEmptyState();
                reindexSowRows();
                updateSowTotalScore();
            }

            function serializeSowTemplate() {
                var items = [];
                $('#dt_sow_items tbody tr.sow-item-row').each(function () {
                    var $item = $(this);
                    var details = getSowDetails($item).map(function () {
                        var $detail = $(this);
                        return {
                            uuid: $detail.attr('data-detail-uuid') || null,
                            description: $.trim($detail.find('textarea[name="sow_detail_description[]"]').val() || ''),
                            max_score: $detail.find('input[name="sow_detail_score[]"]').val()
                        };
                    }).get();
                    items.push({
                        uuid: $item.attr('data-item-uuid') || null,
                        title: $.trim($item.find('textarea[name="sow_item_title[]"]').val() || ''),
                        details: details
                    });
                });
                return items;
            }

            function serializeSowAnswers() {
                var details = {};
                $('#dt_sow_items tbody tr.sow-detail-row').each(function () {
                    var uuid = $(this).attr('data-detail-uuid');
                    if (uuid) {
                        details[uuid] = {
                            pematuhan: $(this).find('.sow-vendor-answer').val() || '',
                            cadangan: $.trim($(this).find('.sow-vendor-note').val() || '')
                        };
                    }
                });
                return details;
            }

            function saveSow(action) {
                var payload = SOW_VENDOR_VIEW
                    ? { action: action, details: serializeSowAnswers() }
                    : { action: action, items: serializeSowTemplate() };
                $('#btn-draf, #btn-selesai').prop('disabled', true);
                fetch(SOW_SAVE_URL, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': SOW_CSRF },
                    body: JSON.stringify(payload)
                }).then(function (response) {
                    return response.json().then(function (data) {
                        var validationMessage = Object.values(data.errors || {}).flat().find(Boolean);
                        if (data.errors && data.errors.items) {
                            validationMessage = 'Rekod item bagi skop kerja masih belum diisi';
                        }
                        if (!response.ok) throw new Error(validationMessage || data.message || 'SOW gagal disimpan.');
                        return data;
                    });
                }).then(async function (data) {
                    if (!SOW_VENDOR_VIEW && data.data) {
                        (data.data.items || []).forEach(function (item, itemIndex) {
                            var $item = $('#dt_sow_items tbody tr.sow-item-row').eq(itemIndex);
                            $item.attr('data-item-uuid', item.uuid);
                            (item.details || []).forEach(function (detail, detailIndex) {
                                getSowDetails($item).eq(detailIndex).attr('data-detail-uuid', detail.uuid);
                            });
                        });
                    }
                    if (SOW_VENDOR_VIEW && action === 'draft') {
                        var answeredCount = $('#dt_sow_items .sow-vendor-answer').filter(function () {
                            return ['yes', 'no'].includes($(this).val());
                        }).length;
                        $('#sow-vendor-submission-status')
                            .removeClass('badge-status-success badge-status-warning')
                            .addClass('badge-status-warning')
                            .text(answeredCount > 0 ? 'Dalam Proses' : 'Belum Selesai');
                        $('#btn-draf-label').text('Simpan Draf');
                        if (window.parent !== window) {
                            window.parent.postMessage({ type: 'vendor-form-dirty' }, window.location.origin);
                        }
                    }
                    await sowDialog.fire({
                        title: 'Berjaya!',
                        text: data.message || 'Maklumat berjaya disimpan.',
                        icon: 'success',
                        confirmButtonText: 'OK'
                    });
                    if (action === 'complete') window.location.href = SOW_CHECKLIST_URL;
                    if (action === 'submit') {
                        if (window.parent !== window) {
                            window.parent.postMessage({
                                type: 'vendor-form-complete',
                                status: 'success',
                                message: data.message || 'Jawapan skop kerja berjaya dihantar.'
                            }, window.location.origin);
                        } else if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                        }
                    }
                }).catch(function (error) {
                    sowDialog.fire({
                        title: 'Ralat',
                        text: error.message || 'SOW gagal disimpan. Sila cuba lagi.',
                        icon: 'error',
                        confirmButtonText: 'Tutup'
                    });
                }).finally(function () {
                    $('#btn-draf').prop('disabled', SOW_VENDOR_VIEW && !SOW_VENDOR_MODE);
                    if (SOW_VENDOR_VIEW) {
                        updateVendorSubmitState();
                    } else {
                        $('#btn-selesai').prop('disabled', false);
                    }
                });
            }

            function getSowDetails($itemRow) {
                var $details = $();
                var $next = $itemRow.next('.sow-detail-row');
                while ($next.length) {
                    $details = $details.add($next);
                    $next = $next.next('.sow-detail-row');
                }
                return $details;
            }

            function reindexSowRows() {
                var groupNumber = 0;
                $('#dt_sow_items tbody tr').removeClass('group-alt item-has-sow-details sow-detail-last');

                $('#dt_sow_items tbody tr.sow-item-row').each(function () {
                    var $item = $(this);
                    var $details = getSowDetails($item);
                    var $group = $item.add($details);
                    groupNumber++;

                    $item.find('.sow-row-number').text(groupNumber);
                    $details.each(function (detailIndex) {
                        $(this).find('.sow-row-number').text(groupNumber + '.' + (detailIndex + 1));
                    });

                    if (groupNumber % 2 === 0) $group.addClass('group-alt');
                    if ($details.length) {
                        $item.addClass('item-has-sow-details');
                        $details.last().addClass('sow-detail-last');
                    }
                });
            }

            $('.add_btn_item').on('click', function () {
                var $row = buildSowItemRow();
                $('#dt_sow_items tbody').append($row);
                syncSowItemEmptyState();
                reindexSowRows();
                updateSowTotalScore();
                $row.find('textarea').trigger('focus');
            });

            $('#dt_sow_items').on('click', '.btn-tambah-sow-detail', function () {
                var $item = $(this).closest('tr.sow-item-row');
                var $details = getSowDetails($item);
                var $last = $details.length ? $details.last() : $item;
                var $detail = buildSowDetailRow();
                $last.after($detail);
                syncSowItemEmptyState();
                reindexSowRows();
                updateSowTotalScore();
                $detail.find('textarea').trigger('focus');
            });

            $('#dt_sow_items').on('click', '.btn-hapus-sow-item', function () {
                var $item = $(this).closest('tr.sow-item-row');
                getSowDetails($item).remove();
                $item.remove();
                syncSowItemEmptyState();
                reindexSowRows();
                updateSowTotalScore();
            });

            $('#dt_sow_items').on('click', '.btn-hapus-sow-detail', function () {
                $(this).closest('tr.sow-detail-row').remove();
                syncSowItemEmptyState();
                reindexSowRows();
                updateSowTotalScore();
            });

            $('#dt_sow_items').on('input change', 'input[name="sow_detail_score[]"]', updateSowTotalScore);
            $('#dt_sow_items').on('change', '.sow-vendor-answer', function () {
                syncVendorAnswerState($(this));
                updateVendorSubmitState();
            });

            $('#btn-draf').on('click', function () {
                saveSow('draft');
            });
            $('#btn-selesai').on('click', function () {
                saveSow(SOW_VENDOR_VIEW ? 'submit' : 'complete');
            });

            renderInitialSow();
            syncSowItemEmptyState();
            updateSowTotalScore();
            updateVendorSubmitState();
        });
    </script>
@endsection

