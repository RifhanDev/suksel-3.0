<html>
	<tr>
		<th style="border: 1px solid #000; background: #f3f3f3;">Bil.</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">No. Syarikat</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Nama Syarikat</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Kod Bidang (MOF &amp; CIDB)</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Alamat</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Nama Pegawai</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Emel</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Telefon</th>
		<th style="border: 1px solid #000; background: #f3f3f3;">Status</th>
	</tr>

	<?php $count = 1; ?>
	@foreach($vendors as $vendor)
		@php
			$matchedVendorCodes = $vendor->vendorCodes;
			$mofLabels = $matchedVendorCodes
				->filter(fn ($vendorCode) => $vendorCode->code_type === 'mof' && in_array((int) $vendorCode->code_id, $selectedMofCodeIds, true))
				->map(fn ($vendorCode) => $vendorCode->code?->code)
				->filter()
				->unique()
				->values();
			$cidbGradeLabels = $matchedVendorCodes
				->filter(fn ($vendorCode) => $vendorCode->code_type === 'cidb-g' && in_array((int) $vendorCode->code_id, $selectedCidbGradeIds, true))
				->map(fn ($vendorCode) => $vendorCode->code?->code)
				->filter()
				->unique()
				->values();
			$cidbLabels = $matchedVendorCodes
				->filter(fn ($vendorCode) => in_array($vendorCode->code_type, ['cidb-c', 'cidb'], true) && in_array((int) $vendorCode->code_id, $selectedCidbCodeIds, true))
				->map(fn ($vendorCode) => $vendorCode->code?->code ?: $vendorCode->code?->label)
				->filter()
				->unique()
				->values();
		@endphp
		<tr>
			<td style="border: 1px solid #000;">{{ $count }}</td>
			<td style="border: 1px solid #000;">{{ $vendor->registration }}</td>
			<td style="border: 1px solid #000;">{{ $vendor->name }}</td>
			<td style="border: 1px solid #000;">
				@if($mofLabels->isNotEmpty())<div><strong>MOF:</strong> {{ $mofLabels->join(', ') }}</div>@endif
				@if($cidbGradeLabels->isNotEmpty())<div><strong>CIDB Gred:</strong> {{ $cidbGradeLabels->join(', ') }}</div>@endif
				@if($cidbLabels->isNotEmpty())<div><strong>CIDB:</strong> {{ $cidbLabels->join(', ') }}</div>@endif
				@if($mofLabels->isEmpty() && $cidbGradeLabels->isEmpty() && $cidbLabels->isEmpty())—@endif
			</td>
			<td style="border: 1px solid #000;">{{ $vendor->address }}</td>
			<td style="border: 1px solid #000;">{{ $vendor->user ? $vendor->user->name : '' }}</td>
			<td style="border: 1px solid #000;">{{ $vendor->user ? $vendor->user->email : '' }}</td>
			<td style="border: 1px solid #000;">{{ $vendor->tel }}</td>
			<td style="border: 1px solid #000;">{{ $vendor->status }}</td>
		</tr>
	<?php $count++; ?>
	@endforeach
</html>
