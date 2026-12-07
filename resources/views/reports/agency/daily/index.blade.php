@extends('layouts.v3.master')

@section('content')

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center mb-4">
        <div>
            <h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">Laporan Transaksi Harian Agensi</h3>
            <p class="text-muted small m-0">Jana laporan transaksi harian agensi sistem tender online.</p>
        </div>
    </div>

    <div class="content-card p-4">
        <form action="{{ action('ReportAgencyDailyController@view') }}" method="POST" target="_blank">
            @csrf

            <div class="mb-3">
                <label for="ou" class="form-label fw-semibold">Agensi <span class="text-danger">*</span></label>
                @if ($canChooseAgency ?? false)
                    <select name="ou" id="ou" class="form-select" required>
                        <option value="">Pilihan agensi...</option>
                        @foreach ($select_ou as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="hidden" name="ou" value="{{ optional($lockedOu)->id }}">
                    <input type="text" id="ou" class="form-control" value="{{ optional($lockedOu)->name }}" readonly>
                @endif
            </div>

            <div class="mb-3">
                <label for="date" class="form-label fw-semibold">Tarikh <span class="text-danger">*</span></label>
                <input type="text" name="date" id="date" class="form-control" required>
            </div>

            <div class="mb-3">
                <label for="method" class="form-label fw-semibold">Kaedah Pembayaran</label>
                <select name="method" id="method" class="form-select">
                    <option value="">Pilihan kaedah pembayaran...</option>
                    @foreach (App\Gateway::$methods as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-4">
                <label for="time" class="form-label fw-semibold">Waktu Akhir</label>
                <input type="text" name="time" id="time" class="form-control">
            </div>

            <div>
                <button type="submit" class="btn-form btn-form-primary">Jana Laporan</button>
            </div>
        </form>
    </div>

@endsection

@section('scripts')
    <script type="text/javascript">
        $(document).ready(function() {
            $('input[name=date]').datepicker({
                format: 'yyyy-mm-dd',
                maxDate: new Date()
            });
        });
    </script>
@endsection
