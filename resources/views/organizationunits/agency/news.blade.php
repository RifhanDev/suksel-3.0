@extends('layouts.v3.master')

@push('styles')
	<style>
		/* Title and summary cells come from the controller as h4 and p */
		.DT-news td h4 {
			margin: 0 0 4px;
			font-size: 0.9rem;
			font-weight: 700;
			color: #1e293b;
		}

		.DT-news td p {
			margin: 0;
			font-size: 0.82rem;
			color: #64748b;
		}

		.DT-news td .btn-xs {
			padding: 0.25rem 0.75rem;
			font-size: 0.8rem;
			border-radius: 8px;
			white-space: nowrap;
		}
	</style>
@endpush

@section('content')
	@include('organizationunits.agency._header', ['activeTab' => 'news'])

	<div class="content-card mb-4">
		<div class="content-card-header">
			<h3 class="content-card-title d-flex align-items-center gap-2 mb-0">
				<div class="d-flex align-items-center justify-content-center bg-danger bg-opacity-10 text-danger rounded-2" style="width: 36px; height: 36px;">
					<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
						stroke-linecap="round" stroke-linejoin="round">
						<path d="M16 6h3a1 1 0 0 1 1 1v11a2 2 0 0 1-4 0v-13a1 1 0 0 0-1-1h-10a1 1 0 0 0-1 1v12a3 3 0 0 0 3 3h11"></path>
						<path d="M8 8h4"></path>
						<path d="M8 12h4"></path>
						<path d="M8 16h4"></path>
					</svg>
				</div>
				Berita
			</h3>
		</div>

		<div class="card-body p-2">
			<div class="table-responsive">
				<table class="DT-news table table-modern w-100 mb-0" data-path="/agency/{{ $organizationunit->id }}/news">
					<thead>
						<tr>
							<th width="130px">Tarikh</th>
							<th>Berita</th>
							<th width="130px" class="text-center">Tindakan</th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
	</div>
@endsection

@section('scripts')
	<script type="text/javascript">
		$('.DT-news').each(function() {
			var target = $(this);
			var path = target.data('path');
			var DT = target.DataTable({
				ajax: path,
				columns: [{
						data: 'created_at',
						name: 'created_at',
						className: 'text-nowrap'
					},
					{
						data: 'title',
						name: 'title'
					},
					{
						data: 'actions',
						name: 'actions',
						className: 'text-center'
					}
				],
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
	</script>
@endsection
