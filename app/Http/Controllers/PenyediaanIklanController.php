<?php

namespace App\Http\Controllers;

use App\Models\PenyediaanIklan;
use App\Models\Ref\RefState;
use App\Services\PenyediaanIklanService;
use App\Services\StosBackendClient;
use App\Services\StosTenderChecklistSync;
use App\Services\TenderIklanDokumenService;
use App\Support\PenyediaanIklanAccess;
use App\Support\TenderProcessStatus;
use App\Support\TenderDokumenPresenter;
use App\Support\TenderListingFilters;
use App\Support\TenderReviewPresenter;
use App\Tender;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PenyediaanIklanController extends Controller
{
    public function __construct(
        protected StosBackendClient $stos,
        protected PenyediaanIklanService $penyediaanIklanService,
        protected StosTenderChecklistSync $checklistSync,
        protected TenderIklanDokumenService $iklanDokumenService
    ) {
        $this->middleware(function ($request, $next) {
            if (! PenyediaanIklanAccess::canOpenMenu(auth()->user())) {
                return $this->_access_denied();
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $query = Tender::query()
            ->with('tenderer')
            ->orderByDesc('id');

        PenyediaanIklanAccess::scopeEditable($query);
        PenyediaanIklanAccess::scopeVisible($query, auth()->user());

        TenderListingFilters::apply($query, $request);

        if ($request->filled('status') && $request->input('status') !== 'penyediaan_iklan') {
            $query->whereRaw('1 = 0');
        }

        $tenders = $query
            ->get()
            ->map(function ($tender) {
                return [
                    'id' => $tender->id,
                    'no_tender' => $tender->no_tender ?: $tender->ref_number ?: (string) $tender->id,
                    'tajuk' => $tender->name ?: '-',
                    'ptj' => $tender->tenderer?->name ?? '-',
                    'status_label' => (int) $tender->status_process_id === TenderProcessStatus::PENYEDIAAN_IKLAN
                        ? 'Menunggu Siar'
                        : 'Penyediaan Iklan',
                    'show_url' => route('penyediaanIklan.show', $tender->id),
                ];
            });

        return view('newModule.penyediaanIklan.list', compact('tenders'));
    }

    public function show(Tender $tender)
    {
        if (! PenyediaanIklanAccess::isEditable($tender)) {
            /** @var \Illuminate\Http\RedirectResponse $redirect */
            $redirect = redirect()->route('penyediaanIklan.index');
            return $redirect->with('error', 'Tender ini telah disiarkan atau tidak lagi dalam peringkat Penyediaan Iklan.');
        }

        if (! PenyediaanIklanAccess::canManage(auth()->user(), $tender)) {
            return $this->_access_denied();
        }

        $country_states = RefState::where('display_status', 1)->get();
        $stored = $this->penyediaanIklanService->getForTender($tender);
        $meta = $stored['meta'];
        $penyediaanIklan = $stored['penyediaan_iklan'];

        // Prefer local DB when a record exists. STOS is only a fallback for tenders
        // with no local draft yet — otherwise empty STOS meta would hide saved data.
        if ($this->stos->isConfigured() && $penyediaanIklan === null) {
            try {
                $response = $this->stos->getPenyediaanIklan($tender->id);
                if ($response->successful()) {
                    $body = $response->json();
                    $meta = $body['data']['meta'] ?? $meta;
                    $penyediaanIklan = $body['data']['penyediaan_iklan'] ?? $penyediaanIklan;
                }
            } catch (\Throwable $e) {
                Log::warning('STOS get penyediaan-iklan failed, using local data', [
                    'tender_id' => $tender->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $tender->load(['tenderer', 'codes.code', 'creator.organizationunit', 'officer.organizationunit', 'siteVisits', 'kaedahDokumen', 'iklanDokumens']);
        $this->checklistSync->syncForTenderOnView($tender);
        $tenderReview = TenderReviewPresenter::for($tender);
        $tenderDokumen = TenderDokumenPresenter::for($tender);
        $pegawaiPilihan = $this->pegawaiPilihanForTender($tender);

        if (empty($meta['kelulusan'])) {
            $meta['kelulusan'] = PenyediaanIklan::defaultKelulusan();
        } else {
            $meta['kelulusan'] = PenyediaanIklan::normalizeKelulusanRows(
                is_array($meta['kelulusan']) ? $meta['kelulusan'] : []
            );
        }

        // Re-hydrate pegawai1 from creator after any STOS overlay.
        $meta['pegawai'] = $this->penyediaanIklanService->normalizePegawaiMeta($meta['pegawai'] ?? [], $tender);

        return view('newModule.penyediaanIklan.index', compact(
            'tender',
            'country_states',
            'meta',
            'penyediaanIklan',
            'tenderReview',
            'tenderDokumen',
            'pegawaiPilihan'
        ));
    }

    /**
     * Browser address-bar / refresh hits on POST-only write URLs.
     * Without this, Laravel returns the Symfony "405 Method Not Allowed" Oops page.
     */
    public function redirectFromWriteUrl(Tender $tender)
    {
        return redirect()
            ->route('penyediaanIklan.show', $tender)
            ->with('info', 'Sila gunakan butang Simpan / Terbitkan pada borang untuk menyimpan maklumat iklan.');
    }

    public function simpan(Request $request, Tender $tender)
    {
        return $this->persist($request, $tender, false);
    }

    public function hantar(Request $request, Tender $tender)
    {
        return $this->persist($request, $tender, true);
    }

    protected function persist(Request $request, Tender $tender, bool $submit)
    {
        try {
            if (! PenyediaanIklanAccess::isEditable($tender)) {
                return $this->respondError($request, 'Tender telah disiarkan atau tidak lagi boleh dikemaskini dalam Penyediaan Iklan.', 422);
            }

            if (! PenyediaanIklanAccess::canManage(auth()->user(), $tender)) {
                return $this->_access_denied();
            }

            $emailCheck = Validator::make($request->all(), ['pegawai2_emel' => 'nullable|email:filter']);
            if (! $request->filled('pegawai2_user_id') && $emailCheck->fails()) {
                return $this->respondError($request, 'E-mel Pegawai Bertanggungjawab 2 tidak sah.', 422);
            }

            // Build payload once inside try so upload/NAS failures return a clear message
            // instead of Laravel's generic JSON {"message":"Server Error"}.
            [$record, $payload, $iklanDokumenRows] = DB::transaction(function () use ($request, $tender, $submit) {
                $lockedTender = Tender::query()
                    ->whereKey($tender->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! PenyediaanIklanAccess::canManage(auth()->user(), $lockedTender)) {
                    throw ValidationException::withMessages([
                        'tender' => 'Tender telah disiarkan atau tidak lagi boleh dikemaskini dalam Penyediaan Iklan.',
                    ]);
                }

                $payload = $this->buildPayload($request, $lockedTender->id);
                $iklanDokumenRows = null;
                if ($lockedTender->usesIklanDokumen() && $request->has('iklan_dokumen_present')) {
                    $iklanDokumenRows = $this->iklanDokumenService->sync($lockedTender, $request);
                }

                $record = $this->penyediaanIklanService->save($lockedTender, $payload, $submit);

                return [$record, $payload, $iklanDokumenRows];
            });

            if ($this->stos->isConfigured()) {
                try {
                    $response = $submit
                        ? $this->stos->submitPenyediaanIklan($tender->id, $payload)
                        : $this->stos->savePenyediaanIklan($tender->id, $payload);

                    if (! $response->successful()) {
                        try {
                            Log::warning('STOS penyediaan-iklan sync failed (saved locally)', [
                                'tender_id' => $tender->id,
                                'status' => $response->status(),
                                'message' => $response->json('message'),
                            ]);
                        } catch (\Throwable) {
                            // Never let logging failure mask a successful local save.
                        }
                    }
                } catch (\Throwable $e) {
                    try {
                        Log::warning('STOS penyediaan-iklan sync failed (saved locally)', [
                            'tender_id' => $tender->id,
                            'error' => $e->getMessage(),
                        ]);
                    } catch (\Throwable) {
                        // ignore
                    }
                }
            }

            $message = $submit
                ? 'Penyediaan iklan berjaya dihantar.'
                : 'Penyediaan iklan berjaya disimpan.';

            $meta = is_array($record->meta) ? $record->meta : [];
            $iklanMeta = is_array($meta['iklan'] ?? null) ? $meta['iklan'] : [];

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'redirect' => $submit
                        ? route('tenders.index')
                        : route('penyediaanIklan.show', $tender->id) . '?tab=iklan',
                    // Authoritative post-save state for Dokumen Meja Terkawal (optional
                    // documents). The frontend uses this to refresh its hidden
                    // existing_path/upload_id fields and clear used file inputs, so a
                    // subsequent Simpan/Next-step save doesn't silently re-upload the same
                    // file and orphan (delete) the document it just created.
                    'dokumen_sokongan' => $iklanMeta['dokumen_sokongan'] ?? [],
                    'taklimat' => $iklanMeta['taklimat'] ?? [],
                    'iklan_dokumen' => $iklanDokumenRows,
                ]);
            }

            $redirectUrl = $submit
                ? route('tenders.index')
                : route('penyediaanIklan.show', $tender->id) . '?tab=iklan';

            /** @var \Illuminate\Http\RedirectResponse $redirect */
            $redirect = redirect()->to($redirectUrl);
            return $redirect->with('success', $message);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Data tidak sah.';

            return $this->respondError($request, $message, 422);
        } catch (\Throwable $e) {
            try {
                Log::error('Penyediaan iklan persist failed', [
                    'tender_id' => $tender->id,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);
            } catch (\Throwable) {
                // ignore unwritable log
            }

            return $this->respondError(
                $request,
                'Ralat sistem: ' . ($e->getMessage() !== '' ? $e->getMessage() : class_basename($e)),
                500
            );
        }
    }

    protected function buildPayload(Request $request, int $tenderId): array
    {
        $kelulusan = $this->parseKelulusan($request, $tenderId);

        $existing = PenyediaanIklan::query()->where('tender_id', $tenderId)->first();
        $existingIklan = is_array($existing?->meta) ? ($existing->meta['iklan'] ?? []) : [];

        $taklimat = $existingIklan['taklimat'] ?? [];
        if ($request->filled('taklimat_rows')) {
            $decoded = json_decode($request->input('taklimat_rows'), true);
            if (is_array($decoded)) {
                $taklimat = $decoded;
            }
        }

        $districtRules = [];
        $districtIds = (array) $request->input('district_id_new', []);
        $stateIds = (array) $request->input('state_id_new', []);
        foreach ($districtIds as $idx => $districtId) {
            if ($districtId === '' || $districtId === null) {
                continue;
            }
            $districtRules[] = [
                'district_id' => $districtId,
                'state_id' => $stateIds[$idx] ?? '0',
            ];
        }

        return [
            'kelulusan' => $kelulusan,
            '_sync_dokumen_meja' => $request->has('dokumen_meja'),
            'iklan' => [
                'tarikh_iklan' => $request->input('tarikh_iklan'),
                'masa_iklan' => $this->normalizeTimeInput($request->input('masa_iklan')),
                'tarikh_tutup' => $request->input('tarikh_tutup'),
                // Always store 24h H:i — STOS used to concat raw "12:00 PM" into
                // submission_datetime and MySQL 500'd the sync after a local save.
                'masa_tutup' => $this->normalizeTimeInput($request->input('masa_tutup')) ?: '12:00',
                'tarikh_jual' => $request->input('tarikh_jual'),
                'tempoh_iklan' => $request->input('tempoh_iklan'),
                'tempoh_sah_laku' => $request->input('tempoh_sah_laku'),
                'sah_laku_tamat' => $request->input('sah_laku_tamat'),
                'kebenaran_khas' => $request->boolean('kebenaran_khas'),
                'syarat_tender' => $request->input('syarat_tender'),
                'taklimat' => $taklimat,
                'syarat' => [
                    'only_selangor' => $request->input('only_selangor'),
                    'only_bumiputera' => $request->boolean('only_bumiputera'),
                    'invitation' => $request->boolean('invitation'),
                    'only_advertise' => $request->boolean('only_advertise'),
                    'district_list_rule' => $districtRules,
                ],
                'dokumen_sokongan' => $request->has('dokumen_meja')
                    ? $this->parseDokumenMejaTerkawal(
                        $request,
                        $tenderId,
                        $existingIklan['dokumen_sokongan'] ?? []
                    )
                    : ($existingIklan['dokumen_sokongan'] ?? []),
            ],
            'pegawai' => $this->buildPegawaiPayload($request, $tenderId),
        ];
    }

    /**
     * Normalize time fields to 24h H:i for storage and STOS sync.
     * Accepts "12:00", "12:00:00", and display forms like "12:00 PM".
     */
    protected function normalizeTimeInput(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $value)) {
            [$hour, $minute] = array_map('intval', explode(':', $value));

            return sprintf('%02d:%02d', $hour, $minute);
        }

        try {
            return Carbon::parse($value)->format('H:i');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function buildPegawaiPayload(Request $request, int $tenderId): array
    {
        $tender = Tender::query()->with(['creator.organizationunit'])->find($tenderId);

        return $this->penyediaanIklanService->normalizePegawaiMeta([
            'pegawai1' => [
                'nama' => $request->input('pegawai1_nama'),
                'emel' => $request->input('pegawai1_emel'),
                'tel' => $request->input('pegawai1_tel'),
                'jabatan' => $request->input('pegawai1_jabatan'),
            ],
            'pegawai2' => $this->resolvePegawai2FromRequest($request),
        ], $tender);
    }

    protected function resolvePegawai2FromRequest(Request $request): array
    {
        $userId = $request->input('pegawai2_user_id') ?: $request->input('pegawai2_nama');
        $tel = trim((string) $request->input('pegawai2_tel', ''));
        $jabatan = trim((string) $request->input('pegawai2_jabatan', ''));
        $emel = trim((string) $request->input('pegawai2_emel', ''));

        if ($userId !== null && $userId !== '' && ctype_digit((string) $userId)) {
            $user = User::query()->find((int) $userId);
            if ($user) {
                return [
                    'user_id' => (int) $user->id,
                    'nama' => $user->name,
                    'emel' => $emel !== '' ? $emel : ($user->email ?? ''),
                    'tel' => $tel !== '' ? $tel : ($user->tel ?? ''),
                    'jabatan' => $jabatan !== '' ? $jabatan : ($user->department ?? ''),
                ];
            }
        }

        $nama = trim((string) $request->input('pegawai2_nama', ''));
        if ($nama === '' && $emel === '' && $tel === '' && $jabatan === '') {
            return [
                'user_id' => null,
                'nama' => '',
                'emel' => '',
                'tel' => '',
                'jabatan' => '',
            ];
        }

        return [
            'user_id' => null,
            'nama' => $nama,
            'emel' => $emel,
            'tel' => $tel,
            'jabatan' => $jabatan,
        ];
    }

    protected function pegawaiPilihanForTender(Tender $tender): array
    {
        $orgId = $tender->organization_unit_id ?: Auth::user()?->organization_unit_id;

        if (! $orgId) {
            return [];
        }

        return User::query()
            ->where('organization_unit_id', $orgId)
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'tel', 'department'])
            ->map(fn (User $user) => [
                'id' => (int) $user->id,
                'nama' => $user->name,
                'email' => $user->email ?? '',
                'tel' => $user->tel ?? '',
                'jabatan' => $user->department ?? '',
            ])
            ->values()
            ->all();
    }

    protected function parseKelulusan(Request $request, int $tenderId): array
    {
        $fixedLabels = ['Kelulusan Berbelanja'];
        $catatans = (array) $request->input('kelulusan_catatan', []);
        $jenisDynamic = (array) $request->input('kelulusan_jenis', []);
        $files = (array) $request->file('kelulusan_dokumen', []);

        $rows = [];

        foreach ($fixedLabels as $i => $label) {
            $existingPath = $request->input("kelulusan_existing_dokumen.{$i}");
            $dokumen = $this->resolveKelulusanFile(
                $this->validKelulusanUpload($files[$i] ?? null),
                $tenderId,
                is_string($existingPath) ? $existingPath : null,
                $request->input("kelulusan_existing_name.{$i}")
            );

            $rows[] = [
                'jenis' => $label,
                'is_fixed' => true,
                'catatan' => $catatans[$i] ?? null,
                'dokumen' => $dokumen,
            ];
        }

        $dynamicOffset = count($fixedLabels);
        foreach ($jenisDynamic as $j => $jenis) {
            $idx = $dynamicOffset + $j;
            $existingPath = $request->input("kelulusan_existing_dokumen.{$idx}");
            $dokumen = $this->resolveKelulusanFile(
                $this->validKelulusanUpload($files[$idx] ?? null),
                $tenderId,
                is_string($existingPath) ? $existingPath : null,
                $request->input("kelulusan_existing_name.{$idx}")
            );

            $rows[] = [
                'jenis' => trim((string) $jenis),
                'is_fixed' => false,
                'catatan' => $catatans[$idx] ?? null,
                'dokumen' => $dokumen,
            ];
        }

        return PenyediaanIklan::normalizeKelulusanRows($rows);
    }

    protected function validKelulusanUpload(mixed $file): ?UploadedFile
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return null;
        }

        return $file;
    }

    protected function resolveKelulusanFile(?UploadedFile $file, int $tenderId, ?string $existingPath, mixed $existingName = null): ?array
    {
        if ($file instanceof UploadedFile) {
            return $this->storeKelulusanUpload($file, $tenderId);
        }

        if ($existingPath) {
            $name = trim((string) $existingName);

            return [
                'path' => $existingPath,
                'original_name' => $name !== '' ? $name : basename($existingPath),
                'url' => \App\Support\AttachmentStorage::browserUrl($existingPath),
            ];
        }

        return null;
    }

    protected function storeKelulusanUpload(UploadedFile $file, int $tenderId): array
    {
        $dir = public_path("uploads/penyediaan-iklan/{$tenderId}/kelulusan");
        // Local disk only — remote/SFTP writes via AttachmentStorage and must not mkdir here.
        if (! \App\Support\AttachmentStorage::isRemote() && ! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $name = Str::uuid() . '.' . $file->getClientOriginalExtension();
        \App\Support\AttachmentStorage::moveUploadedFile($file, $dir, $name);
        $relative = "uploads/penyediaan-iklan/{$tenderId}/kelulusan/{$name}";

        return [
            'path' => $relative,
            'original_name' => $file->getClientOriginalName(),
            'url' => \App\Support\AttachmentStorage::browserUrl($relative),
        ];
    }

    protected function parseDokumenMejaTerkawal(Request $request, int $tenderId, array $existingDocs): array
    {
        $rows = (array) $request->input('dokumen_meja', []);
        $existingByUploadId = collect($existingDocs)
            ->filter(fn ($doc) => ! empty($doc['upload_id']))
            ->keyBy('upload_id');
        $existingByPath = collect($existingDocs)->keyBy('path');
        $result = [];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $nama = trim((string) ($row['nama'] ?? ''));
            $existingPath = trim((string) ($row['existing_path'] ?? ''));
            $uploadId = $row['upload_id'] ?? null;
            $file = $request->file("dokumen_meja.{$index}.file");

            if ($file instanceof UploadedFile) {
                $stored = $this->storeMejaTerkawalFile($file, $tenderId);
                $stored['nama'] = $nama !== '' ? $nama : $stored['original_name'];
                if ($uploadId) {
                    $stored['upload_id'] = (int) $uploadId;
                }
                $result[] = $stored;
                continue;
            }

            // Dokumen ini optional — jangan biarkan ia tercicir secara senyap. Utamakan
            // padanan melalui upload_id (stabil) berbanding string path (rapuh, boleh
            // tak sepadan akibat isu format/timing) supaya dokumen sedia ada yang tidak
            // disentuh tidak dianggap "orphan" dan dipadam pada simpanan seterusnya.
            $doc = null;
            if ($uploadId && $existingByUploadId->has($uploadId)) {
                $doc = $existingByUploadId->get($uploadId);
            } elseif ($existingPath !== '' && $existingByPath->has($existingPath)) {
                $doc = $existingByPath->get($existingPath);
            }

            if ($doc !== null) {
                $doc['nama'] = $nama !== '' ? $nama : ($doc['nama'] ?? $doc['original_name'] ?? '');
                if ($uploadId) {
                    $doc['upload_id'] = (int) $uploadId;
                }
                $result[] = $doc;
            }
        }

        return array_values($result);
    }

    protected function storeMejaTerkawalFile(UploadedFile $file, int $tenderId): array
    {
        $dir = public_path("uploads/penyediaan-iklan/{$tenderId}/sokongan");
        // Local disk only — remote/SFTP writes via AttachmentStorage and must not mkdir here.
        if (! \App\Support\AttachmentStorage::isRemote() && ! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension === '') {
            $extension = pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION);
        }
        if ($extension === '') {
            $extension = \App\Upload::extensionFromMime((string) $file->getMimeType()) ?: 'pdf';
        }

        $name = Str::uuid() . '.' . strtolower($extension);
        \App\Support\AttachmentStorage::moveUploadedFile($file, $dir, $name);
        $relative = "uploads/penyediaan-iklan/{$tenderId}/sokongan/{$name}";

        return [
            'path' => $relative,
            'original_name' => $file->getClientOriginalName(),
            'url' => \App\Support\AttachmentStorage::browserUrl($relative),
        ];
    }

    protected function respondError(Request $request, string $message, int $status)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }

        return back()->withInput()->with('error', $message);
    }
}
