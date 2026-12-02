@extends('layouts.modernLanding')

@section('content')
	<div class="container py-5" style="max-width: 520px;">
		<div class="selangor-card" style="background: white; border-radius: 16px; box-shadow: 0 10px 40px -10px rgba(196, 30, 58, 0.1); border: 1px solid rgba(0, 0, 0, 0.05); overflow: hidden; position: relative;">
			<div style="position: absolute; top: 0; left: 0; width: 100%; height: 6px; background: linear-gradient(90deg, #c41e3a 50%, #f5c518 50%);"></div>
			<div class="text-center px-4 pt-5 pb-2">
				<div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle"
					style="width: 64px; height: 64px; background: #fef2f2; color: #c41e3a;">
					<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none"
						stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<circle cx="12" cy="12" r="10"></circle>
						<polyline points="12 6 12 12 16 14"></polyline>
					</svg>
				</div>
				<h1 class="h4 fw-bold mb-2" style="color: #111827;">Sesi Telah Tamat</h1>
				<p class="text-muted mb-0 px-2">
					Sesi anda telah tamat. Sila log masuk semula untuk meneruskan.
				</p>
			</div>
			<div class="px-4 pb-5 pt-4 text-center">
				<a href="{{ route('login') }}" class="btn btn-danger px-4 py-2 fw-semibold">
					Log Masuk Semula
				</a>
				<div class="mt-3">
					<a href="{{ url('/') }}" class="small text-muted text-decoration-none">Kembali ke laman utama</a>
				</div>
			</div>
		</div>
	</div>
@endsection
