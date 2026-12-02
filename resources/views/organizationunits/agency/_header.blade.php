{{-- Shared title, buttons and tabs for the four agency tabs; pass $activeTab: tenders, prices, results or news --}}
@push('styles')
	<link href="{{ asset('css/components/custom-table.css') }}" rel="stylesheet">
	<link href="{{ asset('css/components/tabs.css') }}" rel="stylesheet">
	<style>
		.agency-tabs-scroll {
			overflow-x: auto;
		}

		.agency-tabs-scroll .segmented-tabs .nav-link {
			white-space: nowrap;
			padding: 7px 18px;
		}
	</style>
@endpush

<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mb-4">
	<div>
		<h3 class="fw-bold text-dark m-0" style="letter-spacing: -0.5px;">Senarai Tender / Sebutharga</h3>
		<p class="text-muted small m-0">{{ $organizationunit->name }}</p>
	</div>

	@if (Auth::check())
		<div class="d-flex flex-wrap gap-2">
			@if (Auth::user()->hasRole('Admin'))
				<a href="{{ asset('agency/' . $organizationunit->id . '/edit') }}" class="btn-form btn-form-secondary">Kemaskini Agensi</a>
			@endif
			@if (Auth::user()->ability(['Admin', 'Agency Admin', 'Agency User'], []))
				<a href="{{ asset('tenders/create') }}" class="btn-form btn-form-primary">
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
						stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
						<line x1="12" y1="5" x2="12" y2="19"></line>
						<line x1="5" y1="12" x2="19" y2="12"></line>
					</svg>
					Tambah Tender / Sebut Harga
				</a>
			@endif
		</div>
	@endif
</div>

<div class="agency-tabs-scroll mb-3">
	<ul class="nav segmented-tabs">
		<li class="nav-item">
			<a href="{{ action('OrganizationUnitsController@agency', $organizationunit->id) }}"
				class="nav-link {{ $activeTab == 'tenders' ? 'active' : '' }}">Tender & Sebut Harga</a>
		</li>
		<li class="nav-item">
			<a href="{{ action('OrganizationUnitsController@agencyPrices', $organizationunit->id) }}"
				class="nav-link {{ $activeTab == 'prices' ? 'active' : '' }}">Carta Tender</a>
		</li>
		<li class="nav-item">
			<a href="{{ action('OrganizationUnitsController@agencyResults', $organizationunit->id) }}"
				class="nav-link {{ $activeTab == 'results' ? 'active' : '' }}">Penender Berjaya</a>
		</li>
		<li class="nav-item">
			<a href="{{ action('OrganizationUnitsController@agencyNews', $organizationunit->id) }}"
				class="nav-link {{ $activeTab == 'news' ? 'active' : '' }}">Berita</a>
		</li>
	</ul>
</div>
