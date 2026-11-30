@extends('layouts.v3.master')

@section('styles')
	<link href="{{ asset('css/components/form-components.css') }}" rel="stylesheet">
@endsection

@section('content')
	<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center mb-4">
		<div class="mb-3 mb-lg-0">
			<h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">Klien &amp; Token Baharu</h3>
			<p class="text-muted small m-0">Token Sanctum dijana automatik selepas simpan, dan boleh dilihat semula dalam senarai.</p>
		</div>
	</div>

	<form action="{{ route('apitoken.store') }}" method="POST">
		@csrf

		<div class="content-card">
			<div class="bg-light px-4 py-3 border-bottom d-flex align-items-center gap-2">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none"
					stroke="var(--sg-red)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
					<path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
				</svg>
				<span class="fw-bold text-dark text-uppercase small">Maklumat Klien</span>
			</div>

			<div class="p-4">
				<div class="row g-3">
					<div class="col-12">
						<label for="name" class="form-label fw-medium small">
							Nama Klien <span class="text-danger">*</span>
						</label>
						<input type="text" name="name" id="name" class="form-control" required
							placeholder="cth. AUFA, MBSA, Client A"
							value="{{ old('name') }}">
						<div class="form-text">Nama mesti unik. Klien A dan Klien B tidak boleh berkongsi token.</div>
					</div>

					<div class="col-12">
						<label for="organization_unit_id" class="form-label fw-medium small">Agensi</label>
						<select name="organization_unit_id" id="organization_unit_id" class="form-select">
							<option value="">— Tiada —</option>
							@foreach ($agencies as $agency)
								<option value="{{ $agency->id }}" @selected(old('organization_unit_id') == $agency->id)>
									{{ $agency->name }}
								</option>
							@endforeach
						</select>
					</div>

					<div class="col-12">
						<fieldset>
							<legend class="form-label fw-medium small">Kebenaran API</legend>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="abilities[]" value="blacklist:read" id="ability_blacklist" @checked(in_array('blacklist:read', old('abilities', ['blacklist:read']), true))>
								<label class="form-check-label" for="ability_blacklist">Maklumat senarai hitam</label>
							</div>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="abilities[]" value="tender:read" id="ability_tender" @checked(in_array('tender:read', old('abilities', []), true))>
								<label class="form-check-label" for="ability_tender">Maklumat tender</label>
							</div>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="abilities[]" value="transaction:read" id="ability_transaction" @checked(in_array('transaction:read', old('abilities', []), true))>
								<label class="form-check-label" for="ability_transaction">Maklumat transaksi</label>
							</div>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="abilities[]" value="vendor:read" id="ability_vendor" @checked(in_array('vendor:read', old('abilities', []), true))>
								<label class="form-check-label" for="ability_vendor">Maklumat pembekal</label>
							</div>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="abilities[]" value="prestasi:read" id="ability_prestasi" @checked(in_array('prestasi:read', old('abilities', []), true))>
								<label class="form-check-label" for="ability_prestasi">Maklumat prestasi petender</label>
							</div>
							<div class="form-check">
								<input class="form-check-input" type="checkbox" name="abilities[]" value="tender_winner:read" id="ability_tender_winner" @checked(in_array('tender_winner:read', old('abilities', []), true))>
								<label class="form-check-label" for="ability_tender_winner">Maklumat pemenang tender</label>
							</div>
							<div class="form-text">Pilih hanya API yang telah diluluskan untuk klien ini.</div>
						</fieldset>
					</div>
				</div>
			</div>

			<div class="d-flex justify-content-between align-items-center p-4 border-top bg-light">
				<a href="{{ route('apitoken.index') }}" class="btn-form btn-form-secondary">
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
						stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<line x1="19" y1="12" x2="5" y2="12"></line>
						<polyline points="12 19 5 12 12 5"></polyline>
					</svg>
					Batal
				</a>
				<button type="submit" class="btn-form btn-form-primary">
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
						stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
						<polyline points="17 21 17 13 7 13 7 21"></polyline>
						<polyline points="7 3 7 8 15 8"></polyline>
					</svg>
					Jana Token Sanctum
				</button>
			</div>
		</div>
	</form>
@endsection
