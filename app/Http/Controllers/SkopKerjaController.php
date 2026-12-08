<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesTenderFormAccess;
use App\Models\Tender;
use App\Models\TenderVendorDokumenResponse;
use App\Services\OnlineFormStatusService;
use App\Services\StosBackendClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SkopKerjaController extends Controller
{
    use HandlesTenderFormAccess;

    public function create(string $tenderUuid)
    {
        $tender = $this->findTenderWithCategory($tenderUuid);
        abort_unless(in_array((int) $tender->kategori_perolehan_id, [1, 2], true), 404);
        $this->ensureTenderFormAccess($tender);

        $checklistItem = $this->loadSowChecklistItem($tenderUuid);
        abort_unless($checklistItem, 404, 'Item Skop Kerja (SOW) tidak terdapat dalam senarai semak tender ini.');

        $sowData = null;
        $documentUuid = $checklistItem['specification_document_uuid'] ?? null;
        if ($documentUuid) {
            $response = StosBackendClient::http()->get(StosBackendClient::apiUrl('technical-specifications/' . $documentUuid));
            if ($response->successful()) {
                $sowData = $response->json('data');
            } else {
                Log::warning('SkopKerjaController@create: failed to load SOW template', [
                    'tender_uuid' => $tenderUuid,
                    'document_uuid' => $documentUuid,
                    'status' => $response->status(),
                ]);
            }
        }

        $vendorId = $this->vendorId();
        $vendorResponses = [];
        $isVendorMode = $this->isVendorFormMode();
        $vendorStatus = null;
        $isVendorEditable = false;
        if ($vendorId) {
            $record = TenderVendorDokumenResponse::query()
                ->where('tender_id', $tender->id)
                ->where('vendor_id', $vendorId)
                ->where('checklist_item_uuid', $checklistItem['uuid'])
                ->where('response_type', 'sow')
                ->first();
            $vendorResponses = $record?->payload['details'] ?? [];
            $legacyTender = \App\Tender::query()->findOrFail($tender->id);
            $vendorStatus = app(OnlineFormStatusService::class)->vendorStatus($legacyTender, $vendorId, 'skop_kerja');
            $isVendorEditable = $isVendorMode
                && !app(\App\Services\VendorTenderSubmissionService::class)->isSubmitted($legacyTender, $vendorId)
                && $legacyTender->vendorDokumenWindowBlockedReason() === null;
        }

        if ($isVendorMode && ($sowData['status'] ?? null) !== 'completed') {
            abort(409, 'Borang SOW belum disediakan oleh pihak urus setia.');
        }

        return view('TechnicalChecklist.form_skop_kerja', array_merge(compact(
            'tender', 'sowData', 'checklistItem', 'vendorResponses', 'isVendorMode', 'vendorId', 'vendorStatus', 'isVendorEditable'
        ), $this->formViewVars($tender)));
    }

    public function store(Request $request, string $tenderUuid)
    {
        $tender = $this->findTenderWithCategory($tenderUuid);
        abort_unless(in_array((int) $tender->kategori_perolehan_id, [1, 2], true), 404);
        $this->ensureTenderFormAccess($tender);

        $checklistItem = $this->loadSowChecklistItem($tenderUuid);
        abort_unless($checklistItem, 404);

        if ($this->isVendorFormMode()) {
            return $this->saveVendorResponses($request, $tender, $checklistItem);
        }

        return $this->savePtjTemplate($request, $tender, $checklistItem);
    }

    private function savePtjTemplate(Request $request, Tender $tender, array $checklistItem)
    {
        $validated = $request->validate([
            'action' => ['required', 'in:draft,complete'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.uuid' => ['nullable', 'uuid'],
            'items.*.title' => ['required', 'string', 'max:5000'],
            'items.*.details' => ['required', 'array', 'min:1'],
            'items.*.details.*.uuid' => ['nullable', 'uuid'],
            'items.*.details.*.description' => ['required', 'string', 'max:10000'],
            'items.*.details.*.max_score' => ['required', 'numeric', 'min:0'],
        ]);

        $documentUuid = $checklistItem['specification_document_uuid'] ?? null;
        if ($documentUuid && TenderVendorDokumenResponse::query()
            ->where('tender_id', $tender->id)
            ->where('checklist_item_uuid', $checklistItem['uuid'])
            ->where('response_type', 'sow')
            ->where('status', 'submitted')
            ->exists()) {
            return response()->json([
                'message' => 'SOW tidak boleh diubah selepas petender menghantar jawapan. Hubungi urus setia jika pindaan diperlukan.',
            ], 409);
        }

        $items = collect($validated['items'])->values()->map(function (array $item, int $itemIndex) {
            return [
                'uuid' => $item['uuid'] ?? null,
                'title' => trim($item['title']),
                'sort_order' => $itemIndex,
                'details' => collect($item['details'])->values()->map(function (array $detail, int $detailIndex) {
                    $score = (float) $detail['max_score'];
                    return [
                        'uuid' => $detail['uuid'] ?? null,
                        'description' => trim($detail['description']),
                        'response_type' => 'yes_no',
                        'score_mode' => 'auto',
                        'max_score' => $score,
                        'sort_order' => $detailIndex,
                        'score_rules' => [
                            ['rule_type' => 'boolean', 'answer_value' => 'yes', 'score' => $score, 'sort_order' => 0],
                            ['rule_type' => 'boolean', 'answer_value' => 'no', 'score' => 0, 'sort_order' => 1],
                        ],
                    ];
                })->all(),
            ];
        })->all();

        $payload = [
            'tender_uuid' => $tender->uuid,
            'checklist_item_uuid' => $checklistItem['uuid'],
            'title' => 'Skop Kerja (SOW)',
            'item_type' => 'sow',
            'specification_type' => 'technical',
            'status' => 'draft',
            'user_id' => auth()->id(),
            'items' => $items,
        ];

        try {
            $api = StosBackendClient::http();
            $response = $documentUuid
                ? $api->put(StosBackendClient::apiUrl('technical-specifications/' . $documentUuid), $payload)
                : $api->post(StosBackendClient::apiUrl('technical-specifications'), $payload);
        } catch (Throwable $exception) {
            Log::error('SkopKerjaController: failed to save SOW template', [
                'tender_uuid' => $tender->uuid,
                'exception' => $exception->getMessage(),
            ]);
            return response()->json(['message' => 'SOW gagal disimpan kerana sambungan ke sistem spesifikasi tidak berjaya.'], 502);
        }

        if (!$response->successful()) {
            return response()->json([
                'message' => $response->json('message') ?: 'SOW gagal disimpan.',
                'errors' => $response->json('errors') ?? [],
            ], $response->status());
        }

        $saved = $response->json('data') ?? [];
        if (($validated['action'] ?? '') === 'complete') {
            $completeResponse = StosBackendClient::http()->post(
                StosBackendClient::apiUrl('technical-specifications/' . $saved['uuid'] . '/complete')
            );
            if (!$completeResponse->successful()) {
                return response()->json([
                    'message' => $completeResponse->json('message') ?: 'SOW disimpan sebagai draf tetapi gagal ditandakan selesai.',
                    'saved_as_draft' => true,
                ], $completeResponse->status());
            }
            $saved = $completeResponse->json('data') ?? $saved;
        }

        $legacyTender = \App\Tender::query()->find($tender->id);
        if ($legacyTender) {
            app(\App\Services\StosTenderChecklistSync::class)->syncForTender($legacyTender);
        }

        return response()->json([
            'message' => $validated['action'] === 'complete' ? 'Skop kerja berjaya disimpan dan ditandakan selesai.' : 'Draf skop kerja berjaya disimpan.',
            'data' => $saved,
        ]);
    }

    private function saveVendorResponses(Request $request, Tender $tender, array $checklistItem)
    {
        $vendorId = $this->vendorId();
        abort_unless($vendorId, 403);
        $this->ensureFormEditable($tender);

        $rawDetails = $request->input('details', []);
        if (is_array($rawDetails)) {
            $request->merge([
                'details' => collect($rawDetails)->map(function ($detail) {
                    return is_array($detail) ? $detail : ['pematuhan' => $detail];
                })->all(),
            ]);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:draft,submit'],
            'details' => ['nullable', 'array'],
            'details.*' => ['nullable', 'array'],
            'details.*.pematuhan' => ['nullable', 'in:yes,no'],
            'details.*.cadangan' => ['nullable', 'string', 'max:2000'],
        ]);

        $documentUuid = $checklistItem['specification_document_uuid'] ?? null;
        abort_unless($documentUuid, 409, 'SOW belum disediakan oleh pihak urus setia.');
        $templateResponse = StosBackendClient::http()->get(StosBackendClient::apiUrl('technical-specifications/' . $documentUuid));
        abort_unless($templateResponse->successful(), 502, 'SOW tidak dapat dimuatkan.');
        $template = $templateResponse->json('data') ?? [];
        abort_unless(($template['status'] ?? null) === 'completed', 409, 'SOW belum disediakan oleh pihak urus setia.');

        $allowedDetails = collect($template['items'] ?? [])->flatMap(fn ($item) => $item['details'] ?? [])->pluck('uuid')->all();
        $answers = $validated['details'] ?? [];
        foreach (array_keys($answers) as $detailUuid) {
            if (!in_array($detailUuid, $allowedDetails, true)) {
                throw ValidationException::withMessages(['details' => 'Jawapan SOW mengandungi butiran yang tidak sah.']);
            }
        }

        $normalized = [];
        foreach ($allowedDetails as $detailUuid) {
            $answer = $answers[$detailUuid]['pematuhan'] ?? null;
            $cadangan = trim((string) ($answers[$detailUuid]['cadangan'] ?? ''));
            $normalized[$detailUuid] = [
                'pematuhan' => $answer,
                'cadangan' => $cadangan !== '' ? $cadangan : null,
            ];
        }

        if ($validated['action'] === 'submit') {
            $hasUnansweredDetails = collect($allowedDetails)->contains(function (string $detailUuid) use ($answers) {
                return !in_array($answers[$detailUuid]['pematuhan'] ?? null, ['yes', 'no'], true);
            });

            if (!$allowedDetails || $hasUnansweredDetails) {
                throw ValidationException::withMessages(['details' => 'Sila jawab Ya atau Tidak untuk setiap butiran SOW sebelum menghantar.']);
            }
        }

        $isSubmitted = $validated['action'] === 'submit';
        $record = TenderVendorDokumenResponse::query()->firstOrNew([
            'tender_id' => $tender->id,
            'vendor_id' => $vendorId,
            'checklist_item_uuid' => $checklistItem['uuid'],
        ]);
        if (!$record->exists) {
            $record->uuid = (string) Str::uuid();
        }
        $record->fill([
            'section' => 'technical',
            'response_type' => 'sow',
            'payload' => ['details' => $normalized],
            'status' => $isSubmitted ? 'submitted' : 'draft',
            'updated_by' => auth()->id(),
        ])->save();

        $legacyTender = \App\Tender::query()->findOrFail($tender->id);
        $statusService = app(OnlineFormStatusService::class);
        $answeredCount = collect($allowedDetails)->filter(fn (string $detailUuid) => in_array(
            $answers[$detailUuid]['pematuhan'] ?? null,
            ['yes', 'no'],
            true
        ))->count();
        $summary = ['text' => $answeredCount . ' daripada ' . count($allowedDetails) . ' butiran SOW dijawab'];
        if ($isSubmitted) {
            $statusService->markSubmitted($legacyTender, $vendorId, 'skop_kerja', $summary);
        } else {
            $statusService->markDraft($legacyTender, $vendorId, 'skop_kerja', $summary);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $isSubmitted ? 'Jawapan SOW berjaya dihantar.' : 'Draf jawapan SOW berjaya disimpan.',
                'redirect_url' => $isSubmitted ? $this->vendorFormReturnUrl($tender) : null,
            ]);
        }

        return $this->vendorFormRedirect(
            $request,
            $tender,
            $isSubmitted ? 'Jawapan SOW berjaya dihantar.' : 'Draf jawapan SOW berjaya disimpan.',
            'success'
        );
    }

    private function loadSowChecklistItem(string $tenderUuid): ?array
    {
        try {
            $response = StosBackendClient::http()->get(StosBackendClient::apiUrl('technical-checklists/' . $tenderUuid));
        } catch (Throwable $exception) {
            Log::warning('SkopKerjaController: failed to load SOW checklist item', [
                'tender_uuid' => $tenderUuid,
                'exception' => $exception->getMessage(),
            ]);
            abort(502, 'Senarai semak teknikal tidak dapat dimuatkan.');
        }

        if (!$response->successful()) {
            abort($response->status() === 404 ? 404 : 502, 'Senarai semak teknikal tidak dapat dimuatkan.');
        }

        foreach (($response->json('data.items') ?? []) as $item) {
            $actionUrl = $item['standard_item']['action_url'] ?? $item['action_url'] ?? null;
            $title = strtolower(trim((string) ($item['title'] ?? '')));
            if ($actionUrl === '/skop-kerja' || (str_contains($title, 'skop kerja') && str_contains($title, 'sow'))) {
                return $item;
            }
        }

        return null;
    }

    private function findTenderWithCategory(string $tenderUuid): Tender
    {
        return Tender::with('tenderer')
            ->leftJoin('ref_kategori_jenis_perolehans as k', 'k.id', '=', 'tenders.kategori_perolehan_id')
            ->select('tenders.*', 'k.name as kategori_perolehan_name')
            ->where('tenders.uuid', $tenderUuid)
            ->firstOrFail();
    }
}
