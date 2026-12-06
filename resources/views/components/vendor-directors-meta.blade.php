{{--
    Reusable Vendor Pengarah / Lembaga Pengarah modal.

    @include('components.vendor-directors-meta', [
        'vendor' => $vendor,
        'trigger' => 'button', // button | icon | link | none
        'buttonLabel' => 'Pengarah',
    ])
--}}
@php
    $vendor = $vendor ?? null;
    $trigger = $trigger ?? 'button';
    $buttonLabel = $buttonLabel ?? 'Pengarah';
    $modalSuffix = $vendor?->id ?? ($modalSuffix ?? uniqid('dir'));
    $modalId = 'vendorDirectorsModal-' . $modalSuffix;
    $directors = $vendor?->relationLoaded('directors')
        ? $vendor->directors
        : ($vendor?->directors()->orderBy('name')->get() ?? collect());
    $hasDirectors = $directors->isNotEmpty();
    $vendorName = $vendor?->name;
@endphp

@if ($trigger !== 'none')
    @if ($trigger === 'icon')
        <button type="button"
            class="btn btn-sm btn-outline-primary py-0 px-2 d-inline-flex align-items-center justify-content-center"
            data-bs-toggle="modal" data-bs-target="#{{ $modalId }}" @disabled(! $hasDirectors)
            title="{{ $buttonLabel }}">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
        </button>
    @elseif ($trigger === 'link')
        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal"
            data-bs-target="#{{ $modalId }}" @disabled(! $hasDirectors)>
            {{ $buttonLabel }}
        </button>
    @else
        <button type="button" class="btn btn-sm btn-kt-teal py-0 px-2 fw-semibold" data-bs-toggle="modal"
            data-bs-target="#{{ $modalId }}" @disabled(! $hasDirectors) title="{{ $buttonLabel }}">
            {{ $buttonLabel }}
        </button>
    @endif
@endif

@push('modals')
    <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg rounded-3">
                <div class="modal-header border-bottom bg-light">
                    <div class="pe-3">
                        <h5 class="modal-title fw-bold text-secondary mb-1" id="{{ $modalId }}Label">
                            Lembaga Pengarah
                        </h5>
                        @if ($vendorName)
                            <div class="small fw-semibold text-dark">{{ $vendorName }}</div>
                        @endif
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-0">
                    @if (! $hasDirectors)
                        <div class="p-4 text-center text-muted fst-italic">Tiada maklumat pengarah.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="px-4 py-3 text-uppercase small text-muted">Bil</th>
                                        <th class="px-4 py-3 text-uppercase small text-muted">Nama</th>
                                        <th class="px-4 py-3 text-uppercase small text-muted">Warganegara</th>
                                        <th class="px-4 py-3 text-uppercase small text-muted">Jawatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($directors as $director)
                                        <tr>
                                            <td class="px-4">{{ $loop->iteration }}</td>
                                            <td class="px-4 fw-semibold">{{ $director->name ?: '—' }}</td>
                                            <td class="px-4">{{ $director->nationality ?: '—' }}</td>
                                            <td class="px-4">{{ $director->designation ?: '—' }}</td>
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
@endpush
