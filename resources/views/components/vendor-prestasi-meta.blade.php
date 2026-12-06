{{--
    Reusable Vendor Prestasi Pembekal (Rekod Prestasi) modal.

    @include('components.vendor-prestasi-meta', [
        'vendor' => $vendor,
        'trigger' => 'button', // button | icon | link | none
        'buttonLabel' => 'Prestasi',
    ])
--}}
@php
    $vendor = $vendor ?? null;
    $trigger = $trigger ?? 'button';
    $buttonLabel = $buttonLabel ?? 'Prestasi';
    $modalSuffix = $vendor?->id ?? ($modalSuffix ?? uniqid('prestasi'));
    $modalId = 'vendorPrestasiModal-' . $modalSuffix;
    $performances = $vendor?->relationLoaded('petenderPerformances')
        ? $vendor->petenderPerformances
        : ($vendor
            ? $vendor->petenderPerformances()
                ->with(['tender:id,ref_number,name', 'user:id,name', 'performanceCriteria'])
                ->orderByDesc('acquisition_date')
                ->get()
            : collect());
    $hasPrestasi = $performances->isNotEmpty();
    $vendorName = $vendor?->name;
@endphp

@if ($trigger !== 'none')
    @if ($trigger === 'icon')
        <button type="button"
            class="btn btn-sm btn-outline-primary py-0 px-2 d-inline-flex align-items-center justify-content-center"
            data-bs-toggle="modal" data-bs-target="#{{ $modalId }}" @disabled(! $hasPrestasi)
            title="{{ $buttonLabel }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 12h3v8h-3zM9 5h3v15h-3zM15 8h3v12h-3z" />
            </svg>
        </button>
    @elseif ($trigger === 'link')
        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal"
            data-bs-target="#{{ $modalId }}" @disabled(! $hasPrestasi)>
            {{ $buttonLabel }}
        </button>
    @else
        <button type="button" class="btn btn-sm btn-kt-teal py-0 px-2 fw-semibold" data-bs-toggle="modal"
            data-bs-target="#{{ $modalId }}" @disabled(! $hasPrestasi) title="{{ $buttonLabel }}">
            {{ $buttonLabel }}
        </button>
    @endif
@endif

@push('modals')
    <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label"
        aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg rounded-3">
                <div class="modal-header border-bottom bg-light">
                    <div class="pe-3">
                        <h5 class="modal-title fw-bold text-secondary mb-1" id="{{ $modalId }}Label">
                            Prestasi Pembekal
                        </h5>
                        @if ($vendorName)
                            <div class="small fw-semibold text-dark">{{ $vendorName }}</div>
                        @endif
                        <div class="small text-muted">{{ $performances->count() }} rekod penilaian</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-0">
                    @if (! $hasPrestasi)
                        <div class="p-4 text-center text-muted fst-italic">Tiada rekod penilaian prestasi.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="px-3 py-3 text-uppercase small text-muted">Bil</th>
                                        <th class="px-3 py-3 text-uppercase small text-muted">No. Tender</th>
                                        <th class="px-3 py-3 text-uppercase small text-muted">Tarikh</th>
                                        <th class="px-3 py-3 text-uppercase small text-muted">Penilai</th>
                                        <th class="px-3 py-3 text-uppercase small text-muted text-center">Markah</th>
                                        <th class="px-3 py-3 text-uppercase small text-muted text-center">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($performances as $petenderPerformance)
                                        <tr>
                                            <td class="px-3">{{ $loop->iteration }}</td>
                                            <td class="px-3">
                                                <div class="fw-semibold">{{ $petenderPerformance->tender->ref_number ?? '—' }}</div>
                                                <div class="small text-muted text-truncate" style="max-width:280px;">
                                                    {{ $petenderPerformance->tender->name ?? '' }}
                                                </div>
                                            </td>
                                            <td class="px-3">
                                                {{ $petenderPerformance->acquisition_date
                                                    ? \Carbon\Carbon::parse($petenderPerformance->acquisition_date)->format('d/m/Y')
                                                    : '—' }}
                                            </td>
                                            <td class="px-3">{{ optional($petenderPerformance->user)->name ?? '—' }}</td>
                                            <td class="px-3 text-center fw-bold">
                                                {{ number_format((float) ($petenderPerformance->total_score ?? 0), 2) }} %
                                            </td>
                                            <td class="px-3 text-center">
                                                <button type="button" class="btn btn-sm btn-success"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#exampleModal{{ $petenderPerformance->id }}">
                                                    Papar
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <div class="modal-footer py-2 px-4 bg-light border-top">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    @foreach ($performances as $petenderPerformance)
        @php
            if ($vendor && ! $petenderPerformance->relationLoaded('vendor')) {
                $petenderPerformance->setRelation('vendor', $vendor);
            }
        @endphp
        @include('tenders.petender-performance.modal.petender-performance', [
            'petenderPerformance' => $petenderPerformance,
        ])
    @endforeach
@endpush
