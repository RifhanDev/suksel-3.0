<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <title>Maklumat Lawatan Tapak - {{ $tender->displayNoTender() }}</title>
    <style>
        @page { margin: 22px 24px 28px; }
        body { color: #1e293b; font: 10px DejaVu Sans, sans-serif; }
        h1 { margin: 0 0 4px; font-size: 16px; color: #0f172a; }
        h2 { margin: 18px 0 8px; font-size: 12px; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; }
        .muted { color: #64748b; }
        .header { border-bottom: 2px solid #b32032; margin-bottom: 12px; padding-bottom: 8px; }
        .meta { line-height: 1.55; }
        .tender-box { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .tender-box td { border: 1px solid #e2e8f0; padding: 6px 8px; vertical-align: top; }
        .tender-box .label { width: 22%; background: #f8fafc; font-weight: 700; color: #475569; }
        .visit-card { border: 1px solid #e2e8f0; border-radius: 4px; margin: 10px 0 14px; overflow: hidden; page-break-inside: avoid; }
        .visit-head { background: #f8fafc; padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
        .visit-title { font-size: 11px; font-weight: 700; color: #0f172a; }
        .visit-sub { color: #64748b; margin-top: 2px; }
        .visit-body { padding: 8px 10px; }
        .visit-grid { width: 100%; border-collapse: collapse; }
        .visit-grid td { padding: 3px 0; vertical-align: top; }
        .visit-grid .k { width: 28%; color: #64748b; font-weight: 600; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 8px; font-weight: 700; }
        .badge-yes { background: #dcfce7; color: #166534; }
        .badge-no { background: #f1f5f9; color: #475569; }
        table.rows { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 8px; }
        .rows th, .rows td { border: 1px solid #cbd5e1; padding: 5px 4px; vertical-align: top; overflow-wrap: anywhere; }
        .rows th { background: #edf1f5; font-size: 8px; text-align: left; text-transform: uppercase; color: #475569; }
        .rows td { font-size: 9px; }
        .center { text-align: center; }
        .hadir { color: #166534; font-weight: 700; }
        .tidak { color: #94a3b8; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .footer { position: fixed; bottom: -8px; left: 0; right: 0; color: #94a3b8; font-size: 8px; }
        .summary { margin-top: 4px; font-size: 9px; color: #334155; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Maklumat Lawatan Tapak &amp; Wakil</h1>
        <div class="meta muted">Sistem Perolehan Selangor</div>
        <div class="meta muted">Tarikh dijana: {{ $generatedAt->format('d/m/Y H:i') }}</div>
    </div>

    <table class="tender-box">
        <tr>
            <td class="label">No. Tender</td>
            <td>{{ $tender->displayNoTender() }}</td>
        </tr>
        <tr>
            <td class="label">Tajuk</td>
            <td>{{ $tender->name }}</td>
        </tr>
        <tr>
            <td class="label">Agensi</td>
            <td>{{ $tender->tenderer?->name ?? '—' }}</td>
        </tr>
        <tr>
            <td class="label">Jenis</td>
            <td>{{ \App\Tender::$types[$tender->type] ?? 'Tender' }}</td>
        </tr>
    </table>

    @foreach ($visitTabs as $i => $tab)
        @php
            $visit = $tab['visit'];
            $when = \Carbon\Carbon::parse($visit->datetime)->locale('ms');
        @endphp
        <div class="visit-card">
            <div class="visit-head">
                <div class="visit-title">{{ $tab['label'] }}</div>
                <div class="visit-sub">
                    {{ $when->translatedFormat('l, j F Y') }} · {{ $when->translatedFormat('g:i a') }}
                    ·
                    @if ($visit->required)
                        <span class="badge badge-yes">Wajib hadir</span>
                    @else
                        <span class="badge badge-no">Tidak wajib hadir</span>
                    @endif
                </div>
            </div>
            <div class="visit-body">
                <table class="visit-grid">
                    <tr>
                        <td class="k">Alamat lawatan</td>
                        <td>{!! $visit->address ? nl2br(e($visit->address)) : '—' !!}</td>
                    </tr>
                    <tr>
                        <td class="k">Tempat berkumpul</td>
                        <td>{{ $visit->meetpoint ?: '—' }}</td>
                    </tr>
                </table>

                <div class="summary">
                    Jumlah syarikat: <strong>{{ $tab['total'] }}</strong>
                    &nbsp;|&nbsp;
                    Hadir: <strong>{{ $tab['attended'] }}</strong>
                </div>

                <table class="rows">
                    <thead>
                        <tr>
                            <th style="width: 5%;">Bil.</th>
                            <th style="width: 14%;">No. ROC</th>
                            <th style="width: 28%;">Syarikat</th>
                            <th style="width: 16%;">No. IC Wakil</th>
                            <th style="width: 27%;">Nama Wakil</th>
                            <th style="width: 10%;" class="center">Hadir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tab['rows'] as $row)
                            <tr>
                                <td class="center">{{ $loop->iteration }}</td>
                                <td>{{ $row['vendor']->registration ?? '—' }}</td>
                                <td>{{ $row['vendor']->name ?? '—' }}</td>
                                <td>{{ $row['rep']?->ic_no ?: '—' }}</td>
                                <td>{{ $row['rep']?->name ?: '—' }}</td>
                                <td class="center {{ $row['attended'] ? 'hadir' : 'tidak' }}">
                                    {{ $row['attended'] ? 'Ya' : 'Tidak' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="center muted">Tiada rekod syarikat / wakil untuk lawatan ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <div class="footer">
        Dicetak dari Pengesahan Lawatan Tapak Urusetia · {{ $tender->displayNoTender() }}
    </div>
</body>
</html>
