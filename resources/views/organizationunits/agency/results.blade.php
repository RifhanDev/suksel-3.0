@extends('layouts.v3.master')

@php
	$canUpdate = Auth::check() && App\Tender::canShowUpdate($organizationunit->id);
@endphp

@section('content')
	@include('organizationunits.agency._header', ['activeTab' => 'results'])

	<div class="content-card mb-4">
		<div class="content-card-header flex-wrap gap-3">
			<h3 class="content-card-title d-flex align-items-center gap-2 mb-0">
				<div class="d-flex align-items-center justify-content-center bg-danger bg-opacity-10 text-danger rounded-2" style="width: 36px; height: 36px;">
					<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
						stroke-linecap="round" stroke-linejoin="round">
						<path d="M8 21h8"></path>
						<path d="M12 17v4"></path>
						<path d="M7 4h10v5a5 5 0 0 1-10 0z"></path>
						<path d="M17 5h2a2 2 0 0 1 0 4h-2"></path>
						<path d="M7 5H5a2 2 0 0 0 0 4h2"></path>
					</svg>
				</div>
				Penender Berjaya
			</h3>

			<select class="form-select form-select-sm w-auto flex-shrink-0" style="min-width: 150px;" aria-label="Jenis" onchange="window.location.href = this.value">
				<option value="{{ action('OrganizationUnitsController@agencyResults', $organizationunit->id) }}">Semua jenis</option>
				<option value="{{ action('OrganizationUnitsController@agencyResults', [$organizationunit->id, 'type' => 'tenders']) }}" @selected(Request::get('type') == 'tenders')>Tender</option>
				<option value="{{ action('OrganizationUnitsController@agencyResults', [$organizationunit->id, 'type' => 'quotations']) }}" @selected(Request::get('type') == 'quotations')>Sebut Harga</option>
			</select>
		</div>

		<div class="card-body p-2">
			<div class="table-responsive">
				<table class="DT-agency table table-modern w-100 mb-0">
					<thead>
						<tr>
							<th style="min-width: 260px;">No / Tajuk</th>
							<th width="130px">Tarikh Tutup</th>
							@if ($canUpdate)
								<th width="260px" class="text-center">Tindakan</th>
							@endif
						</tr>
					</thead>
					<tbody>
						@foreach ($tenders as $tender)
							<tr>
								<td>
									<small><strong>
										@if (Auth::check() && !Auth::user()->hasRole('Vendor') && $tender->invitation)
											<i class="ti ti-lock"></i>
										@endif
										{{ $tender->ref_number }}
									</strong></small>
									<br>
									<a href="{{ action('TendersController@show', $tender->id) }}" class="table-tender-title">{{ $tender->name }}</a>
								</td>
								<td class="text-nowrap">{{ \Carbon\Carbon::parse($tender->submission_datetime)->format('j M Y') }}</td>
								@if ($canUpdate)
									<td>
										<div class="d-flex gap-1 justify-content-center flex-nowrap">
											@if (empty($tender->approver_id))
												<a class="btn btn-sm btn-warning rounded-8 px-3 text-nowrap" href="{{ route('tenders.edit', $tender->id) }}">Kemaskini</a>
											@endif
											<a class="btn btn-sm btn-primary rounded-8 px-3 text-nowrap" href="{{ route('tenders.show', $tender->id) }}">Papar</a>
											@if ($tender->canCancel() && $tender->publish_winner)
												<a class="btn btn-sm btn-danger rounded-8 px-3 text-nowrap" href="{{ route('tenders.publishWinner', $tender->id) }}">Batal Siar</a>
											@else
												<a class="btn btn-sm btn-success rounded-8 px-3 text-nowrap" href="{{ route('tenders.publishWinner', $tender->id) }}">Umum</a>
											@endif
										</div>
									</td>
								@endif
							</tr>
						@endforeach
					</tbody>
				</table>
			</div>
		</div>
	</div>
@endsection

@section('scripts')
	<script>
		$('.DT-agency').DataTable({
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
	</script>
@endsection
