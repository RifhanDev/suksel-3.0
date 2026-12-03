@extends('layouts.report')
@section('content')

	<h4 class="tender-title">
	  	Senarai Syarikat Mengikut Daerah
	  	<span class="label label-success pull-right">{{ $district == 'all' ? 'Semua' : App\Vendor::$districts[$district] }}</span>
	  	<a href="{{ action('ReportVendorDistrictController@excel', ['district' => $district]) }}" target="_blank" class="pull-right print hidden-print"><i class="fa fa-file-excel-o"></i> Excel</a>
	  	<a href="javascript:window.print()" class="pull-right print hidden-print"><i class="fa fa-print"></i> Cetak</a>
	</h4>

	<form action="{{ action('ReportVendorDistrictController@view') }}" method="GET" class="form-inline mb-3 hidden-print">
		<input type="hidden" name="district" value="{{ $district }}">
		<label for="per_page" class="mr-2">Papar</label>
		<select name="per_page" id="per_page" class="form-control" onchange="this.form.submit()">
			@foreach ($perPageOptions as $option)
				<option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>{{ $option }}</option>
			@endforeach
		</select>
		<span class="ml-2">syarikat setiap halaman</span>
	</form>

	<table class="table table-bordered">
		<thead class="bg-blue-selangor">
			<tr>
				<th>Bil.</th>
				<th>No. Syarikat</th>
				<th>Nama Syarikat</th>
				<th>Alamat</th>
				<th>Nama Pegawai</th>
				<th>Emel</th>
				<th>Telefon</th>
				<th>Tarikh Mendaftar</th>
				<th>Tarikh Tamat Langganan</th>
				<th>Status</th>
			</tr>
		</thead>
		<tbody>
			<?php $count = $vendors->firstItem() ?? 1; ?>
			@forelse($vendors as $vendor)
				<tr>
					<td>{{ $count }}</td>
					<td>{{ $vendor->registration }}</td>
					<td>{{ $vendor->name }}</td>
					<td>{{ $vendor->address }}</td>
					<td>{!! $vendor->user ? $vendor->user->name : '<span class="glyphicon glyphicon-remove"></span>' !!}</td>
					<td>{!! $vendor->user ? $vendor->user->email : '<span class="glyphicon glyphicon-remove"></span>' !!}</td>
					<td>{{ $vendor->tel }}</td>
					<td>{{ Carbon\Carbon::parse($vendor->created_at)->format('d/m/Y') }}</td>
					<td>
						{!! $vendor->expiry_date ? Carbon\Carbon::parse($vendor->expiry_date)->format('d/m/Y') : '<span class="glyphicon glyphicon-remove"></span>' !!}
					</td>
					<td>{{ $vendor->status }}</td>
				</tr>
				<?php $count++; ?>
			@empty
				<tr>
					<td colspan="7">Tiada maklumat syarikat.</td>
				</tr>
			@endforelse
		</tbody>
	</table>

	<?php echo $vendors->appends(array('district' => $district, 'per_page' => $perPage))->links(); ?>

@endsection
