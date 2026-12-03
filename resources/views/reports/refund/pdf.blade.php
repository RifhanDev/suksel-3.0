<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pemulangan Bayaran - Pejabat SUK Selangor</title>
    <style>
        @page { margin: 18px 20px 24px; }
        body { color: #202124; font: 8px DejaVu Sans, sans-serif; }
        h1 { margin: 0 0 4px; font-size: 16px; }
        .muted { color: #5f6368; }
        .header { border-bottom: 2px solid #b32032; margin-bottom: 10px; padding-bottom: 8px; }
        .meta { line-height: 1.5; }
        .summary { width: 100%; border-collapse: collapse; margin: 8px 0 12px; }
        .summary td { border: 1px solid #d7d9dc; padding: 5px; width: 16.6%; vertical-align: top; }
        .summary strong { display: block; margin-top: 3px; font-size: 10px; }
        table.rows { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .rows th, .rows td { border: 1px solid #bfc3c9; padding: 4px 3px; vertical-align: top; overflow-wrap: anywhere; }
        .rows th { background: #edf1f5; font-size: 7px; text-align: left; }
        .rows td { font-size: 7px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .number { text-align: right; white-space: nowrap; }
        .footer { position: fixed; bottom: -12px; left: 0; right: 0; color: #777; font-size: 7px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Laporan Permohonan Pemulangan Bayaran</h1>
        <div class="meta">Pejabat SUK Selangor (Agensi ID 22)</div>
        <div class="meta muted">
            Tempoh permohonan:
            {{ !empty($filters['date_from']) ? \Carbon\Carbon::parse($filters['date_from'])->format('d/m/Y') : 'Semua tarikh' }}
            hingga
            {{ !empty($filters['date_to']) ? \Carbon\Carbon::parse($filters['date_to'])->format('d/m/Y') : 'Semua tarikh' }}
            @if (isset($filters['status']) && $filters['status'] !== '')
                &nbsp;|&nbsp; Status: {{ \App\Services\RefundReportQuery::statusLabel((int) $filters['status']) }}
            @else
                &nbsp;|&nbsp; Status: Semua status
            @endif
        </div>
        <div class="meta muted">Tarikh dijana: {{ $generatedAt->format('d/m/Y H:i') }}</div>
    </div>

    <table class="summary">
        <tr>
            <td>Jumlah Permohonan<strong>{{ number_format((int) $summary->total) }}</strong></td>
            <td>Dalam Semakan BPM<strong>{{ number_format((int) $summary->in_review) }}</strong></td>
            <td>Lulus BPM<strong>{{ number_format((int) $summary->approved) }}</strong></td>
            <td>Ditolak BPM<strong>{{ number_format((int) $summary->rejected) }}</strong></td>
            <td>Amaun Dimohon<strong>RM {{ number_format((float) $summary->requested_amount, 2) }}</strong></td>
            <td>Amaun Diluluskan<strong>RM {{ number_format((float) $summary->approved_amount, 2) }}</strong></td>
        </tr>
    </table>

    <table class="rows">
        <thead>
            <tr>
                <th style="width: 3%;">Bil.</th>
                <th style="width: 8%;">No. Rujukan Pemulangan Bayaran</th>
                <th style="width: 6%;">Tarikh Permohonan</th>
                <th style="width: 11%;">Nama Syarikat / Pemohon</th>
                <th style="width: 10%;">Rujukan Tender / Sebut Harga</th>
                <th style="width: 8%;">Rujukan Pembelian</th>
                <th style="width: 7%;">No. Transaksi</th>
                <th style="width: 7%;">Resit Asal</th>
                <th style="width: 7%;">Bayaran Asal (RM)</th>
                <th style="width: 7%;">Amaun Pemulangan Bayaran (RM)</th>
                <th style="width: 7%;">Status</th>
                <th style="width: 6%;">Tarikh Keputusan</th>
                <th style="width: 13%;">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $index => $row)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $row->refund_reference_display }}</td>
                    <td>{{ $row->application_date_display }}</td>
                    <td>{!! nl2br(e($row->company_applicant)) !!}</td>
                    <td>{{ $row->official_tender_references ?: '—' }}</td>
                    <td>{{ $row->purchase_references ?: '—' }}</td>
                    <td>{{ $row->transaction_number ?: '—' }}</td>
                    <td>{{ $row->receipt_number }}</td>
                    <td class="number">{{ $row->original_amount === null ? '—' : number_format((float) $row->original_amount, 2) }}</td>
                    <td class="number">{{ $row->refund_amount === null ? '—' : number_format((float) $row->refund_amount, 2) }}</td>
                    <td>{{ $row->status_label }}</td>
                    <td>{{ $row->decision_date_display }}</td>
                    <td>{!! nl2br(e($row->remarks_text)) !!}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="13" style="text-align: center;">Tiada permohonan pemulangan bayaran untuk tapisan ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Laporan Pemulangan Bayaran — Pejabat SUK Selangor</div>
</body>
</html>
