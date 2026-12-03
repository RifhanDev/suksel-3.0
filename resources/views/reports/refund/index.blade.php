@extends('layouts.v3.master')

@section('content')
    @php
        $filterQuery = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $agencyLabel = 'Pejabat SUK Selangor';
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center mb-4">
        <div>
            <h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">Laporan Pemulangan Bayaran</h3>
            <p class="text-muted small m-0">Senarai permohonan pemulangan semula bagi {{ $agencyLabel }}.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3 mt-lg-0">
            <a class="btn btn-outline-success" href="{{ route('reports.refund.excel', $filterQuery) }}">
                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i> Excel
            </a>
            <a class="btn btn-outline-danger" href="{{ route('reports.refund.pdf', $filterQuery) }}">
                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> PDF
            </a>
        </div>
    </div>

    @if (session('report_refund_error'))
        <div class="alert alert-danger" role="alert">{{ session('report_refund_error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-2">
            <div class="content-card p-3 h-100 refund-summary-card">
                <div class="small text-muted">Jumlah Permohonan Pemulangan Bayaran</div>
                <div class="h4 fw-bold mb-0 mt-2" data-refund-summary="total">—</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-2">
            <div class="content-card p-3 h-100 refund-summary-card">
                <div class="small text-muted">Dalam Semakan BPM</div>
                <div class="h4 fw-bold mb-0 mt-2" data-refund-summary="in_review">—</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-2">
            <div class="content-card p-3 h-100 refund-summary-card">
                <div class="small text-muted">Lulus BPM</div>
                <div class="h4 fw-bold mb-0 mt-2" data-refund-summary="approved">—</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-2">
            <div class="content-card p-3 h-100 refund-summary-card">
                <div class="small text-muted">Ditolak BPM</div>
                <div class="h4 fw-bold mb-0 mt-2" data-refund-summary="rejected">—</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-2">
            <div class="content-card p-3 h-100 refund-summary-card">
                <div class="small text-muted">Amaun Pemulangan Bayaran Dimohon</div>
                <div class="h5 fw-bold mb-0 mt-2">RM <span data-refund-summary="requested_amount">—</span></div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-2">
            <div class="content-card p-3 h-100 refund-summary-card">
                <div class="small text-muted">Amaun Pemulangan Bayaran Diluluskan</div>
                <div class="h5 fw-bold mb-0 mt-2">RM <span data-refund-summary="approved_amount">—</span></div>
            </div>
        </div>
    </div>

    <div class="content-card p-4 mb-4">
        <form action="{{ route('reports.refund.index') }}" method="GET" class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-xl-3">
                <label for="date_from" class="form-label fw-semibold">Tarikh Mula</label>
                <input type="date" class="form-control" id="date_from" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <label for="date_to" class="form-label fw-semibold">Tarikh Akhir</label>
                <input type="date" class="form-control" id="date_to" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <label for="status" class="form-label fw-semibold">Status Permohonan</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected((string) ($filters['status'] ?? '') === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-xl-3">
                <label class="form-label fw-semibold">Agensi</label>
                <div class="form-control bg-light" aria-label="Agensi tetap">{{ $agencyLabel }}</div>
            </div>
            <div class="col-12 d-flex flex-wrap justify-content-end gap-2">
                <button type="submit" class="btn btn-form btn-form-primary">
                    <i class="bi bi-search me-1" aria-hidden="true"></i> Cari
                </button>
                <a href="{{ route('reports.refund.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <div class="content-card p-0">
        <div class="content-card-header p-4 pb-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h4 class="content-card-title mb-1">Senarai Permohonan Pemulangan Bayaran</h4>
                <div class="small text-muted">Amaun diluluskan mengira status Lulus BPM dan status susulan BKP (1, 3, 4).</div>
            </div>
            <span class="badge text-bg-light">{{ $agencyLabel }}</span>
        </div>
        <div class="content-card-body p-3">
            <div class="refund-table-wrap">
                <table id="refund-report-table" class="table table-sm table-hover table-striped align-middle mb-0 refund-report-table"
                    data-url="{{ route('reports.refund.data', $filterQuery) }}">
                    <caption class="visually-hidden">Senarai permohonan pemulangan bayaran bagi {{ $agencyLabel }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Bil.</th>
                            <th scope="col">No. Rujukan<br>Pemulangan Bayaran</th>
                            <th scope="col">Tarikh<br>Permohonan</th>
                            <th scope="col">Nama Syarikat<br>/ Pemohon</th>
                            <th scope="col">No. Rujukan Tender<br>/ Sebut Harga</th>
                            <th scope="col">No. Rujukan<br>Pembelian</th>
                            <th scope="col">No.<br>Transaksi</th>
                            <th scope="col">No. Resit Bayaran<br>Asal</th>
                            <th scope="col" class="text-end">Amaun Bayaran Asal<br>(RM)</th>
                            <th scope="col" class="text-end">Amaun Pemulangan Bayaran<br>(RM)</th>
                            <th scope="col">Status<br>Permohonan</th>
                            <th scope="col">Tarikh<br>Keputusan</th>
                            <th scope="col">Catatan</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .refund-summary-card { border-radius: 1rem; }
        .refund-table-wrap { margin: .25rem 0; border: 1px solid #e8ecf2; border-radius: .75rem; }
        .refund-report-table {
            width: 2161px !important; min-width: 2161px; table-layout: fixed; font-size: .875rem;
            --bs-table-hover-bg: #f5f8fc; --bs-table-striped-bg: #fafbfd;
        }
        .refund-report-table thead th {
            padding: 1rem .8rem; color: #536176; background: #f4f6f9; border-bottom: 2px solid #dfe4eb;
            font-size: .72rem; font-weight: 700; letter-spacing: .035em; line-height: 1.4;
            text-transform: uppercase; vertical-align: middle; white-space: normal;
        }
        .refund-report-table tbody td { padding: .95rem .8rem; border-color: #edf0f4; line-height: 1.45; vertical-align: middle; }
        .refund-report-table td:nth-child(2), .refund-report-table td:nth-child(5),
        .refund-report-table td:nth-child(6), .refund-report-table td:nth-child(7),
        .refund-report-table td:nth-child(8), .refund-report-table td:nth-child(12) { white-space: nowrap; }
        .refund-report-table td:nth-child(9), .refund-report-table td:nth-child(10) {
            text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums;
        }
        .refund-report-table td:nth-child(10) { color: #263b5a; font-weight: 700; }
        .refund-report-table td:nth-child(4), .refund-report-table td:nth-child(5),
        .refund-report-table td:nth-child(6), .refund-report-table td:nth-child(13) { white-space: normal; overflow-wrap: anywhere; }
        .refund-report-table .font-monospace { font-size: .8rem; }
        .refund-status-badge { padding: .45rem .65rem; font-size: .72rem; font-weight: 600; white-space: normal; text-align: left; }
        .refund-status-review { color: #2456a6; background: #e9f0ff; }
        .refund-status-approved { color: #18794e; background: #e7f6ee; }
        .refund-status-rejected { color: #a52b37; background: #fcebed; }
        .refund-status-proof { color: #176b78; background: #e5f6f8; }
        .refund-status-proof-rejected { color: #875d0b; background: #fff4d6; }
        .refund-status-unknown { color: #596273; background: #edf0f3; }
        #refund-report-table_wrapper .dataTables_processing { z-index: 2; padding: .75rem 1rem; border: 1px solid #e2e7ee; border-radius: .5rem; background: #fff; box-shadow: 0 4px 16px #1b2d451a; }
        #refund-report-table_wrapper .dt-layout-row:first-child { margin: 0 0 1rem; padding: 0 .25rem; }
        #refund-report-table_wrapper .dt-layout-row:last-child {
            align-items: center; margin: 1rem 0 0; padding: 1rem .25rem 0; border-top: 1px solid #edf0f4;
        }
    </style>
@endpush

@push('scripts')
    <script>
        $(function () {
            const tableElement = $('#refund-report-table');
            const money = new Intl.NumberFormat('ms-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            tableElement.DataTable({
                processing: true,
                serverSide: true,
                searching: false,
                lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                pageLength: 25,
                autoWidth: false,
                scrollX: true,
                scrollCollapse: true,
                order: [[2, 'desc']],
                layout: {
                    topStart: 'pageLength',
                    topEnd: null,
                    bottomStart: 'info',
                    bottomEnd: 'paging'
                },
                ajax: {
                    url: tableElement.data('url'),
                    dataSrc: function (response) {
                        const summary = response.summary || {};
                        $('[data-refund-summary="total"]').text(Number(summary.total || 0).toLocaleString('ms-MY'));
                        $('[data-refund-summary="in_review"]').text(Number(summary.in_review || 0).toLocaleString('ms-MY'));
                        $('[data-refund-summary="approved"]').text(Number(summary.approved || 0).toLocaleString('ms-MY'));
                        $('[data-refund-summary="rejected"]').text(Number(summary.rejected || 0).toLocaleString('ms-MY'));
                        $('[data-refund-summary="requested_amount"]').text(money.format(Number(summary.requested_amount || 0)));
                        $('[data-refund-summary="approved_amount"]').text(money.format(Number(summary.approved_amount || 0)));

                        return response.data || [];
                    }
                },
                columns: [
                    { data: 'row_number', width: '56px', orderable: false, searchable: false, className: 'text-muted text-center' },
                    { data: 'refund_reference', name: 'r.number', width: '160px', className: 'font-monospace fw-semibold' },
                    { data: 'application_date', name: 'r.created_at', width: '130px', className: 'text-nowrap' },
                    { data: 'company_applicant', width: '220px', orderable: false, searchable: false },
                    { data: 'official_tender_references', width: '200px', orderable: false, searchable: false, className: 'font-monospace small', defaultContent: '—' },
                    { data: 'purchase_references', width: '160px', orderable: false, searchable: false, className: 'font-monospace small', defaultContent: '—' },
                    { data: 'transaction_number', name: 'tx.number', width: '145px', className: 'font-monospace small' },
                    { data: 'receipt_number', width: '160px', orderable: false, searchable: false, className: 'font-monospace small' },
                    { data: 'original_amount', name: 'tx.amount', width: '150px', className: 'text-end', render: value => value === null || value === '' ? '—' : money.format(Number(value)) },
                    { data: 'refund_amount', name: 'r.amount', width: '165px', className: 'text-end fw-semibold', render: value => value === null || value === '' ? '—' : money.format(Number(value)) },
                    { data: 'status', name: 'r.status', width: '190px' },
                    { data: 'decision_date', name: 'r.updated_at', width: '125px', className: 'text-nowrap' },
                    { data: 'remarks', width: '300px', orderable: false, searchable: false, defaultContent: '—' }
                ],
                language: {
                    emptyTable: 'Tiada permohonan pemulangan bayaran untuk tapisan ini.',
                    info: 'Paparan _START_ hingga _END_ daripada _TOTAL_ rekod',
                    infoEmpty: 'Paparan 0 hingga 0 daripada 0 rekod',
                    infoFiltered: '(ditapis daripada _MAX_ rekod)',
                    lengthMenu: 'Papar _MENU_ rekod',
                    loadingRecords: 'Memuatkan...',
                    processing: 'Sedang diproses...',
                    zeroRecords: 'Tiada rekod sepadan.',
                    paginate: { first: 'Pertama', previous: 'Sebelum', next: 'Seterusnya', last: 'Akhir' }
                }
            });

        });
    </script>
@endpush
