<?php

namespace App\Services;

use App\Models\BonSaham;
use App\Models\LembaranImbangan;
use App\Models\PenyataBank;
use App\Models\ProfilPetender;
use App\Models\TenderKakitanganTeknikal;
use App\Models\TenderKerjaDalamTangan;
use App\Models\TenderPengalamanKerja;
use App\Models\TenderPrestasiKerja;
use App\Models\TenderVendorOnlineFormStatus;
use App\Models\TenderVendorDokumenResponse;
use App\Support\OnlineFormRegistry;
use App\Tender;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class OnlineFormStatusService
{
    public function __construct(protected StosBackendClient $stos) {}

    /**
     * @return array{status: string, label: string, status_class: string, summary: ?string}
     */
    public function adminStatus(Tender $tender, string $formKey): array
    {
        return match ($formKey) {
            'penyata_bank' => $this->fromRecordStatus(
                PenyataBank::query()->where('tender_id', $tender->id)->first()?->status,
                fn ($record) => $record ? 'Purata: RM ' . number_format((float) $record->purata, 2) : null,
                PenyataBank::query()->where('tender_id', $tender->id)->first()
            ),
            'profil_petender' => $this->fromRecordStatus(
                ProfilPetender::query()->where('tender_id', $tender->id)->first()?->status,
                fn ($record) => $record?->nama_syarikat,
                ProfilPetender::query()->where('tender_id', $tender->id)->first()
            ),
            'lembaran_imbangan' => $this->fromRecordStatus(
                LembaranImbangan::query()->where('tender_id', $tender->id)->first()?->status,
                fn ($record) => $record ? 'Wang tunai: RM ' . number_format((float) $record->wang_tunai, 2) : null,
                LembaranImbangan::query()->where('tender_id', $tender->id)->first()
            ),
            'bon_saham' => $this->fromRecordStatus(
                BonSaham::query()->where('tender_id', $tender->id)->first()?->status,
                fn ($record) => $record ? 'Jumlah: RM ' . number_format((float) $record->jumlah_keseluruhan, 2) : null,
                BonSaham::query()->where('tender_id', $tender->id)->first()
            ),
            'prestasi_kerja' => $this->fromRecordStatus(
                TenderPrestasiKerja::query()->where('tender_id', $tender->id)->first()?->status,
                function ($record) {
                    if (! $record) {
                        return null;
                    }
                    $count = $record->items()->count();

                    return $count > 0 ? "{$count} rekod prestasi" : null;
                },
                TenderPrestasiKerja::query()->withCount('items')->where('tender_id', $tender->id)->first()
            ),
            'pengalaman_kerja' => $this->fromRecordStatus(
                TenderPengalamanKerja::query()->where('tender_uuid', $tender->uuid)->exists() ? 'submitted' : 'draft',
                function () use ($tender) {
                    $count = TenderPengalamanKerja::query()->where('tender_uuid', $tender->uuid)->count();

                    return $count > 0 ? "{$count} rekod pengalaman" : null;
                },
                TenderPengalamanKerja::query()->where('tender_uuid', $tender->uuid)->first()
            ),
            'kerja_dalam_tangan' => $this->fromRecordStatus(
                TenderKerjaDalamTangan::query()->where('tender_uuid', $tender->uuid)->exists() ? 'submitted' : 'draft',
                function () use ($tender) {
                    $count = TenderKerjaDalamTangan::query()->where('tender_uuid', $tender->uuid)->count();

                    return $count > 0 ? "{$count} projek dalam tangan" : null;
                },
                TenderKerjaDalamTangan::query()->where('tender_uuid', $tender->uuid)->first()
            ),
            'kakitangan_teknikal' => $this->fromRecordStatus(
                TenderKakitanganTeknikal::query()->where('tender_uuid', $tender->uuid)->exists() ? 'submitted' : 'draft',
                function () use ($tender) {
                    $count = TenderKakitanganTeknikal::query()->where('tender_uuid', $tender->uuid)->count();

                    return $count > 0 ? "{$count} kakitangan teknikal" : null;
                },
                TenderKakitanganTeknikal::query()->where('tender_uuid', $tender->uuid)->first()
            ),
            'skop_kerja' => $this->sowAdminStatus($tender),
            default => $this->formatStatus('draft'),
        };
    }

    /**
     * @return array{status: string, label: string, status_class: string, summary: ?string}
     */
    public function vendorStatus(Tender $tender, int $vendorId, string $formKey): array
    {
        if ($formKey === 'skop_kerja') {
            return $this->sowVendorStatus($tender, $vendorId);
        }

        $record = TenderVendorOnlineFormStatus::query()
            ->where('tender_id', $tender->id)
            ->where('vendor_id', $vendorId)
            ->where('form_key', $formKey)
            ->first();

        if ($record) {
            // Demote false "Selesai" for Kerja Dalam Tangan only — old heal matched
            // any tender-wide KDT row (PTJ template), not this vendor's submission.
            if ($record->status === 'submitted'
                && $formKey === 'kerja_dalam_tangan'
                && ! $this->vendorHasSubmittedEvidence($tender, $vendorId, $formKey)
            ) {
                $this->markDraft($tender, $vendorId, $formKey);

                return $this->formatStatus('draft');
            }

            $formatted = $this->formatStatus($record->status);
            $formatted['summary'] = $record->summary['text'] ?? $record->summary['label'] ?? null;

            return $formatted;
        }

        // Heal: domain/payload data exists but status row was never written
        // (e.g. dual-role Vendor+Jawatankuasa previously skipped trackVendorFormSubmitted).
        $inferred = $this->inferVendorSubmittedFromData($tender, $vendorId, $formKey);
        if ($inferred !== null) {
            $this->markSubmitted($tender, $vendorId, $formKey, [
                'text' => $inferred,
            ]);

            $formatted = $this->formatStatus('submitted');
            $formatted['summary'] = $inferred;

            return $formatted;
        }

        return $this->formatStatus('draft');
    }

    /**
     * @return array<string, array{status: string, label: string, status_class: string, summary: ?string}>
     */
    public function vendorStatusesForTender(Tender $tender, int $vendorId): array
    {
        $knownKeys = array_values(OnlineFormRegistry::actionPathToFormKey());
        $statuses = [];

        foreach ($knownKeys as $formKey) {
            $statuses[$formKey] = $this->vendorStatus($tender, $vendorId, $formKey);
        }

        return $statuses;
    }

    /**
     * Detect already-saved vendor form data when online-form status is missing.
     */
    protected function inferVendorSubmittedFromData(Tender $tender, int $vendorId, string $formKey): ?string
    {
        if (! $this->vendorHasSubmittedEvidence($tender, $vendorId, $formKey)) {
            return null;
        }

        return OnlineFormRegistry::label($formKey) . ' disimpan';
    }

    /**
     * True when this vendor has real saved content for the form (not PTJ/template rows).
     */
    protected function vendorHasSubmittedEvidence(Tender $tender, int $vendorId, string $formKey): bool
    {
        $payload = app(VendorFormPayloadService::class)->get($tender, $vendorId, $formKey);
        if ($this->payloadHasMeaningfulData($payload)) {
            return true;
        }

        return match ($formKey) {
            'lembaran_imbangan' => LembaranImbangan::query()
                ->where('tender_id', $tender->id)
                ->where('vendor_id', $vendorId)
                ->where('status', 'submitted')
                ->exists(),
            'bon_saham' => BonSaham::query()
                ->where('tender_id', $tender->id)
                ->where('vendor_id', $vendorId)
                ->where('status', 'submitted')
                ->exists(),
            'prestasi_kerja' => TenderPrestasiKerja::query()
                ->where('tender_id', $tender->id)
                ->where('vendor_id', $vendorId)
                ->where('status', 'submitted')
                ->exists(),
            'kakitangan_teknikal' => TenderKakitanganTeknikal::query()
                ->where(function ($q) use ($tender) {
                    $q->where('tender_uuid', $tender->uuid)
                        ->orWhere('tender_uuid', (string) $tender->id);
                })
                ->where('vendor_id', $vendorId)
                ->exists(),
            'pengalaman_kerja' => TenderPengalamanKerja::query()
                ->where('tender_uuid', $tender->uuid)
                ->where('vendor_id', $vendorId)
                ->exists(),
            'kerja_dalam_tangan' => TenderKerjaDalamTangan::query()
                ->where('tender_uuid', $tender->uuid)
                ->where('vendor_id', $vendorId)
                ->exists()
                || \App\Models\TenderKerjaDalamTanganDokumen::query()
                    ->where('tender_uuid', $tender->uuid)
                    ->where('vendor_id', $vendorId)
                    ->exists(),
            'skop_kerja' => TenderVendorDokumenResponse::query()
                ->where('tender_id', $tender->id)
                ->where('vendor_id', $vendorId)
                ->where('response_type', 'sow')
                ->where('status', 'submitted')
                ->exists(),
            default => false,
        };
    }

    protected function sowAdminStatus(Tender $tender): array
    {
        $document = DB::table('technical_checklist_items as tci')
            ->join('technical_checklist_headers as tch', 'tch.id', '=', 'tci.technical_checklist_header_id')
            ->join('standard_checklist_items as sci', 'sci.id', '=', 'tci.standard_item_id')
            ->leftJoin('technical_specification_documents as tsd', 'tsd.id', '=', 'tci.specification_document_id')
            ->where('tch.tender_id', $tender->id)
            ->where('sci.action_url', '/skop-kerja')
            ->select('tsd.status', 'tsd.total_score')
            ->first();

        $summary = $document?->total_score !== null
            ? 'Jumlah skor: ' . rtrim(rtrim(number_format((float) $document->total_score, 2), '0'), '.')
            : null;

        return $this->fromRecordStatus($document?->status, fn () => $summary, $document);
    }

    protected function sowVendorStatus(Tender $tender, int $vendorId): array
    {
        $checklistItem = DB::table('technical_checklist_items as tci')
            ->join('technical_checklist_headers as tch', 'tch.id', '=', 'tci.technical_checklist_header_id')
            ->join('standard_checklist_items as sci', 'sci.id', '=', 'tci.standard_item_id')
            ->where('tch.tender_id', $tender->id)
            ->where('sci.action_url', '/skop-kerja')
            ->select('tci.uuid', 'tci.specification_document_id')
            ->first();

        if (!$checklistItem?->specification_document_id) {
            return $this->formatStatus('draft');
        }

        $detailUuids = DB::table('technical_specification_items as tsi')
            ->join('technical_specification_details as tsd', 'tsd.technical_specification_item_id', '=', 'tsi.id')
            ->where('tsi.technical_specification_document_id', $checklistItem->specification_document_id)
            ->pluck('tsd.uuid')
            ->all();
        $response = TenderVendorDokumenResponse::query()
            ->where('tender_id', $tender->id)
            ->where('vendor_id', $vendorId)
            ->where('checklist_item_uuid', $checklistItem->uuid)
            ->where('response_type', 'sow')
            ->first();
        $answers = $response?->payload['details'] ?? [];
        $answeredCount = collect($detailUuids)->filter(function ($uuid) use ($answers) {
            return in_array($answers[$uuid]['pematuhan'] ?? null, ['yes', 'no'], true);
        })->count();
        $complete = $detailUuids !== [] && $answeredCount === count($detailUuids);
        $status = $response?->status === 'submitted' && $complete ? 'submitted' : ($answeredCount > 0 ? 'in_progress' : 'draft');
        $formatted = $this->formatStatus($status);
        $formatted['summary'] = $detailUuids
            ? "{$answeredCount} daripada " . count($detailUuids) . ' butiran dijawab'
            : null;

        return $formatted;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    protected function payloadHasMeaningfulData(?array $payload): bool
    {
        if (! is_array($payload) || $payload === []) {
            return false;
        }

        $ignore = ['vendor_id', 'user_id', '_token', 'status'];
        foreach ($payload as $key => $value) {
            if (in_array($key, $ignore, true)) {
                continue;
            }
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    public function markSubmitted(Tender $tender, int $vendorId, string $formKey, array $summary = []): TenderVendorOnlineFormStatus
    {
        return $this->upsert($tender, $vendorId, $formKey, 'submitted', $summary, now());
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    public function markDraft(Tender $tender, int $vendorId, string $formKey, array $summary = []): TenderVendorOnlineFormStatus
    {
        return $this->upsert($tender, $vendorId, $formKey, 'draft', $summary, null);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    protected function upsert(
        Tender $tender,
        int $vendorId,
        string $formKey,
        string $status,
        array $summary,
        $submittedAt
    ): TenderVendorOnlineFormStatus {
        $record = TenderVendorOnlineFormStatus::query()->firstOrNew([
            'tender_id' => $tender->id,
            'vendor_id' => $vendorId,
            'form_key' => $formKey,
        ]);

        if (! $record->exists) {
            $record->uuid = (string) \Illuminate\Support\Str::uuid();
        }

        $record->fill([
            'status' => $status,
            'summary' => $summary ?: $record->summary,
            'submitted_at' => $submittedAt,
            'updated_by' => auth()->id(),
        ])->save();

        return $record;
    }

    /**
     * @return array{status: string, label: string, status_class: string, summary: ?string}
     */
    protected function fromRecordStatus(?string $status, callable $summaryResolver, mixed $record): array
    {
        $formatted = $this->formatStatus($status ?: 'draft');
        $formatted['summary'] = $record ? $summaryResolver($record) : null;

        if ($formatted['status'] === 'draft' && $formatted['summary']) {
            $formatted = $this->formatStatus('in_progress');
            $formatted['summary'] = $summaryResolver($record);
        }

        return $formatted;
    }

    /**
     * @return array{status: string, label: string, status_class: string, summary: ?string}
     */
    protected function stosCollectionStatus(Tender $tender, string $endpoint, string ...$collections): array
    {
        if (! $this->stos->isConfigured() || empty($tender->uuid)) {
            return $this->formatStatus('draft');
        }

        try {
            $response = $this->stos->get('/api/' . $endpoint . '/' . $tender->uuid);
            if (! $response->successful()) {
                return $this->formatStatus('draft');
            }

            $data = $response->json('data') ?? [];
            $count = 0;
            foreach ($collections as $collection) {
                $count += count($data[$collection] ?? []);
            }

            if ($count === 0) {
                return $this->formatStatus('draft');
            }

            $formatted = $this->formatStatus(
                ($data['status'] ?? '') === 'submitted' ? 'submitted' : 'in_progress'
            );
            $formatted['summary'] = "{$count} rekod";

            return $formatted;
        } catch (\Throwable $e) {
            Log::warning('OnlineFormStatusService STOS collection query failed', [
                'tender_id' => $tender->id,
                'endpoint'  => $endpoint,
                'error'     => $e->getMessage(),
            ]);

            return $this->formatStatus('draft');
        }
    }

    /**
     * @return array{status: string, label: string, status_class: string, summary: ?string}
     */
    public function formatStatus(string $status): array
    {
        return match ($status) {
            'submitted', 'complete', 'completed' => [
                'status' => 'submitted',
                'label' => 'Selesai',
                'status_class' => 'badge-status-success',
                'summary' => null,
            ],
            'in_progress', 'draft_with_data' => [
                'status' => 'in_progress',
                'label' => 'Dalam Proses',
                'status_class' => 'badge-status-warning',
                'summary' => null,
            ],
            default => [
                'status' => 'draft',
                'label' => 'Belum Selesai',
                'status_class' => 'badge-status-warning',
                'summary' => null,
            ],
        };
    }

    public function resolveFormKey(?string $actionUrl, string $title = ''): ?string
    {
        return OnlineFormRegistry::formKeyFromActionUrl($actionUrl)
            ?: OnlineFormRegistry::guessFormKeyFromTitle($title);
    }
}
