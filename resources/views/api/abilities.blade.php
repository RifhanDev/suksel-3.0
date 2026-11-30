@extends('layouts.v3.master')

@section('styles')
	<link href="{{ asset('css/components/form-components.css') }}" rel="stylesheet">
@endsection

@section('content')
	<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center mb-4">
		<div class="mb-3 mb-lg-0">
			<h3 class="fw-bold text-dark m-0">Kemaskini Kebenaran API</h3>
			<p class="text-muted small m-0">Pilih hanya skop yang telah diluluskan untuk klien ini.</p>
		</div>
	</div>

	<div class="content-card">
		<div class="p-4 border-bottom">
			<div><strong>Klien:</strong> {{ $client->name }}</div>
			<div><strong>Agensi:</strong> {{ $client->agency?->name ?? 'Tiada agensi' }}</div>
		</div>

		<form action="{{ route('apitoken.abilities.update', $client) }}" method="POST">
			@csrf
			<div class="p-4">
				@if ($errors->any())
					<div class="alert alert-danger" role="alert">
						<ul class="mb-0">
							@foreach ($errors->all() as $error)
								<li>{{ $error }}</li>
							@endforeach
						</ul>
					</div>
				@endif

				<fieldset>
					<legend class="form-label fw-medium small">Kebenaran API</legend>
					@php($selectedAbilities = old('abilities', $abilities))
					@foreach ([
						'blacklist:read' => 'Maklumat senarai hitam',
						'tender:read' => 'Maklumat tender',
						'transaction:read' => 'Maklumat transaksi',
						'vendor:read' => 'Maklumat pembekal',
						'prestasi:read' => 'Maklumat prestasi petender',
						'tender_winner:read' => 'Maklumat pemenang tender',
				] as $ability => $label)
						<div class="form-check mb-2">
							<input class="form-check-input" type="checkbox" name="abilities[]"
								value="{{ $ability }}" id="ability_{{ str_replace(':', '_', $ability) }}"
								@checked(in_array($ability, $selectedAbilities, true))>
							<label class="form-check-label" for="ability_{{ str_replace(':', '_', $ability) }}">{{ $label }}</label>
						</div>
					@endforeach
				</fieldset>

				<div class="alert alert-warning mt-4 mb-0" role="alert">
					Menyimpan kebenaran akan membatalkan token lama dan menjana token baharu. Integrasi perlu dikemaskini menggunakan token baharu.
				</div>
			</div>

			<div class="d-flex justify-content-between align-items-center p-4 border-top bg-light">
				<a href="{{ route('apitoken.index') }}" class="btn-form btn-form-secondary">Batal</a>
				<button type="submit" class="btn-form btn-form-primary">Simpan &amp; Jana Token Baharu</button>
			</div>
		</form>
	</div>
@endsection
