@if ($pendingExceptions->isNotEmpty())
	@push('styles')
		<style>
			/* Selangor yellow and red so the reminder stands apart from regular white cards */
			.pending-kk-alert {
				border: 1px solid #fbbf24;
				box-shadow: 0 4px 14px rgba(180, 83, 9, 0.08);
			}

			.pending-kk-icon {
				width: 40px;
				height: 40px;
				border-radius: 10px;
				display: flex;
				align-items: center;
				justify-content: center;
				flex-shrink: 0;
				background: var(--sg-yellow, #ffcc00);
				color: var(--sg-red-dark, #8b1428);
			}

			.pending-kk-title {
				margin: 0;
				font-size: 1rem;
				font-weight: 700;
				color: #1e293b;
			}

			.pending-kk-sub {
				font-size: 0.82rem;
				color: #64748b;
			}

			.pending-kk-sub strong {
				color: #1e293b;
			}

			.pending-kk-row {
				display: flex;
				align-items: center;
				gap: 1rem;
				padding: 0.85rem 0;
				border-bottom: 1px solid #f1f5f9;
			}

			.pending-kk-row:last-child {
				border-bottom: 0;
			}

			.pending-kk-no {
				width: 1.5rem;
				flex-shrink: 0;
				font-size: 0.8rem;
				font-weight: 700;
				color: #94a3b8;
			}

			.pending-kk-text {
				flex: 1;
				min-width: 0;
			}

			.pending-kk-ref {
				font-size: 0.8rem;
				font-weight: 700;
				color: #1e293b;
			}

			.pending-kk-name {
				font-size: 0.82rem;
				color: #64748b;
				line-height: 1.4;
				display: -webkit-box;
				-webkit-line-clamp: 2;
				-webkit-box-orient: vertical;
				overflow: hidden;
			}

			@media (max-width: 575.98px) {
				.pending-kk-row {
					flex-wrap: wrap;
				}

				/* Keep the title beside its number; tag and button wrap below, aligned with the title */
				.pending-kk-text {
					flex-basis: calc(100% - 2.5rem);
				}

				.pending-kk-row > .badge-status {
					margin-left: 2.5rem;
				}
			}
		</style>
	@endpush

	<div class="content-card pending-kk-alert mb-4">
		<div class="content-card-header gap-3" style="border-bottom: 0;">
			<div class="d-flex align-items-center gap-3" style="min-width: 0;">
				<div class="pending-kk-icon">
					<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none"
						stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
						<path d="M12 8v4" />
						<path d="M12 16h.01" />
					</svg>
				</div>
				<div style="min-width: 0;">
					<h3 class="pending-kk-title">Kebenaran Khas Menunggu Keputusan</h3>
					<div class="pending-kk-sub"><strong>{{ $pendingExceptions->sum('pending_exceptions') }} permohonan</strong> pada
						{{ $pendingExceptions->count() }} tender perlu diberi keputusan Lulus atau Tolak.</div>
				</div>
			</div>
			<button type="button" class="btn btn-sm btn-primary rounded-8 px-3 text-nowrap" data-bs-toggle="modal"
				data-bs-target="#modalPendingKebenaranKhas">Lihat</button>
		</div>
	</div>

	@push('modals')
		<div class="modal fade" id="modalPendingKebenaranKhas" tabindex="-1" aria-labelledby="modalPendingKebenaranKhasLabel"
			aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 560px;">
				<div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
					<div class="modal-header border-0 pb-0 px-4 pt-4">
						<div>
							<h5 class="modal-title fw-bold text-dark mb-1" id="modalPendingKebenaranKhasLabel" style="font-size: 1.05rem;">
								Kebenaran Khas Menunggu Keputusan
							</h5>
							<p class="text-muted mb-0" style="font-size: 0.8rem;">
								{{ $pendingExceptions->sum('pending_exceptions') }} permohonan syarikat perlu diberi keputusan Lulus atau Tolak.
							</p>
						</div>
						<button type="button" class="btn-close ms-auto align-self-start" data-bs-dismiss="modal" aria-label="Tutup"></button>
					</div>
					<div class="modal-body px-4 pt-2 pb-3">
						@foreach ($pendingExceptions as $pendingTender)
							<div class="pending-kk-row">
								<div class="pending-kk-no">{{ $loop->iteration }}.</div>
								<div class="pending-kk-text">
									<div class="pending-kk-ref">{{ $pendingTender->ref_number ?: $pendingTender->no_tender }}</div>
									<div class="pending-kk-name">{{ $pendingTender->name }}</div>
								</div>
								<span class="badge-status badge-status-warning text-nowrap">{{ $pendingTender->pending_exceptions }} menunggu</span>
								<a href="{{ asset('tenders/' . $pendingTender->id . '/exceptions') }}"
									class="btn btn-sm btn-primary rounded-8 px-3 text-nowrap">Semak</a>
							</div>
						@endforeach
					</div>
				</div>
			</div>
		</div>
	@endpush
@endif
