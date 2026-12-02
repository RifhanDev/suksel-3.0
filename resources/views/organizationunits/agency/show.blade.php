@extends('layouts.v3.master')

@php
	// Dikira sekali dan digunakan semula oleh pengepala jadual dan konfigurasi
	// kolum DataTable di bawah — kedua-duanya mesti sepadan susunannya.
	$isInternal = Auth::check() && App\Tender::canViewInternal($organizationunit->id);
	$canUpdate  = Auth::check() && App\Tender::canShowUpdate($organizationunit->id);
@endphp

@push('styles')
	<style>
		.agency-stat {
			display: flex;
			align-items: center;
			gap: 14px;
			height: 100%;
			padding: 1rem 1.25rem;
			background: #fff;
			border: 1px solid #e2e8f0;
			border-radius: 12px;
			color: inherit;
			text-decoration: none;
			transition: border-color 0.15s, box-shadow 0.15s;
		}

		.agency-stat:hover {
			border-color: #cbd5e1;
			box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
		}

		.agency-stat.active {
			border-color: #c41e3a;
			box-shadow: 0 0 0 3px rgba(196, 30, 58, 0.08);
		}

		.agency-stat-icon {
			width: 40px;
			height: 40px;
			border-radius: 10px;
			display: flex;
			align-items: center;
			justify-content: center;
			flex-shrink: 0;
			background: #fff1f2;
			color: #c41e3a;
			border: 1px solid #ffe4e6;
		}

		.agency-stat-value {
			font-size: 1.5rem;
			font-weight: 700;
			line-height: 1.1;
			color: #1e293b;
		}

		.agency-stat-label {
			font-size: 0.8rem;
			color: #64748b;
		}

		/* Eight columns: let long headers wrap so the table fits a laptop screen */
		.DT-show.table-modern thead th {
			white-space: normal;
		}
	</style>
@endpush

@push('scripts')
	<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
@endpush

@push('modals')
	@include('partials._pilih_peringkat_modal')
@endpush

@section('content')
	@include('organizationunits.agency._header', ['activeTab' => 'tenders'])

	@if ($canUpdate)
		@php
			// Clicking a card filters the list; clicking the active card again clears it
			$stats = [
				1 => [$count_1, 'Tender / sebut harga belum disiarkan', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/>'],
				2 => [$count_2, 'Belum diumumkan carta tender', '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>'],
				3 => [$count_3, 'Belum diumumkan penender berjaya', '<path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M17 5h2a2 2 0 0 1 0 4h-2"/><path d="M7 5H5a2 2 0 0 0 0 4h2"/>'],
			];
		@endphp
		<div class="row g-3 mb-4">
			@foreach ($stats as $state => [$count, $label, $icon])
				@php $isActive = Request::get('state') == $state; @endphp
				<div class="col-md-4">
					<a href="{{ $isActive ? action('OrganizationUnitsController@agency', $organizationunit->id) : action('OrganizationUnitsController@agency', [$organizationunit->id, 'state' => $state]) }}"
						class="agency-stat {{ $isActive ? 'active' : '' }}" title="{{ $isActive ? 'Papar semua' : 'Tapis senarai' }}">
						<div class="agency-stat-icon">
							<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
								stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $icon !!}</svg>
						</div>
						<div>
							<div class="agency-stat-value">{{ $count }}</div>
							<div class="agency-stat-label">{{ $label }}</div>
						</div>
					</a>
				</div>
			@endforeach
		</div>
	@endif

	@include('tenders.partials._pending_exceptions')

	<div class="card border shadow-sm mb-2 rounded-3">
		<div class="card-body p-3">
			<div class="row g-2 align-items-end">
				<div class="col-12 col-lg-2">
					<label for="filter_no_tender" class="form-label small fw-bold text-secondary text-uppercase mb-1">No. Tender/Sebut Harga</label>
					<input type="text" id="filter_no_tender" class="form-control form-control-sm" placeholder="Cth: JPS/01">
				</div>

				<div class="col-12 col-lg-4">
					<label for="filter_tajuk" class="form-label small fw-bold text-secondary text-uppercase mb-1">Tajuk Perolehan</label>
					<input type="text" id="filter_tajuk" class="form-control form-control-sm" placeholder="Cari tajuk projek...">
				</div>

				<div class="col-6 col-lg-2">
					<label for="filter_jenis" class="form-label small fw-bold text-secondary text-uppercase mb-1">Jenis</label>
					<select id="filter_jenis" class="form-select form-select-sm">
						<option value="">Semua</option>
						<option value="tenders" @selected(Request::get('type') == 'tenders')>Tender</option>
						<option value="quotations" @selected(Request::get('type') == 'quotations')>Sebut Harga</option>
					</select>
				</div>

				<div class="col-6 col-lg-2">
					<label for="filter_tarikh" class="form-label small fw-bold text-secondary text-uppercase mb-1">Tarikh</label>
					<input type="text" id="filter_tarikh" class="form-control form-control-sm datepicker" placeholder="dd/mm/yyyy">
				</div>

				<div class="col-12 col-lg-2">
					<div class="d-flex gap-2">
						<button type="button" id="btn_reset_filter" class="btn btn-md btn-light border w-100">Reset</button>
						<button type="button" id="btn_apply_filter" class="btn btn-md btn-selangor fw-medium w-100">Tapis</button>
					</div>
				</div>
			</div>
		</div>
	</div>

	<div class="content-card mb-4">
		<div class="content-card-header">
			<h3 class="content-card-title d-flex align-items-center gap-2 mb-0">
				<div class="d-flex align-items-center justify-content-center bg-danger bg-opacity-10 text-danger rounded-2" style="width: 36px; height: 36px;">
					<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
						stroke-linecap="round" stroke-linejoin="round">
						<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
						<polyline points="14 2 14 8 20 8"></polyline>
						<line x1="16" y1="13" x2="8" y2="13"></line>
						<line x1="16" y1="17" x2="8" y2="17"></line>
						<polyline points="10 9 9 9 8 9"></polyline>
					</svg>
				</div>
				Maklumat Tender
			</h3>
		</div>

		<div class="card-body p-2">
			<div class="table-responsive">
				<table class="DT-show table table-modern w-100 mb-0" data-path="{{ $path }}">
					<thead>
						<tr>
							<th style="min-width: 260px;">No / Tajuk</th>
							<th width="140px">Kod Bidang</th>
							<th width="100px">Tarikh Jual</th>
							<th width="100px">Tarikh Tutup</th>
							<th width="110px">Harga Dokumen</th>
							@if ($isInternal)
								<th width="120px">Status</th>
								<th width="120px">Tindakan</th>
							@endif
							@if ($canUpdate)
								<th width="80px">Jadual</th>
							@endif
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
	</div>
@endsection

@section('scripts')
	<script>
		var isInternal = {!! json_encode($isInternal) !!};
		var canUpdate  = {!! json_encode($canUpdate) !!};

		$('.DT-show').each(function() {
			var target = $(this);
			var path = target.data('path');

			// Susunan mesti sepadan dengan <th> dalam jadual di atas.
			var columns = [
				{ data: 'name', name: 'name' },
				{ data: 'codes', name: 'codes' },
				{ data: 'document_start_date', name: 'document_start_date' },
				{ data: 'submission_datetime', name: 'submission_datetime' },
				{ data: 'price', name: 'price' }
			];

			if (isInternal) {
				columns.push({ data: 'status', name: 'status' });
				columns.push({ data: 'actions', name: 'actions', orderable: false, searchable: false });
			}

			if (canUpdate) {
				columns.push({ data: 'report', name: 'report', orderable: false, searchable: false });
			}

			window.agencyTendersDT = target.DataTable({
				ajax: {
					url: path,
					data: function (d) {
						d.filter_no_tender = $('#filter_no_tender').val();
						d.filter_tajuk = $('#filter_tajuk').val();
						d.filter_tarikh = $('#filter_tarikh').val();
						d.type = $('#filter_jenis').val();
					}
				},
				columns: columns,
				serverSide: true,
				stateSave: true,
				pageLength: 25,
				language: {
					sEmptyTable: "Tiada data",
					sInfo: "Paparan dari _START_ hingga _END_ dari _TOTAL_ rekod",
					sInfoEmpty: "Paparan 0 hingga 0 dari 0 rekod",
					sInfoFiltered: "(Ditapis dari jumlah _MAX_ rekod)",
					sInfoPostFix: "",
					sInfoThousands: ",",
					sLengthMenu: "Papar _MENU_ rekod",
					sLoadingRecords: "Diproses...",
					sProcessing: "Sedang diproses...",
					sSearch: "Carian:",
					sZeroRecords: "Tiada padanan rekod yang dijumpai.",
					oPaginate: {
						sFirst: "Pertama",
						sPrevious: "Sebelum",
						sNext: "Kemudian",
						sLast: "Akhir"
					},
					oAria: {
						sSortAscending: ": diaktifkan kepada susunan lajur menaik",
						sSortDescending: ": diaktifkan kepada susunan lajur menurun"
					}
				},
				aaSorting: []
			});
		});

		$('.datepicker').datepicker({
			format: 'dd/mm/yyyy',
			autoclose: true,
			todayHighlight: true,
			clearBtn: true
		});

		function reloadAgencyTenders() {
			if (window.agencyTendersDT) {
				window.agencyTendersDT.ajax.reload(null, true);
			}
		}

		$('#btn_apply_filter').on('click', reloadAgencyTenders);
		$('#filter_jenis').on('change', reloadAgencyTenders);

		$('#btn_reset_filter').on('click', function () {
			$('#filter_no_tender, #filter_tajuk, #filter_tarikh').val('');
			$('#filter_jenis').val('');
			$('#filter_tarikh').datepicker('clearDates');
			reloadAgencyTenders();
		});

		$('#filter_no_tender, #filter_tajuk').on('keydown', function (event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				reloadAgencyTenders();
			}
		});
	</script>
	@include('partials._pilih_peringkat_script')
@endsection
