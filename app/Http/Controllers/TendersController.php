<?php

namespace App\Http\Controllers;

use App\Approval;
use App\Gateway;
use App\Jobs\GenerateEligible;
use App\Jobs\SendTenderInviteEmails;
use App\Models\ExceptionTender;
use App\Models\OrganizationUnit;
use App\Models\Ref\RefKaedahDokumen;
use App\Models\Ref\RefState;
use App\Models\RejectTemplate;
use App\Models\Upload;
use App\Tender;
use App\TenderEligible;
use App\TenderHistory;
use App\TenderInvite;
use App\TenderVendor;
use App\TenderVisit;
use App\TenderVisitor;
use App\Traits\Helper;
use App\Transaction;
use App\User;
use App\Vendor;
use Carbon\Carbon;
use DB;
use Datatables;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\StosBackendClient;
use App\Support\TenderProcessStatus;
use App\Http\Controllers\Concerns\RestrictsTenderByRole;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mail;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Log;

class TendersController extends Controller
{
	use Helper;
	use RestrictsTenderByRole;
	/**
	 * Display a listing of tenders
	 *
	 * @return Response
	 */
	public function index(Request $request)
	{
		if ($request->ajax()) {

			$tenders = Tender::orderBy('submission_datetime', 'desc');

			if (auth()->check() && !auth()->user()->hasRole('Vendor')) {
				$tenders = $this->applyOwnAgencyScope($tenders);
			}

			if (!auth()->check() || auth()->user()->hasRole('Vendor'))
				$tenders = $tenders->forPublic()->published()->advertised()->open();

			$tenders = $tenders->select([
				'tenders.id',
				'tenders.uuid',
				'tenders.name',
				'tenders.ref_number',
				'tenders.no_tender',
				'tenders.organization_unit_id',
				'tenders.document_start_date',
				'tenders.submission_datetime',
				'tenders.price',
				'tenders.approver_id',
				'tenders.invitation',
				'tenders.publish_prices',
				'tenders.publish_winner',
				'tenders.briefing_required',
				'tenders.briefing_datetime',
				'tenders.briefing_address',
				'tenders.tender_peringkat',
				'tenders.kaedah_dokumen_id',
				// Lajur untuk label status (TenderStatusPresenter) — elak status dianggap 0.
				'tenders.type',
				'tenders.status_process_id',
				'tenders.only_advertise',
				'tenders.advertise_stop_date',
				'tenders.is_ebidding',
				'tenders.ebidding_process_stage_id',
				'tenders.created_at',
			])->with('kaedahDokumen');

			if ($request->filled('filter_no_tender')) {
				$filterNoTender = trim((string) $request->input('filter_no_tender'));
				$tenders->where(function ($query) use ($filterNoTender) {
					$query->where('tenders.no_tender', 'like', '%' . $filterNoTender . '%')
						->orWhere('tenders.ref_number', 'like', '%' . $filterNoTender . '%');
				});
			}

			if ($request->filled('filter_tajuk')) {
				$filterTitle = trim((string) $request->input('filter_tajuk'));
				$tenders->where('tenders.name', 'like', '%' . $filterTitle . '%');
			}

			if ($request->filled('filter_status')) {
				$filterStatus = mb_strtolower(trim((string) $request->input('filter_status')));
				if ($filterStatus === 'belum_disiarkan') {
					$tenders->where(function ($query) {
						$query->whereNull('tenders.approver_id')
							->orWhere('tenders.approver_id', 0);
					});
				}
			}

			if ($request->filled('filter_tarikh')) {
				$inputDate = trim((string) $request->input('filter_tarikh'));
				$filterDate = null;
				foreach (['d/m/Y', 'Y-m-d'] as $dateFormat) {
					try {
						$parsedDate = Carbon::createFromFormat('!' . $dateFormat, $inputDate);
						if ($parsedDate && $parsedDate->format($dateFormat) === $inputDate) {
							$filterDate = $parsedDate->format('Y-m-d');
							break;
						}
					} catch (\Throwable $th) {
						// Try the next accepted date format.
					}
				}

				if ($filterDate !== null) {
					$tenders->where(function ($query) use ($filterDate) {
						$query->whereDate('tenders.document_start_date', $filterDate)
							->orWhereDate('tenders.submission_datetime', $filterDate);
					});
				} else {
					$tenders->whereRaw('1 = 0');
				}
			}

			$tenders = $tenders->orderBy('created_at', 'desc');
			$datatable = Datatables::of($tenders)
				->filterColumn('name', function ($query, $keyword) {
					$sql = "CONCAT(name,'-',COALESCE(NULLIF(no_tender,''),ref_number)) like ?";
					$query->whereRaw($sql, ["%{$keyword}%"]);
				})
				->editColumn('name', function ($tender) {
					$string   = [];
				$agencyName = html_entity_decode((string) $tender->tenderer->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$string[] = (auth()->check() && !auth()->user()->hasRole('Vendor') && $tender->invitation ? '<i class="fa fa-lock"></i> ' : '') . "<strong><u>" . e($agencyName) . "</u></strong>";
					$string[] = "<small>" . e($tender->displayNoTender()) . "</small>";
				$string[] = "<a class=\"table-tender-title\" href=\"" . e(action('TendersController@show', $tender->id)) . "\">" . e($tender->name) . "</a>";

					if ($tender->briefing_required) {
						$string[] = '';
						$string[] = '<span class="glyphicon glyphicon-bullhorn"></span> <b><u><small>Kehadiran Taklimat Diwajibkan</small></u></b>';
						$string[] = Carbon::parse($tender->briefing_datetime)->format('j M Y H:i');
						$string[] = nl2br(e($tender->briefing_address));
					}

					if (count($tender->siteVisits) > 0) {
						$string[] = '';
						$string[] = '<span class="glyphicon glyphicon-road"></span> <b><u><small>Lawatan Tapak</small></u></b>';

						foreach ($tender->siteVisits->sortBy('id') as $visit) {
							$string[] = '';
							$string[] = \Carbon\Carbon::parse($visit->datetime)->format('j M Y H:i');
							$visitAddress = html_entity_decode((string) $visit->address, ENT_QUOTES | ENT_HTML5, 'UTF-8');
							$string[] = nl2br(e($visitAddress));

							if ($visit->required) {
								$string[] = '<small><span class="glyphicon glyphicon-ok"></span> Wajib Hadir</small>';
							}
						}
					}

					return implode('<br>', $string);
				})
				->editColumn('document_start_date', function ($tender) {
					return \Carbon\Carbon::parse($tender->document_start_date)->format('j M Y');
				})
				->editColumn('submission_datetime', function ($tender) {
					return \Carbon\Carbon::parse($tender->submission_datetime)->format('j M Y');
				})
				->editColumn('approver_id', function ($tender) {
					return \App\Support\TenderStatusPresenter::html($tender);
				})
				->addColumn('actions', function ($tender) {
					return \App\Support\CommitteeAction::button($tender);
				})
				->removeColumn('id')
				->removeColumn('ref_number')
				->removeColumn('no_tender')
				->removeColumn('organization_unit_id')
				->removeColumn('invitation')
				->removeColumn('publish_winner')
				->removeColumn('briefing_required')
				->removeColumn('briefing_datetime')
				->removeColumn('briefing_address')
				->removeColumn('publish_prices')
				->removeColumn('tender_peringkat')
				->removeColumn('kaedah_dokumen_id')
				->removeColumn('type')
				->removeColumn('status_process_id')
				->removeColumn('only_advertise')
				->removeColumn('advertise_stop_date')
				->removeColumn('is_ebidding')
				->removeColumn('ebidding_process_stage_id')
				->removeColumn('created_at');

			if (!auth()->check() || auth()->user()->hasRole('Vendor')) $datatable = $datatable->removeColumn('approver_id');

			return $datatable
				->rawColumns(['name', 'document_start_date', 'submission_datetime', 'price', 'approver_id', 'actions'])
				->make();
		}

		return view('tenders.index', ['pendingExceptions' => ExceptionTender::pendingTenders()]);
	}

	/**
	 * Show the form for creating a new tender
	 *
	 * @return Response
	 */
	public function create(Request $request)
	{
		if ($request->ajax()) {
			return $this->_ajax_denied($request);
		}
		if (!Tender::canCreate()) {
			return $this->_access_denied();
		}


		$organizations = OrganizationUnit::all();
		$country_states = RefState::where('display_status', 1)->get();

		return view('tenders.create', compact('country_states', 'organizations'));
	}

	/**
	 * Store a newly created tender in storage.
	 *
	 * @return Response
	 */
	public function store(Request $request)
	{

		if (!Tender::canCreate()) {
			return $this->_access_denied();
		}

		$data = $request->all();
		$user = auth()->user();

		$data['advertise_start_date'] = Carbon::parse($data['advertise_start_date'])->format('Y-m-d');
		$data['advertise_stop_date']  = Carbon::parse($data['advertise_stop_date'])->format('Y-m-d');
		$data['document_start_date']  = Carbon::parse($data['document_start_date'])->format('Y-m-d');
		$data['document_stop_date']   = Carbon::parse($data['document_stop_date'])->format('Y-m-d');
		$data['submission_datetime']  = Carbon::parse($data['submission_datetime'])->format('Y-m-d 12:00:00');
		$data['creator_id']           = $user->id;
		if (!array_key_exists('allow_exception', $data))
			$data['allow_exception']  = 0;

		if (isset($data['briefing_datetime']) && !empty($data['briefing_datetime'])) {
			$data['briefing_datetime'] = Carbon::parse($data['briefing_datetime'])->format('Y-m-d H:i:s');
		} else {
			$data['briefing_datetime'] = null;
			$data['briefing_address']  = null;
		}

		if (isset($data['organization_unit_id']) && auth()->user()->hasRole('Admin')) {
			$data['organization_unit_id'] = $data['organization_unit_id'];
		} else {
			$data['organization_unit_id'] = $user->organizationunit->id;
		}

		if (!isset($data['district_id']) || $data['district_id'] == 0) $data['district_id'] = null;
		if (isset($data['district_id']) && empty($data['district_id'])) unset($data['district_id']);

		$district_list = $request->district_id_new ?? [];
		$state_list = $request->state_id_new ?? [];
		$district_list_rule = [];


		if (count($district_list) > 0) {
			foreach ($district_list as $idx => $input_district_id) {
				$state_id = isset($state_list[$idx]) ? $state_list[$idx] : "0";

				$district_list_rule[] = array(
					"district_id" => $input_district_id,
					"state_id" => $state_id,
				);
			}
		}

		if ($data["only_selangor"] != 3) {
			$data["district_list_rule"] = json_encode($district_list_rule);
		} else {
			$data["district_list_rule"] = json_encode(array());
		}


		Tender::setRules('store');
		$tender = new Tender;
		$tender->fill($data);
		$tender->status_process_id = 1;

		if (!$tender->save()) {
			return $this->_validation_error($tender);
		}

		/* update creator information */
		$user_update = User::find($user->id);
		$user_update->tel = $data['default_tel'];
		$user_update->department = $data['default_department'];
		$user_update->save();

		if ($data['officer_id'] != '') {
			/* update officer information */
			$user_update = User::find($data['officer_id']);
			$user_update->tel = $data['tel'];
			$user_update->department = $data['department'];
			$user_update->save();
		}

		$tender->updateTender(false);

		// Log tender creation (model event should handle this, but adding explicit log as backup)
		TenderHistory::log($tender->id, 'create');

		if ($request->ajax()) {
			return response()->json($tender, 201);
		}

		return redirect('tenders/' . $tender->id)->with('success', $this->created_message);
	}

	/**
	 * Show the form for creating a new tender (Version 3.0)
	 *
	 * @return Response
	 */
	public function createNew(Request $request)
	{
		if (!auth()->check()) {
			return $this->_access_denied();
		}

		$user = auth()->user();

		if (! $this->canCreateTenderOrSebutHarga($user)) {
			return $this->_access_denied();
		}

		$organizations = OrganizationUnit::all();
		$country_states = RefState::where('display_status', 1)->get();

		// Fetch reference data for new fields
		$kaedahPerolehan = \App\Models\Ref\RefKaedahPerolehan::whereNotIn('name', ['Pembelian Terus', 'Lantikan Terus'])->get();
		$kategoriPerolehan = \App\Models\Ref\RefKategoriJenisPerolehan::all();
		$jenisTender = \App\Models\Ref\RefTypeOfTender::all();
		$jenisKontrak = \App\Models\Ref\RefTypeOfContract::all();
		$typePerolehan = \App\Models\Ref\RefTypeOfPerolehan::all();
		$lokalitis = \App\Models\Ref\RefLokaliti::where('active', true)->get();
		$kaedahDokumen = $this->activeKaedahDokumenChoices();

		return view('tenders.cipta_tender', compact(
			'country_states',
			'organizations',
			'kaedahPerolehan',
			'kategoriPerolehan',
			'jenisTender',
			'jenisKontrak',
			'typePerolehan',
			'lokalitis',
			'kaedahDokumen'
		));
	}

	/**
	 * Store a newly created tender in storage (Version 3.0)
	 *
	 * @return Response
	 */
	public function storeNew(Request $request)
	{
		if (!auth()->check()) {
			return $this->_access_denied();
		}

		$user = auth()->user();

		if (! $this->canCreateTenderOrSebutHarga($user)) {
			return $this->_access_denied();
		}

		$rules = [
			'ref_number' => ['required', 'string', 'max:255'],
			'no_tender' => ['required', 'string', 'max:255'],
			'submission_key' => ['required', 'uuid'],
		];
		if ((string) $request->input('zon_lokasi', '0') === '1') {
			$rules += [
				'lokaliti_id' => ['required', 'integer', 'exists:ref_lokalitis,id'],
				'coverage_district_ids' => ['required', 'array', 'min:1'],
				'coverage_district_ids.*' => ['required', 'integer', 'distinct', Rule::in(Vendor::selangorDistrictIds())],
			];
		}

		$request->validate($rules, [
			'ref_number.required' => 'No. Rujukan Fail adalah wajib.',
			'no_tender.required' => 'No. Tender / Sebut Harga adalah wajib.',
			'submission_key.required' => 'Kunci penghantaran tidak sah. Sila muat semula borang.',
			'lokaliti_id.required' => 'Sila pilih Lokaliti Liputan.',
			'coverage_district_ids.required' => 'Sila pilih sekurang-kurangnya satu daerah liputan.',
		]);

		$duplicateTenderNumber = Tender::query()
			->where('ref_number', $request->input('ref_number'))
			->orWhere('no_tender', $request->input('no_tender'))
			->exists();

		if ($duplicateTenderNumber) {
			return redirect()->back()->withInput()->with(
				'duplicate_application_error',
				'No. Rujukan Fail atau No. Tender / Sebut Harga telah wujud dalam sistem. Sila gunakan nombor yang berbeza.'
			);
		}

		if ((string) $request->input('zon_lokasi', '0') === '1') {
			$lokalitiName = \App\Models\Ref\RefLokaliti::whereKey($request->input('lokaliti_id'))->value('name');
			if (strcasecmp(trim((string) $lokalitiName), 'Daerah Terpilih') !== 0) {
				return redirect()->back()->withInput()->withErrors([
					'lokaliti_id' => 'Lokaliti Liputan yang sah ialah Daerah Terpilih.',
				]);
			}
		}

		$idempotencyKey = $request->input('submission_key');

		$payload = $request->all();
		unset($payload['_token'], $payload['submission_key']);
		$payload['creator_id'] = $user->id;

		if (isset($payload['ptj_id']) && auth()->user()->hasRole('Admin')) {
			$payload['organization_unit_id'] = $payload['ptj_id'];
		} else {
			$payload['organization_unit_id'] = $user->organizationunit->id;
		}

		// Dikongsi dengan update(): kedua-dua skrin menghantar borang yang sama, jadi
		// penyusunan blok kod mesti identik. Dua salinan akan terpesong dan
		// menyebabkan tender yang dikemaskini menyimpan syarat kelayakan yang
		// berbeza daripada tender yang baru dicipta.
		$payload = $this->buildTenderCodePayload($payload);

		if ($denied = $this->rejectInvalidKategoriForKaedah($payload)) {
			return $denied;
		}

		$kaedahDokumen = $this->activeKaedahDokumen($payload);

		if (! $kaedahDokumen) {
			return redirect()->back()->withInput()
				->with('error', 'Sila pilih Kaedah Bayaran / Perolehan Dokumen yang sah.');
		}

		if ($denied = $this->rejectMissingLokasiPenghantaran($payload, $kaedahDokumen)) {
			return $denied;
		}

		$errorCheck = false;
		try {
			$stosClient = app(StosBackendClient::class);
			$response = $stosClient->createTender($payload, $idempotencyKey);

			if ($response->successful()) {
				$data = $response->json();
				$tenderId = (int) ($data['tender_id'] ?? 0);

				$kaedahDokumen = $this->activeKaedahDokumen($payload);
				$statusProcessId = TenderProcessStatus::statusAfterCiptaTender($kaedahDokumen);

				if ($tenderId > 0) {
					$localPatch = [
						'status_process_id' => $statusProcessId,
						'kaedah_dokumen_id' => $kaedahDokumen?->id,
						'advertise_start_date' => null,
						'advertise_stop_date' => null,
						'document_start_date' => null,
						'document_stop_date' => null,
						'submission_datetime' => null,
						'submission_location_address' => $this->lokasiPenghantaranForKaedah($payload, $kaedahDokumen),
					];

					Tender::query()->where('id', $tenderId)->update($localPatch);
				}

				Log::info(
					'Tender created via backend API',
					[
						'tender_id' => $tenderId,
						'ref_number' => $data['ref_number'] ?? null,
					]
				);

				if ($request->ajax()) {
					$data['status_process_id'] = $statusProcessId;
					$data['kaedah_dokumen_id'] = $kaedahDokumen?->id;

					return response()->json($data, 201);
				}

				if ($statusProcessId === TenderProcessStatus::penyediaanIklanListStatus()) {
					return redirect()
						->route('penyediaanIklan.show', $tenderId)
						->with('success', 'Tender berjaya dicipta');
				}

				return redirect('tender/' . $data['tender_id'])->with('success', 'Tender berjaya dicipta');
			} else {
				Log::error(
					'Backend API error',
					[
						'status' => $response->status(),
						'body' => $response->body()
					]
				);

				$errorCheck = true;
			}
		} catch (\Exception $e) {
			Log::error(
				'Failed to create tender via API',
				[
					'error' => $e->getMessage()
				]
			);

			$errorCheck = true;
		}

		if ($errorCheck) {
			return redirect()->route('ciptaTender')->withInput()->with('error', 'Gagal mencipta tender. Sila cuba lagi.');
		}
	}

	/**
	 * Display the specified tender.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function show(Request $request, $id)
	{
		$tender = Tender::with('codes')->with('siteVisits', 'creator', 'officer', 'kaedahDokumen', 'iklanDokumens')->findOrFail($id);
		if (auth()->check() && !auth()->user()->hasRole('Vendor')) {
			$this->assertOwnAgency($tender);
		}
		app(\App\Services\StosTenderChecklistSync::class)->syncForTenderOnView($tender);
		app(\App\Services\PenyediaanIklanService::class)->ensureMejaTerkawalSyncedForTender($tender);
		$pegawaiDisplay = \App\Support\TenderPegawaiPresenter::for($tender);
		$tenderDokumen = \App\Support\TenderDokumenPresenter::for($tender);
		$mejaTerkawal = \App\Support\TenderMejaTerkawalPresenter::for($tender);

		$organizationunit   = $tender->tenderer;
		$invites            = $tender->invites()->has('vendor')->get();
		$histories          = $tender->histories()->orderBy('created_at', 'desc')->get();
		$tender_winner = null;
		$tender_vendors	= $tender->participants;

		foreach ($tender_vendors as $tender_vendor) {
			if ($tender_vendor->winner == 1) {
				$tender_winner = $tender_vendor;
			}
		}

		$exception = null;

		if (auth()->check()) {
			$exception          = $tender->exceptions()->with('files')->where('vendor_id', auth()->user()->vendor_id)->orderBy('created_at', 'desc')->first();
		}

		$templates 			= RejectTemplate::where('applicable_2', 1)->get(['id', 'title', 'content']);

		if (!$tender->canShow()) {
			return $this->_access_denied();
		}
		if ($request->ajax()) {
			return response()->json($tender);
		}

		view()->share('global_ou', $tender->tenderer);

		if (!auth()->check()) {
			return view('tenders.guest.show', compact('tender', 'organizationunit', 'invites', 'histories', 'exception', 'templates', 'tender_winner', 'pegawaiDisplay', 'tenderDokumen', 'mejaTerkawal'));
		}

		if (auth()->user()->hasRole('Vendor')) {
			$vendorPurchase = null;
			$vendorSubmitted = false;
			if (auth()->user()->vendor_id) {
				$vendorPurchase = $tender->participants()
					->where('vendor_id', auth()->user()->vendor_id)
					->where('participate', 1)
					->orderByDesc('id')
					->first();
				$vendorSubmitted = $vendorPurchase ? (bool) $vendorPurchase->submitted : false;
			}

			return view('tenders.vendor.show', compact(
				'tender',
				'organizationunit',
				'invites',
				'histories',
				'exception',
				'templates',
				'tender_winner',
				'pegawaiDisplay',
				'tenderDokumen',
				'vendorPurchase',
				'vendorSubmitted',
				'mejaTerkawal'
			));
		}

		// dd($tender->validDocumentDate());
		return view('tenders.auth.show', compact('tender', 'organizationunit', 'invites', 'histories', 'exception', 'templates', 'tender_winner', 'pegawaiDisplay', 'tenderDokumen', 'mejaTerkawal'));
	}

	/**
	 * Render a continuous, print-friendly snapshot of the tender's current details.
	 */
	public function printTender(Request $request, $id)
	{
		$tender = Tender::with([
			'codes',
			'siteVisits',
			'creator.organizationunit',
			'officer.organizationunit',
			'tenderer',
			'kaedahDokumen',
			'iklanDokumens',
		])->findOrFail($id);

		if (auth()->check() && ! auth()->user()->hasRole('Vendor')) {
			$this->assertOwnAgency($tender);
		}

		if (! $tender->canShow()) {
			return $this->_access_denied();
		}

		app(\App\Services\StosTenderChecklistSync::class)->syncForTenderOnView($tender);
		app(\App\Services\PenyediaanIklanService::class)->ensureMejaTerkawalSyncedForTender($tender);

		$pegawaiDisplay = \App\Support\TenderPegawaiPresenter::for($tender);
		$mejaTerkawal = \App\Support\TenderMejaTerkawalPresenter::for($tender);
		$showTenderFiles = auth()->check() && $tender->canShowFiles(auth()->user()->vendor_id);

		$pdf = Pdf::loadView('tenders.print', compact('tender', 'pegawaiDisplay', 'mejaTerkawal', 'showTenderFiles'))
			->setPaper('a4', 'portrait');

		// When Kod Bidang runs over a page, its cut edges turn dashed with BERSAMBUNG / SAMBUNGAN
		$codePieces = [];
		$pdf->getDomPDF()->setCallbacks([
			['event' => 'end_frame', 'f' => function ($frame, $canvas) use (&$codePieces) {
				$node = $frame->get_node();
				if ($node instanceof \DOMElement && $node->getAttribute('class') === 'tp-codes') {
					$codePieces[$canvas->get_page_number()] = $frame->get_border_box();
				}
			}],
			['event' => 'end_document', 'f' => function ($page, $pageCount, $canvas, $fontMetrics) use (&$codePieces) {
				if (count($codePieces) < 2 || ! isset($codePieces[$page])) {
					return;
				}

				[$x, $y, $w, $h] = $codePieces[$page];
				$font = $fontMetrics->getFont('helvetica', 'bold');
				$slate = [0.39, 0.45, 0.55];
				$edges = [];

				if ($page !== array_key_last($codePieces)) {
					$edges[] = [$y + $h, 'BERSAMBUNG', 3];
				}
				if ($page !== array_key_first($codePieces)) {
					$edges[] = [$y, 'SAMBUNGAN', -10];
				}

				foreach ($edges as [$edgeY, $label, $labelOffset]) {
					$canvas->line($x, $edgeY, $x + $w, $edgeY, [1, 1, 1], 1.6);
					$canvas->line($x, $edgeY, $x + $w, $edgeY, $slate, 0.8, [3, 2]);
					$labelWidth = $fontMetrics->getTextWidth($label, $font, 6.5, 0, 0.8);
					$canvas->text($x + ($w - $labelWidth) / 2, $edgeY + $labelOffset, $label, $font, 6.5, $slate, 0, 0.8);
				}
			}],
		]);

		$fileName = 'maklumat-tender-' . $tender->id . '.pdf';

		return $pdf->stream($fileName, ['Attachment' => false]);
	}

	public function downloadIklanDokumen(Tender $tender, \App\Models\TenderIklanDokumen $dokumen)
	{
		if ((int) $dokumen->tender_id !== (int) $tender->id || ! $tender->usesIklanDokumen()) {
			abort(404);
		}

		if (! auth()->check() || ! $tender->canShow()) {
			return $this->_access_denied();
		}

		$user = auth()->user();
		if ($user->hasRole('Vendor')) {
			$vendorId = (int) ($user->vendor_id ?? 0);
			if ($vendorId < 1 || ! $tender->hasParticipate($vendorId)) {
				return $this->_access_denied();
			}
		}

		$stored = \App\Support\AttachmentStorage::responseOrNull(
			(string) $dokumen->path,
			(string) ($dokumen->original_name ?: $dokumen->name),
			$dokumen->mime ?? null,
			true
		);
		if ($stored) {
			return $stored;
		}

		if (! \Illuminate\Support\Facades\Storage::disk('local')->exists($dokumen->path)) {
			abort(404);
		}

		return \Illuminate\Support\Facades\Storage::disk('local')->download(
			$dokumen->path,
			$dokumen->original_name ?: $dokumen->name
		);
	}

	public function manageSpecification(Request $request)
	{
		if (!auth()->check()) {
			return $this->_access_denied();
		}

		$user = auth()->user();

		if (!$user->hasRole('Admin') && !$user->can('Tender:specification-management') && !$user->can('tender:specification-management')) {
			return $this->_access_denied();
		}

		if ($request->ajax()) {
			$tenders = $this->manageSpecificationTenderQuery();

			if ($request->filled('filter_no_tender')) {
				$filterNoTender = trim((string) $request->input('filter_no_tender'));

				$tenders->where(function ($query) use ($filterNoTender) {
					$query->where('tenders.no_tender', 'like', '%' . $filterNoTender . '%')
						->orWhere('tenders.ref_number', 'like', '%' . $filterNoTender . '%');
				});
			}

			if ($request->filled('filter_tajuk')) {
				$filterTitle = trim((string) $request->input('filter_tajuk'));
				$tenders->where('tenders.name', 'like', '%' . $filterTitle . '%');
			}

			if ($request->filled('filter_status')) {
				$filterStatus = mb_strtolower(trim((string) $request->input('filter_status')));
				if ($filterStatus !== 'dalam proses') {
					$tenders->whereRaw('1 = 0');
				}
			}

			if ($request->filled('filter_tarikh')) {
				try {
					$filterDate = Carbon::createFromFormat('d/m/Y', (string) $request->input('filter_tarikh'))
						->format('Y-m-d');

					$tenders->where(function ($query) use ($filterDate) {
						$query->whereDate('tenders.document_start_date', $filterDate)
							->orWhereDate('tenders.submission_datetime', $filterDate);
					});
				} catch (\Throwable $th) {
					// Ignore invalid date filter input and keep the query usable.
				}
			}

			return Datatables::of($tenders)
				->editColumn('tender_number', function ($tender) {
					return e($tender->tender_number ?: '-');
				})
				->editColumn('name', function ($tender) {
					$title = e($tender->name ?: '-');

					if (empty($tender->kategori_perolehan_name)) {
						return $title;
					}

					return $title . '<br><small class="text-muted fst-italic">' . e($tender->kategori_perolehan_name) . '</small>';
				})
				->editColumn('document_start_date', function ($tender) {
					return !empty($tender->document_start_date)
						? Carbon::parse($tender->document_start_date)->format('d/m/Y')
						: '-';
				})
				->editColumn('submission_datetime', function ($tender) {
					return !empty($tender->submission_datetime)
						? Carbon::parse($tender->submission_datetime)->format('d/m/Y')
						: '-';
				})
				->addColumn('status', function ($tender) {
					$categoryName = mb_strtolower(trim((string) ($tender->kategori_perolehan_name ?? '')));
					$isBekalan = in_array($categoryName, ['bekalan', 'perkhidmatan'], true);
					$isKerja   = ($categoryName === 'kerja');

					$telahDihantar =
						($isBekalan && $tender->checklist_status === 'submitted' && $tender->financial_status === 'submitted')
						|| ($isKerja   && $tender->spesifikasi_status === 'submitted' && $tender->kewangan_kerja_status === 'submitted');

					if ($telahDihantar) {
						return '<span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-2 fw-semibold" style="background:#dcfce7;color:#166534;font-size:0.72rem;border:1px solid #bbf7d0;"><span class="rounded-circle" style="width:6px;height:6px;background:#16a34a;flex-shrink:0;display:inline-block;"></span>Telah Dihantar</span>';
					}

					return '<span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-2 fw-semibold" style="background:#fef9c3;color:#854d0e;font-size:0.72rem;border:1px solid #fde68a;"><span class="rounded-circle" style="width:6px;height:6px;background:#ca8a04;flex-shrink:0;display:inline-block;"></span>Dalam Proses</span>';
				})
				->addColumn('tindakan', function ($tender) {
					return $this->manageSpecificationActionButtons($tender);
				})
				->rawColumns(['name', 'status', 'tindakan'])
				->make(true);
		}

		return view('newModule.jawatankuasaSpesifikasi.index');
	}

	private function manageSpecificationTenderQuery()
	{
		$committeeTable = DB::getSchemaBuilder()->hasTable('jawatankuasas') ? 'jawatankuasas' : 'jawatankuasa';

		// 2-Peringkat: spec, open, tech, fin (all must have Pengerusi and Ahli, Setiausaha optional, all notified)
		$twoPeringkat = DB::table($committeeTable)
			->select("{$committeeTable}.tender_id")
			->join('tenders as t2p', 't2p.id', '=', "{$committeeTable}.tender_id")
			->where(function ($q) {
				$q->where('t2p.tender_peringkat', '=', 2)
					->orWhereNull('t2p.tender_peringkat');
			})
			->when($committeeTable === 'jawatankuasas', fn ($q) => $q->where("{$committeeTable}.is_current", true))
			->whereIn("{$committeeTable}.jenis_jawatankuasa", ['spec', 'open', 'tech', 'fin'])
			->groupBy("{$committeeTable}.tender_id")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'spec' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'spec' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 2")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'open' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'open' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'tech' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'tech' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 2")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'fin' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'fin' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 2")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.user_id IS NOT NULL AND {$committeeTable}.dihantar_pemakluman_pada IS NULL THEN 1 ELSE 0 END) = 0")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.dihantar_pemakluman_pada IS NOT NULL THEN 1 ELSE 0 END) > 0");

		// 1-Peringkat: spec, open, eval (all must have Pengerusi and Ahli, Setiausaha optional, all notified)
		$onePeringkat = DB::table($committeeTable)
			->select("{$committeeTable}.tender_id")
			->join('tenders as t1p', 't1p.id', '=', "{$committeeTable}.tender_id")
			->where('t1p.tender_peringkat', '=', 1)
			->when($committeeTable === 'jawatankuasas', fn ($q) => $q->where("{$committeeTable}.is_current", true))
			->whereIn("{$committeeTable}.jenis_jawatankuasa", ['spec', 'open', 'eval'])
			->groupBy("{$committeeTable}.tender_id")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'spec' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'spec' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 2")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'open' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'open' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'eval' AND {$committeeTable}.peranan = 1 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 1")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.jenis_jawatankuasa = 'eval' AND {$committeeTable}.peranan = 3 AND {$committeeTable}.user_id IS NOT NULL THEN 1 ELSE 0 END) >= 2")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.user_id IS NOT NULL AND {$committeeTable}.dihantar_pemakluman_pada IS NULL THEN 1 ELSE 0 END) = 0")
			->havingRaw("SUM(CASE WHEN {$committeeTable}.dihantar_pemakluman_pada IS NOT NULL THEN 1 ELSE 0 END) > 0");

		// UNION both sets so either peringkat can appear in the list
		$completedCommitteeTenders = DB::query()
			->fromSub(
				$twoPeringkat->unionAll($onePeringkat),
				'unioned_tenders'
			)
			->select('tender_id')
			->groupBy('tender_id');

		$query = Tender::query()
			->joinSub($completedCommitteeTenders, 'completed_committees', function ($join) {
				$join->on('tenders.id', '=', 'completed_committees.tender_id');
			})
			->whereIn('tenders.status_process_id', TenderProcessStatus::pengurusanSpesifikasiListStatuses())
			->leftJoin(
				'ref_kategori_jenis_perolehans as kategori_perolehan',
				'kategori_perolehan.id',
				'=',
				'tenders.kategori_perolehan_id'
			)
			->leftJoin(
				'technical_checklist_headers as tcheader',
				'tcheader.tender_id',
				'=',
				'tenders.id'
			)
			->leftJoin(
				'financial_checklist_headers as fcheader',
				'fcheader.tender_id',
				'=',
				'tenders.id'
			)
			->leftJoin(
				'spesifikasi_kerja_headers as skheader',
				'skheader.tender_id',
				'=',
				'tenders.id'
			)
			->leftJoin(
				'kewangan_kerja_headers as kkheader',
				'kkheader.tender_id',
				'=',
				'tenders.id'
			)
			->select([
				'tenders.id',
				'tenders.uuid',
				'tenders.name',
				'tenders.ref_number',
				'tenders.no_tender',
				'tenders.document_start_date',
				'tenders.submission_datetime',
				'kategori_perolehan.name as kategori_perolehan_name',
				'tenders.kaedah_perolehan_id',
				'tenders.type',
				DB::raw("COALESCE(NULLIF(tenders.no_tender, ''), tenders.ref_number) as tender_number"),
				'tcheader.status as checklist_status',
				'fcheader.status as financial_status',
				'skheader.status as spesifikasi_status',
				'kkheader.status as kewangan_kerja_status',
			])
			->where(function ($query) {
				// Bekalan / Perkhidmatan — hide only when both teknikal & kewangan are submitted
				$query->where(function ($q) {
					$q->whereIn('tenders.kategori_perolehan_id', [1, 2])
						->where(function ($inner) {
							$inner->whereNull('tcheader.status')
								->orWhere('tcheader.status', '!=', 'submitted')
								->orWhereNull('fcheader.status')
								->orWhere('fcheader.status', '!=', 'submitted');
						});
				})
					// Kerja — hide only when both spesifikasi & kewangan kerja are submitted
					->orWhere(function ($q) {
						$q->where('tenders.kategori_perolehan_id', 3)
							->where(function ($inner) {
								$inner->whereNull('skheader.status')
									->orWhere('skheader.status', '!=', 'submitted')
									->orWhereNull('kkheader.status')
									->orWhere('kkheader.status', '!=', 'submitted');
							});
					})
					// Other / unset category — keep visible
					->orWhere(function ($q) {
						$q->whereNull('tenders.kategori_perolehan_id')
							->orWhereNotIn('tenders.kategori_perolehan_id', [1, 2, 3]);
					});
			})
			->orderBy('tenders.document_stop_date', 'desc')
			->orderBy('tenders.id', 'desc');

		return $this->applyCommitteeAppointment($query, 'spec');
	}

	private function manageSpecificationActionButtons($tender): string
	{
		$categoryName     = mb_strtolower(trim((string) ($tender->kategori_perolehan_name ?? '')));
		$tenderQuery      = !empty($tender->uuid) ? '?tender=' . urlencode($tender->uuid) : '';
		$checklistDone    = ($tender->checklist_status === 'submitted');

		if (in_array($categoryName, ['bekalan', 'perkhidmatan'], true)) {
			$technicalUrl = !empty($tender->uuid) ? route('senaraiTeknikal', $tender->uuid) : '#';
			$financialUrl = !empty($tender->uuid) ? route('senaraiKewanganBekalan', $tender->uuid) : '#';

			$kewangan = $checklistDone
				? '<a href="' . e($financialUrl) . '" class="btn btn-sm btn-success">Kewangan</a>'
				: '';

			return '<div class="d-flex gap-1 justify-content-center">'
				. '<a href="' . e($technicalUrl) . '" class="btn btn-sm btn-warning text-white">Teknikal</a>'
				. $kewangan
				. '</div>';
		}

		if ($categoryName === 'kerja') {
			$specificationUrl = !empty($tender->uuid) ? route('penyediaanSpekTender', $tender->uuid) : '#';
			$financialUrl     = !empty($tender->uuid) ? route('senaraiKewanganKerja', $tender->uuid) : '#';

			$documentLabel = $tender->isSebutHargaKaedah() ? 'Dokumen Sebut Harga' : 'Dokumen Tender';

			// Document access only unlocks after Jadual Harga (Spesifikasi) is submitted.
			$dokumenTender = ($tender->spesifikasi_status === 'submitted')
				? '<a href="' . e($financialUrl) . '" class="btn btn-sm btn-success">' . e($documentLabel) . '</a>'
				: '';

			return '<div class="d-flex gap-1 justify-content-center text-nowrap">'
				. '<a href="' . e($specificationUrl) . '" class="btn btn-sm btn-warning text-white">Jadual Harga</a>'
				. $dokumenTender
				. '</div>';
		}

		return '<span class="text-muted">-</span>';
	}

	/**
	 * Show the form for editing the specified tender.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function edit(Request $request, $id)
	{
		if (!auth()->check()) {
			return $this->_access_denied();
		}

		$tender = Tender::with('creator', 'officer')->findOrFail($id);

		if ($request->ajax()) {
			return $this->_ajax_denied();
		}
		if (!$tender->canUpdate()) {
			return $this->_access_denied();
		}

		// Setiap medan dalam borang cipta membaca old(). Menyuntik nilai tender
		// sebagai old input mengisi keseluruhan borang tanpa menduplikasi pemetaan
		// medan ke dalam Blade, dan bermakna kegagalan pengesahan tetap
		// mengutamakan input pengguna kerana redirect()->back()->withInput()
		// menulis ganti kunci yang sama.
		//
		// now() digunakan dan bukan flash(): flash() akan mengekalkan nilai ini
		// untuk SATU permintaan berikutnya juga, jadi membuka /cipta-tender sejurus
		// selepas ini akan memaparkan borang kosong yang sudah terisi dengan tender
		// yang baru disunting.
		session()->now('_old_input', $this->tenderFormValues($tender));

		// Data rujukan yang sama seperti createNew(); tanpanya dropdown akan kosong.
		$organizations = OrganizationUnit::all();
		$country_states = RefState::where('display_status', 1)->get();
		$kaedahPerolehan = \App\Models\Ref\RefKaedahPerolehan::whereNotIn('name', ['Pembelian Terus', 'Lantikan Terus'])->get();
		$kategoriPerolehan = \App\Models\Ref\RefKategoriJenisPerolehan::all();
		$jenisTender = \App\Models\Ref\RefTypeOfTender::all();
		$jenisKontrak = \App\Models\Ref\RefTypeOfContract::all();
		$typePerolehan = \App\Models\Ref\RefTypeOfPerolehan::all();
		$lokalitis = \App\Models\Ref\RefLokaliti::where('active', true)->get();
		$kaedahDokumen = $this->activeKaedahDokumenChoices();

		return view('tenders.cipta_tender', compact(
			'tender',
			'country_states',
			'organizations',
			'kaedahPerolehan',
			'kategoriPerolehan',
			'jenisTender',
			'jenisKontrak',
			'typePerolehan',
			'lokalitis',
			'kaedahDokumen'
		));
	}

	/**
	 * Petakan lajur tender kepada nama medan yang borang cipta gunakan.
	 *
	 * Nama borang dan nama lajur tidak sepadan satu-dengan-satu — borang
	 * menghantar `type` untuk kaedah_perolehan_id, `ptj_id` untuk
	 * organization_unit_id, `fizikal` untuk penilaian_fizikal, dan
	 * `section_logic` untuk mof_cidb_rule. Pemetaan disimpan di sini, bukan
	 * dalam Blade, supaya ia boleh diuji.
	 *
	 * @return array<string, mixed>
	 */
	private function tenderFormValues(Tender $tender): array
	{
		return [
			'type'                      => $tender->kaedah_perolehan_id,
			'kategori_perolehan'        => $tender->kategori_perolehan_id,
			'kategori_perolehan_detail' => $tender->kategori_perolehan_detail_id,
			'jenis_tender'              => $tender->jenis_tender_id,
			'jenis_kontrak'             => $tender->jenis_kontrak_id,
			'ptj_id'                    => $tender->organization_unit_id,
			'fizikal'                   => $tender->penilaian_fizikal,
			'section_logic'             => $tender->mof_cidb_rule,
			'name'                      => $tender->name,
			'ref_number'                => $tender->ref_number,
			'no_tender'                 => $tender->no_tender,
			'no_kontrak'                => $tender->no_kontrak,
			'price'                     => $tender->price,
			'kaedah_dokumen_id'         => $tender->kaedah_dokumen_id,
			'submission_location_address' => $tender->submission_location_address,
			'harga_indikatif'           => $tender->harga_indikatif,
			'anggaran_jabatan'          => $tender->anggaran_jabatan,
			'wang_kos_prima'            => $tender->wang_kos_prima,
			'wang_peruntukan_sementara' => $tender->wang_peruntukan_sementara,
			'tarikh_dicipta'            => $tender->tarikh_dicipta,
			'sumber_peruntukan'         => $tender->sumber_peruntukan,
			'sumber_lain_text'          => $tender->sumber_lain_text,
			'tempoh_siap_val'           => $tender->tempoh_siap_val,
			'tempoh_siap_unit'          => $tender->tempoh_siap_unit,
			'tempoh_kontrak_bulan'      => $tender->tempoh_kontrak_bulan,
			'tempoh_kontrak_unit'       => $tender->tempoh_kontrak_unit,
			'zon_lokasi'                => $tender->zon_lokasi ? '1' : '0',
			'lokaliti_id'               => $tender->lokaliti_id,
			'coverage_district_ids'     => DB::table('tender_lokaliti_districts')
				->where('tender_id', $tender->id)
				->orderBy('district_id')
				->pluck('district_id')
				->map(fn ($districtId) => (string) $districtId)
				->all(),
			'jawatankuasa'              => $tender->jawatankuasa,
			'lawatan_tapak'             => $tender->lawatan_tapak,
			'terbuka_kepada'            => $tender->terbuka_kepada,
		] + $this->tenderCodeFormValues($tender);
	}

	/**
	 * Blok kod MOF/CIDB dalam bentuk nama medan borang.
	 *
	 * Dihantar melalui old input yang sama seperti medan lain supaya satu sumber
	 * sahaja mengisi borang. Ini penting apabila pengesahan gagal: withInput()
	 * menulis ganti kunci yang sama, jadi pilihan pengguna dikekalkan dan bukan
	 * ditimpa semula oleh nilai pangkalan data.
	 *
	 * logic_mid dan pemilih hubungan dihuruf-besarkan kerana borang menggunakan
	 * nilai 'OR'/'AND', sedangkan pangkalan data menyimpannya huruf kecil.
	 *
	 * @return array<string, mixed>
	 */
	private function tenderCodeFormValues(Tender $tender): array
	{
		$values = [];

		$mofGroups = $this->tenderCodeGroups($tender, 'mof');

		foreach ($mofGroups as $index => $group) {
			$values['mof'][$index] = [
				'logic_mid' => strtoupper($group['inner_rule']),
				'code'      => $group['codes'],
			];

			// Blok pertama tiada pemilih hubungan sebelumnya untuk disambung.
			if ($index > 0) {
				$values['mof_logic_' . $index] = strtoupper($group['join_rule']);
			}
		}

		$cidbGroups = $this->tenderCodeGroups($tender, 'cidb');

		foreach ($cidbGroups as $index => $group) {
			$values['cidb'][$index] = [
				'logic_mid' => strtoupper($group['inner_rule']),
				'spec'      => $group['codes'],
			];

			if ($index > 0) {
				$values['cidb_logic_' . $index] = strtoupper($group['join_rule']);
			}
		}

		// Gred CIDB tidak berulang setiap blok — borang menyimpannya pada blok
		// pertama sahaja, jadi ia diletakkan di situ walaupun tiada blok spec.
		$grades = $tender->codes()->where('code_type', 'cidb-g')
			->pluck('code_id')->map(fn($id) => (int) $id)->all();

		if ($grades !== []) {
			$values['cidb'][0]['grade'] = $grades;
		}

		return $values;
	}

	/**

	 * Kumpulkan semula kod tender kepada bentuk yang borang gunakan.
	 *
	 * Borang menyusun kod sebagai blok: setiap blok mempunyai senarai kod, satu
	 * hubungan DALAM blok (logic_mid) dan satu hubungan ANTARA blok. Dalam
	 * pangkalan data setiap kod ialah satu baris, dan lajur `order` yang menandakan
	 * blok mana ia tergolong — jadi baris dikumpulkan semula mengikut lajur itu.
	 *
	 * @return list<array{codes: list<int>, inner_rule: string, join_rule: string}>
	 */
	private function tenderCodeGroups(Tender $tender, string $codeType): array
	{
		$rows = $tender->codes()
			->where('code_type', $codeType)
			->orderBy('order')
			->get();

		$groups = [];

		foreach ($rows as $row) {
			$order = (int) $row->order;

			if (!isset($groups[$order])) {
				$groups[$order] = [
					'codes'      => [],
					'inner_rule' => $row->inner_rule ?: ($codeType === 'mof' ? 'or' : 'and'),
					'join_rule'  => $row->join_rule ?: ($codeType === 'mof' ? 'and' : 'or'),
				];
			}

			$groups[$order]['codes'][] = (int) $row->code_id;
		}

		ksort($groups);

		return array_values($groups);
	}

	/**
	 * Update the specified tender in storage.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function update(Request $request, $id)
	{
		if (!auth()->check()) {
			return $this->_access_denied();
		}

		$tender = Tender::findOrFail($id);

		if (!$tender->canUpdate()) {
			return $this->_access_denied();
		}

		$request->validate([
			'ref_number' => ['required', 'string', 'max:255'],
		], [
			'ref_number.required' => 'No. Rujukan Fail adalah wajib.',
		]);

		// Muatan disusun sama seperti storeNew(), kerana skrin kemaskini menghantar
		// borang cipta tender yang sama. Penyusunan semula blok kod dikekalkan
		// serupa supaya kedua-dua laluan menghasilkan bentuk yang backend jangka.
		$payload = $this->buildTenderCodePayload($request->all());

		if ($denied = $this->rejectInvalidKategoriForKaedah($payload)) {
			return $denied;
		}

		$kaedahDokumen = $this->activeKaedahDokumen($payload);

		if (! $kaedahDokumen) {
			return redirect()->back()->withInput()
				->with('error', 'Sila pilih Kaedah Bayaran / Perolehan Dokumen yang sah.');
		}

		if ($denied = $this->rejectMissingLokasiPenghantaran($payload, $kaedahDokumen)) {
			return $denied;
		}

		if (isset($payload['ptj_id']) && auth()->user()->hasRole('Admin')) {
			$payload['organization_unit_id'] = $payload['ptj_id'];
		} else {
			$payload['organization_unit_id'] = $tender->organization_unit_id;
		}

		try {
			$stosClient = app(StosBackendClient::class);
			$response = $stosClient->updateTender((int) $tender->id, $payload);

			if (!$response->successful()) {
				Log::error('Tender update via backend API failed', [
					'tender_id' => $tender->id,
					'status'    => $response->status(),
					'body'      => $response->body(),
				]);

				return redirect()->back()->withInput()
					->with('error', 'Kemaskini tender gagal. Sila cuba sebentar lagi.');
			}

			$localPatch = [
				'kaedah_dokumen_id' => $kaedahDokumen->id,
				'submission_location_address' => $this->lokasiPenghantaranForKaedah($payload, $kaedahDokumen),
			];

			// Create sets status_process_id from kaedah (online/manual → penyediaan
			// iklan; online_penilaian → cipta tender / jawatankuasa). Edit used to
			// change only kaedah_dokumen_id, so the tender stayed on the old flow
			// (e.g. stuck at status 1 with committee hidden after switching to online).
			$flowRealign = $this->statusProcessPatchForKaedahChange($tender, $kaedahDokumen);
			if ($flowRealign !== null) {
				$localPatch['status_process_id'] = $flowRealign;
			}

			Tender::query()->where('id', $tender->id)->update($localPatch);

			Log::info('Tender updated via backend API', [
				'tender_id' => $tender->id,
				'kaedah_dokumen_id' => $kaedahDokumen->id,
				'status_process_id' => $localPatch['status_process_id'] ?? $tender->status_process_id,
			]);
		} catch (\Throwable $e) {
			Log::error('Tender update threw', [
				'tender_id' => $tender->id,
				'error'     => $e->getMessage(),
			]);

			return redirect()->back()->withInput()
				->with('error', 'Kemaskini tender gagal. Sila cuba sebentar lagi.');
		}

		if ($request->ajax()) {
			return $tender->fresh();
		}

		$fresh = $tender->fresh(['kaedahDokumen']);
		if (
			$fresh
			&& (int) ($fresh->status_process_id ?? 0) === TenderProcessStatus::penyediaanIklanListStatus()
			&& $fresh->usesIklanDokumen()
		) {
			return redirect()
				->route('penyediaanIklan.show', $fresh->id)
				->with('success', $this->updated_message);
		}

		return redirect('tenders/' . $id)->with('success', $this->updated_message);
	}

	/**
	 * When Kaedah Bayaran / Perolehan Dokumen changes before the tender is
	 * published, realign status_process_id to the same starting point create uses.
	 * Returns null when no status change should be applied.
	 */
	private function statusProcessPatchForKaedahChange(Tender $tender, RefKaedahDokumen $kaedahDokumen): ?int
	{
		$previousKaedahId = (int) ($tender->kaedah_dokumen_id ?? 0);
		$nextKaedahId = (int) $kaedahDokumen->id;

		if ($previousKaedahId === $nextKaedahId) {
			return null;
		}

		// Do not rewind a published / mid-iklan tender.
		if (! empty($tender->approver_id)) {
			return null;
		}

		$currentStatus = (int) ($tender->status_process_id ?? 0);
		if ($currentStatus >= TenderProcessStatus::PENYEDIAAN_IKLAN) {
			return null;
		}

		// Only while still at/before the penyediaan-iklan entry status (4).
		if ($currentStatus > TenderProcessStatus::SPESIFIKASI_KEWANGAN) {
			return null;
		}

		$targetStatus = TenderProcessStatus::statusAfterCiptaTender($kaedahDokumen);

		return $currentStatus === $targetStatus ? null : $targetStatus;
	}

	/**
	 * Tukar blok mof[]/cidb[] borang kepada bentuk mof_codes/cidb_codes/cidb_grade
	 * yang backend jangka.
	 *
	 * Diasingkan daripada storeNew() supaya laluan cipta dan kemaskini berkongsi
	 * satu penyusunan; dua salinan akan terpesong dan menyebabkan tender yang
	 * dikemaskini menyimpan syarat kelayakan yang berbeza daripada yang dicipta.
	 *
	 * @param  array<string, mixed>  $payload
	 * @return array<string, mixed>
	 */
	/**
	 * Pembelian Terus cannot use Kerja. Lantikan Terus can only use Kerja.
	 */
	private function rejectInvalidKategoriForKaedah(array $payload)
	{
		$kaedahId = $payload['type'] ?? null;
		$kategoriId = $payload['kategori_perolehan'] ?? null;

		if ($kaedahId === null || $kaedahId === '') {
			return null;
		}

		$kaedahName = mb_strtolower(trim((string) DB::table('ref_kaedah_perolehans')->where('id', $kaedahId)->value('name')));
		$kategoriName = mb_strtolower(trim((string) DB::table('ref_kategori_jenis_perolehans')->where('id', $kategoriId)->value('name')));

		if ($kaedahName === 'pembelian terus' && $kategoriName === 'kerja') {
			return redirect()->back()->withInput()
				->with('error', 'Kategori Kerja tidak digunakan untuk Pembelian Terus.');
		}

		if ($kaedahName === 'lantikan terus' && $kategoriName !== 'kerja') {
			return redirect()->back()->withInput()
				->with('error', 'Lantikan Terus hanya menggunakan Kategori Kerja.');
		}

		return null;
	}

	private function activeKaedahDokumen(array $payload): ?RefKaedahDokumen
	{
		$id = $payload['kaedah_dokumen_id'] ?? null;

		if ($id === null || $id === '') {
			return null;
		}

		return RefKaedahDokumen::query()->where('active', true)->find($id);
	}

	/**
	 * Online + Manual (Iklan Sahaja) require Tempat Hantar (submission_location_address).
	 */
	private function kaedahRequiresLokasiPenghantaran(?RefKaedahDokumen $kaedah): bool
	{
		return in_array($kaedah?->code, ['online', 'manual'], true);
	}

	private function rejectMissingLokasiPenghantaran(array $payload, RefKaedahDokumen $kaedah)
	{
		if (! $this->kaedahRequiresLokasiPenghantaran($kaedah)) {
			return null;
		}

		$lokasi = trim((string) ($payload['submission_location_address'] ?? ''));
		if ($lokasi !== '') {
			return null;
		}

		return redirect()->back()->withInput()
			->with('error', 'Sila isi Tempat Hantar untuk kaedah yang dipilih.');
	}

	private function lokasiPenghantaranForKaedah(array $payload, ?RefKaedahDokumen $kaedah): ?string
	{
		if (! $this->kaedahRequiresLokasiPenghantaran($kaedah)) {
			return null;
		}

		$lokasi = trim((string) ($payload['submission_location_address'] ?? ''));

		return $lokasi !== '' ? $lokasi : null;
	}

	private function activeKaedahDokumenChoices()
	{
		return RefKaedahDokumen::query()->where('active', true)->orderBy('id')->get();
	}

	private function buildTenderCodePayload(array $payload): array
	{
		if (isset($payload['mof']) && is_array($payload['mof'])) {
			$mofCodes = [];

			foreach ($payload['mof'] as $index => $mofGroup) {
				if (isset($mofGroup['code']) && is_array($mofGroup['code'])) {
					$joinRule = 'and';

					if (isset($payload['mof_logic_' . $index])) {
						$joinRule = strtolower($payload['mof_logic_' . $index]);
					}

					$mofCodes[] = [
						'codes'      => $mofGroup['code'],
						'inner_rule' => strtolower($mofGroup['logic_mid'] ?? 'or'),
						'join_rule'  => $joinRule,
					];
				}
			}

			$payload['mof_codes'] = $mofCodes;
			unset($payload['mof']);
		}

		if (isset($payload['cidb']) && is_array($payload['cidb'])) {
			$cidbCodes = [];
			$cidbGrades = [];

			foreach ($payload['cidb'] as $index => $cidbGroup) {
				if (isset($cidbGroup['grade']) && is_array($cidbGroup['grade'])) {
					$cidbGrades = array_merge($cidbGrades, $cidbGroup['grade']);
				}

				if (isset($cidbGroup['spec']) && is_array($cidbGroup['spec'])) {
					$joinRule = 'or';

					if (isset($payload['cidb_logic_' . $index])) {
						$joinRule = strtolower($payload['cidb_logic_' . $index]);
					}

					$cidbCodes[] = [
						'codes'      => $cidbGroup['spec'],
						'inner_rule' => strtolower($cidbGroup['logic_mid'] ?? 'and'),
						'join_rule'  => $joinRule,
					];
				}
			}

			if (count($cidbCodes) > 0) {
				$payload['cidb_codes'] = $cidbCodes;
			}

			if (count($cidbGrades) > 0) {
				$payload['cidb_grade'] = array_values(array_unique($cidbGrades));
			}

			unset($payload['cidb']);
		}

		foreach ($payload as $key => $value) {
			if (strpos($key, 'mof_logic_') === 0 || strpos($key, 'cidb_logic_') === 0) {
				unset($payload[$key]);
			}
		}

		return $payload;
	}

	/**
	 * Hard-delete an unpublished tender (Admin only).
	 * Child rows without FK cascade are cleaned explicitly; cascade FKs cover the rest.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function destroy(Request $request, $id)
	{
		$tender = Tender::with(['files', 'siteVisits'])->findOrFail($id);

		if (! $tender->canDelete()) {
			return $this->_access_denied();
		}

		$snapshot = [
			'id' => $tender->id,
			'ref_number' => $tender->ref_number,
			'name' => $tender->name,
			'kaedah_dokumen_id' => $tender->kaedah_dokumen_id,
			'status_process_id' => $tender->status_process_id,
			'deleted_by' => auth()->id(),
		];

		try {
			DB::transaction(function () use ($tender) {
				// Audit row before wipe (tender_histories has no FK cascade).
				TenderHistory::log($tender->id, 'delete');

				// Non-FK / incomplete-FK children
				$tender->invites()->delete();
				$tender->eligibles()->delete();
				$tender->exceptions()->delete();
				$tender->histories()->delete();

				DB::table('tender_creation_idempotencies')
					->where('tender_id', $tender->id)
					->delete();

				if (Schema::hasTable('complaints') && Schema::hasColumn('complaints', 'tender_id')) {
					DB::table('complaints')->where('tender_id', $tender->id)->update(['tender_id' => null]);
				}

				// Uploads (polymorphic — no FK). Drop DB rows; best-effort disk/NAS cleanup.
				foreach ($tender->files as $file) {
					$relative = \App\Support\AttachmentStorage::relativeForUpload(
						(string) ($file->path ?? ''),
						(string) ($file->name ?? '')
					);
					if ($relative !== '') {
						\App\Support\AttachmentStorage::delete($relative);
					}
					$file->delete();
				}

				// Site visits: visitors may cascade via visit_id; delete visits explicitly if needed.
				foreach ($tender->siteVisits as $visit) {
					if (method_exists($visit, 'visitors')) {
						$visit->visitors()->delete();
					}
					$visit->delete();
				}

				// Remaining children with ON DELETE CASCADE go with the tender row.
				$tender->delete();
			});
		} catch (\Throwable $e) {
			Log::error('Tender delete failed', $snapshot + ['error' => $e->getMessage()]);

			return redirect()->back()->with('error', 'Padam tender gagal. Sila cuba lagi.');
		}

		Log::info('Tender hard-deleted (unpublished)', $snapshot);

		if ($request->ajax()) {
			return response()->json($this->deleted_message);
		}

		return redirect('tenders')->with('success', $this->deleted_message);
	}

	public function buy($id)
	{

		$tender = Tender::with(['kaedahDokumen', 'siteVisits'])->findOrFail($id);
		$vendorId = (int) (auth()->user()->vendor_id ?? 0);

		if ($tender->isIklanSahaja()) {
			return redirect('tenders/' . $tender->id)->with(
				'error',
				'Tender Iklan Sahaja — paparan iklan sahaja. Tiada pembelian atau tambah ke senarai.'
			);
		}

		if ($tender->documentSalesNotYetOpen()) {
			$opens = $tender->documentSalesOpensAt();
			$message = $opens
				? 'Pembelian tender belum dibuka. Tarikh jual bermula pada ' . $opens->format('d/m/Y H:i') . '.'
				: 'Pembelian tender belum dibuka.';

			return redirect()->back()->with('error', $message);
		}

		if ($tender->documentSalesClosed()) {
			return redirect()->back()->with('error', 'Pembelian tender telah tamat tempoh');
		}

		if (!$tender->canShow() || !auth()->user()->hasRole('Vendor') || $tender->hasParticipate($vendorId)) {
			return $this->_access_denied();
		}

		if ($tender->hasParticipate($vendorId)) {
			return redirect('tenders/' . $tender->id)->with('error', 'Tender ini sudah dibeli!');
		}

		// Wajib lawatan: wakil mesti hadir dan disahkan urusetia/agensi sebelum beli
		// (dikecualikan untuk Iklan Sahaja — lawatan paparan sahaja).
		if (
			$tender->allowsWakilLawatanRegistration()
			&& $tender->hasRequiredSiteVisits()
			&& ! $tender->attendVisits($vendorId)
		) {
			return redirect('tenders/' . $tender->id)->with(
				'error',
				'Lawatan tapak wajib. Sila daftar Penama Syarikat dan tunggu pengesahan kehadiran oleh urusetia/agensi sebelum membeli dokumen.'
			);
		}

		if (! $tender->canParticipate($vendorId)) {
			return $this->_access_denied();
		}

		// Manual Iklan Sahaja only: add to list without FPX.
		// Online / Online+Penilaian must continue to cart + FPX below.
		if ($tender->shouldBypassDokumenPayment()) {
			$tender->grantBypassDokumenPurchase($vendorId);

			$cartItems = array_values(array_diff(session('cart_items', []), [$tender->id]));
			session()->put('cart_items', $cartItems);

			return redirect('tenders/' . $tender->id)->with(
				'success',
				'Tender telah ditambah ke senarai anda. Dokumen kini boleh dimuat turun. Bayaran dokumen dibuat secara manual di agensi.'
			);
		}

		if (!empty(session('cart_ou')) && session('cart_ou') != $tender->organization_unit_id) {
			return redirect('tenders/' . $tender->id)->with('error', 'Hanya tender dari agensi yang sama boleh di beli!');
		}

		if ($tender->organization_unit_id != config('app.global_cart_ou')) {
			$fpx = Gateway::whereType('fpx')->where('organization_unit_id', $tender->organization_unit_id)->whereActive(1)->first();
			$ebpg = Gateway::whereType('ebpg')->where('organization_unit_id', $tender->organization_unit_id)->whereActive(1)->first();

			if ($fpx || $ebpg) {
				if (!empty(session('cart_items'))) {
					//$tender_ous = array_unique(Tender::whereIn('id', session('cart_items'))->pluck('organization_unit_id'));
					$tender_ous = array_unique(json_decode(json_encode(Tender::whereIn('id', session('cart_items'))->pluck('organization_unit_id')), true));

					if (!in_array($tender->organization_unit_id, $tender_ous)) {
						return redirect('tenders/' . $tender->id)->with('error', 'Hanya tender dari agensi yang sama boleh di beli!');
					}
				}

				if (empty(session('cart_ou', null))) session()->put('cart_ou', $tender->organization_unit_id);
			}
		}

		session()->push('cart_items', $tender->id);

		$prices = Tender::whereIn('id', session('cart_items'))->sum('price');


		return redirect('tenders/' . $tender->id)->with('success', 'Tender telah ditambah dalam senarai tempahan.');
	}

	public function callbackBuy(Request $request, $id)
	{

		$user   = auth()->user();
		$tender = $user->vendor;
		$method = $request->method;
		$tender = Tender::findOrFail($id);

		$txn    = $request->txn;
		$status = $request->status;

		$transaction = Transaction::find($txn);
		$subscription = null;

		if (!$transaction || $transaction->user_id != $user->id || $transaction->status != 'pending')
			return $this->_access_denied();

		if ($status == 'success') {
			$transaction->status            = 'success';
			$transaction->gateway_reference = str_random(10);
			$transaction->gateway_auth      = str_random(6);
			$transaction->save();

			$participant = $tender->participants()->where('transaction_id', $txn)->first();

			if (!$subscription) {
				$subscription = $tender->participants()->save(new TenderVendor([
					'vendor_id'      => $tender->id,
					'transaction_id' => $transaction->id
				]));

				$tender->registration_paid = 1;
				$tender->expiry_date       = $subscription->end_date;
				$tender->save();
			}
		} else {
			$transaction->status            = 'failed';
			$transaction->gateway_reference = str_random(10);
			$transaction->save();
		}
		return view('registration.callback_payment', compact('transaction', 'subscription', 'vendor'));
	}

	public function select()
	{
		if (!auth()->user()->ability(['Admin', 'Agency Admin', 'Agency User'], []))
			return $this->_ajax_denied();

		$query = request()->input('q');

		if (empty($query)) {
			return response()->json(['error' => 'Sila masukkan kata carian...'], 403);
		}

		$tenders = Tender::select('id', 'name', 'ref_number');

		if (!auth()->user()->hasRole('Vendor')) {
			$user = auth()->user();

			if (!$user->hasRole('Admin') && $user->agency) {
				$ou_ids  = auth()->user()->agency->descendantsAndSelf()->pluck('id');
				$tenders = $tenders->where('organization_unit_id', auth()->user()->organization_unit_id);
			}
		}

		$tenders = $tenders->where('name', 'LIKE', "%{$query}%")->orWhere('ref_number', 'LIKE', "%{$query}%");
		$tenders = $tenders->get();
		return response()->json($tenders);
	}

	public function file($tender_id, $id)
	{
		$tender = Tender::findOrFail($tender_id);
		$file   = $tender->files()->whereId($id)->first();

		if (!$file)
			return $this->_access_denied();

		if ($file->public == 0) {
			if (!auth()->check())
				return $this->_access_denied();
			if (auth()->user()->hasRole('Vendor') && !$tender->hasParticipate(auth()->user()->vendor_id))
				return $this->_access_denied();
		}

		$downloadName = method_exists($file, 'downloadFilename')
			? $file->downloadFilename()
			: trim((string) ($file->label ?: $file->name ?: 'dokumen'));

		$isMejaPdf = (int) $file->public === 1 && $this->uploadLooksLikePdf($file);

		// Migrated 2.0 rows keep old absolute paths (/Data/var/www/.../etender-selangor/...).
		// Prefer NAS (legacy + new root) whenever remote attachments are enabled.
		$relative = \App\Support\AttachmentStorage::relativeForUpload((string) $file->path, (string) $file->name);

		$disposition = \App\Support\AttachmentStorage::contentDisposition('attachment', $downloadName);

		// Meja: watermark when possible, but ALWAYS deliver the file (never 500 the download).
		if ($isMejaPdf) {
			try {
				@set_time_limit(300);
				@ini_set('memory_limit', '1024M');
				$localCopy = $this->materializeUploadToTemp($file, $relative, $tender);
				if ($localCopy && is_file($localCopy) && filesize($localCopy) > 0) {
					$toSend = $this->applyMejaWatermarkForDownload($localCopy);
					if ($toSend && is_file($toSend) && filesize($toSend) > 0) {
						return response()->file($toSend, [
							'Content-Type' => 'application/pdf',
							'Content-Disposition' => $disposition,
						])->deleteFileAfterSend(true);
					}
					// Watermark failed — still return the materialized original.
					\Illuminate\Support\Facades\Log::error('Meja watermark failed; serving file without stamp', [
						'tender_id' => $tender_id,
						'upload_id' => $id,
					]);

					return response()->file($localCopy, [
						'Content-Type' => 'application/pdf',
						'Content-Disposition' => $disposition,
					])->deleteFileAfterSend(true);
				}
			} catch (\Throwable $e) {
				\Illuminate\Support\Facades\Log::warning('Meja watermarked download exception; falling back to stream', [
					'tender_id' => $tender_id,
					'upload_id' => $id,
					'error' => $e->getMessage(),
				]);
			}
		}

		if ($relative !== '') {
			try {
				$stored = \App\Support\AttachmentStorage::responseOrNull(
					$relative,
					$downloadName,
					$file->type ?: null,
					true
				);
				if ($stored) {
					return $stored;
				}
			} catch (\Throwable $e) {
				\Illuminate\Support\Facades\Log::warning('Tender file NAS stream failed', [
					'tender_id' => $tender_id,
					'upload_id' => $id,
					'relative' => $relative,
					'error' => $e->getMessage(),
				]);
			}
		}

		$fullPath = method_exists($file, 'resolveAbsolutePath')
			? $file->resolveAbsolutePath()
			: null;

		if (! $fullPath) {
			$fullPath = method_exists($file, 'getPath')
				? $file->getPath()
				: (rtrim((string) $file->path, '/\\') . DIRECTORY_SEPARATOR . $file->name);
		}

		if (! is_file($fullPath)) {
			$fullPath = $this->resolveMejaTerkawalFallbackPath($tender, $file);
		}

		if (! $fullPath || ! is_file($fullPath)) {
			abort(404, 'Fail tidak dijumpai.');
		}

		return response()->file($fullPath, [
			'Content-Type' => $file->type ?: (mime_content_type($fullPath) ?: 'application/octet-stream'),
			'Content-Disposition' => $disposition,
		]);
	}

	protected function uploadLooksLikePdf($file): bool
	{
		$type = strtolower((string) ($file->type ?? ''));
		if (str_contains($type, 'pdf')) {
			return true;
		}

		$name = strtolower((string) ($file->name ?? ''));
		$label = strtolower((string) ($file->label ?? ''));

		return str_ends_with($name, '.pdf') || str_ends_with($label, '.pdf');
	}

	/**
	 * Copy upload bytes to a local temp PDF for download-time watermarking.
	 */
	protected function materializeUploadToTemp($file, string $relative, Tender $tender): ?string
	{
		$tmp = tempnam(sys_get_temp_dir(), 'meja_dl_');
		if ($tmp === false) {
			return null;
		}
		$target = $tmp . '.pdf';
		@unlink($tmp);

		$written = false;

		if ($relative !== '') {
			try {
				$located = \App\Support\AttachmentStorage::locate($relative);
				if ($located !== null) {
					$bytes = \Illuminate\Support\Facades\Storage::disk($located['disk'])->get($located['path']);
					if (is_string($bytes) && $bytes !== '') {
						$written = file_put_contents($target, $bytes) !== false;
					}
				}
			} catch (\Throwable $e) {
				\Illuminate\Support\Facades\Log::warning('Meja download materialize from NAS failed', [
					'upload_id' => $file->id ?? null,
					'relative' => $relative,
					'error' => $e->getMessage(),
				]);
			}
		}

		if (! $written) {
			$fullPath = method_exists($file, 'resolveAbsolutePath')
				? $file->resolveAbsolutePath()
				: null;
			if (! $fullPath || ! is_file($fullPath)) {
				$fullPath = $this->resolveMejaTerkawalFallbackPath($tender, $file);
			}
			if ($fullPath && is_file($fullPath) && filesize($fullPath) > 0) {
				$written = @copy($fullPath, $target);
			}
		}

		if (! $written || ! is_file($target) || filesize($target) <= 0) {
			@unlink($target);

			return null;
		}

		return $target;
	}

	/**
	 * Watermark temp PDF for meja download (text mark + optional ID box).
	 *
	 * @return string|null  Watermarked path, or null if stamping failed (caller may fall back)
	 */
	protected function applyMejaWatermarkForDownload(string $localPdf): ?string
	{
		if (! method_exists($this, 'setWatermark')) {
			return null;
		}

		$idLabel = $this->mejaDownloadIdLabel();
		$before = @filesize($localPdf) ?: 0;
		// PNG path kept for BC with setWatermark signature; engine stamps text (PNG was invisible).
		$watermark = public_path('images/etender-dokumen-watermark.png');

		try {
			$this->setWatermark($localPdf, $watermark, $idLabel);
			$after = @filesize($localPdf) ?: 0;
			if (! is_file($localPdf) || $after <= 0) {
				throw new \RuntimeException('Watermarked file missing after stamp.');
			}

			\Illuminate\Support\Facades\Log::info('Meja download watermark applied v3', [
				'id' => $idLabel,
				'before' => $before,
				'after' => $after,
			]);

			return $localPdf;
		} catch (\Throwable $e) {
			\Illuminate\Support\Facades\Log::error('Meja download watermark failed v3', [
				'file' => $localPdf,
				'id' => $idLabel,
				'error' => $e->getMessage(),
			]);

			return null;
		}
	}

	/**
	 * Stamp shown on meja downloads, e.g. "ID 8361" (vendor id, else user id).
	 */
	protected function mejaDownloadIdLabel(): ?string
	{
		$user = auth()->user();
		if (! $user) {
			return null;
		}

		if ($user->hasRole('Vendor') && ! empty($user->vendor_id)) {
			return 'ID ' . (int) $user->vendor_id;
		}

		if (! empty($user->id)) {
			return 'ID ' . (int) $user->id;
		}

		return null;
	}

	/**
	 * Meja terkawal uploads are copied from penyediaan-iklan; if the copy path is stale,
	 * serve the original sokongan file still referenced in meta.
	 */
	protected function resolveMejaTerkawalFallbackPath(Tender $tender, $file): ?string
	{
		$record = \App\Models\PenyediaanIklan::query()->where('tender_id', $tender->id)->first();
		if (! $record || ! is_array($record->meta)) {
			return null;
		}

		$docs = $record->meta['iklan']['dokumen_sokongan'] ?? [];
		foreach ($docs as $doc) {
			if (! is_array($doc)) {
				continue;
			}

			$uploadId = (int) ($doc['upload_id'] ?? 0);
			$path = trim((string) ($doc['path'] ?? ''));
			if ($path === '') {
				continue;
			}

			$matchesUpload = $uploadId > 0 && $uploadId === (int) $file->id;
			$matchesName = isset($doc['original_name']) && (string) $doc['original_name'] === (string) $file->name;
			if (! $matchesUpload && ! $matchesName) {
				continue;
			}

			$candidate = public_path(ltrim(str_replace('\\', '/', $path), '/'));
			if (is_file($candidate)) {
				return $candidate;
			}
		}

		return null;
	}

	public function receipt($tender_id, $id)
	{
		$tender   = Tender::findOrFail($tender_id);
		$purchase = $tender->participants()->with(['transaction.gateway.agency', 'vendor'])->findOrFail($id);

		if (!$purchase->canViewReceipt())
			return $this->_access_denied();

		// Receipt only for unlocked purchases (paid / participate=1).
		if ((int) $purchase->participate !== 1) {
			return $this->_access_denied();
		}

		$transaction = $purchase->transaction;
		// transaction_id 0 / missing = bypass / manual / agency-recorded purchase
		$hasTransaction = $transaction && (int) ($purchase->transaction_id ?? 0) > 0;

		if ($hasTransaction && $transaction->status !== 'success') {
			return $this->_access_denied();
		}

		$type = 'SALINAN';
		$receipt = 'old';

		if ($hasTransaction) {
			$year = date('d-m-Y', strtotime($transaction->created_at));
			$receipt = $this->receiptNumGenerator($transaction->number, $year);
			if ($transaction->receipt_generated_at == null) {
				$transaction->receipt_generated_at = date('Y-m-d H:i:s');
				$transaction->update();
				$type = 'ASAL';
			}
		} else {
			$type = 'ASAL';
			$receipt = $purchase->ref_number ?: ('TV-' . $purchase->id);
		}

		return view('tenders.receipt', compact('tender', 'purchase', 'type', 'receipt', 'hasTransaction'));
	}

	public function document($tender_id, $id)
	{
		$tender   = Tender::findOrFail($tender_id);
		$purchase = TenderVendor::with('transaction')->findOrFail($id);

		if (auth()->user()->hasRole('Vendor') && $purchase->vendor_id != auth()->user()->vendor_id)
			return $this->_access_denied();

		$receipt = 'old';
		$transaction = $purchase->transaction;
		if ($transaction && (int) ($purchase->transaction_id ?? 0) > 0 && $transaction->created_at) {
			$year = date('d-m-Y', strtotime($transaction->created_at));
			$receipt = $this->receiptNumGenerator($transaction->number, $year);
		}

		return view('tenders.document', compact('purchase', 'receipt'));
	}

	public function vendors($id)
	{

		$tender    = Tender::with('siteVisits')->findOrFail($id);
		$purchases = $tender->participants()->has('vendor')->get();

		// Check for winner 
		$count_winner = 0;

		foreach ($purchases as $purchase) {
			if ($purchase->winner == 1) {
				$count_winner++;
			}
		}

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		view()->share('global_ou', $tender->tenderer);
		if ($tender->onlyShowPrices()) {
			$prices = $tender->participants()->where('label', 'NOT LIKE', '')->orderBy(DB::raw('label*1'), 'asc')->orderBy('label', 'asc')->get();
			$winner = $tender->participants()->where('winner', 1)->first();
			return view('tenders.prices', compact('tender', 'prices', 'winner'));
		}

		$canMarkSelesai = $this->canMarkTenderSelesai($tender);

		// Same access rule as the Lawatan Tapak module
		$user = auth()->user();
		$canLawatanTapak = $user && ($user->hasRole('Admin')
			|| ($user->ability(['Agency Admin', 'Agency User', 'Agency Urusetia'], []) && $user->organization_unit_id == $tender->organization_unit_id));

		// Hadir = ticked for every lawatan; shown by the duplicate popup
		$visitIds = $tender->siteVisits->pluck('id');
		$visitCounts = TenderVisitor::whereIn('visit_id', $visitIds)
			->whereIn('vendor_id', $purchases->pluck('vendor_id'))
			->selectRaw('vendor_id, COUNT(DISTINCT visit_id) as n')
			->groupBy('vendor_id')
			->pluck('n', 'vendor_id');
		$listedVendors = $purchases->mapWithKeys(fn ($purchase) => [$purchase->vendor_id => [
			'name' => $purchase->vendor->name,
			'hadir' => (int) ($visitCounts[$purchase->vendor_id] ?? 0) === $visitIds->count(),
		]]);

		return view('tenders.vendors', compact('tender', 'purchases', 'count_winner', 'canMarkSelesai', 'canLawatanTapak', 'listedVendors'));
	}

	public function markSelesai($id)
	{
		$tender = Tender::findOrFail($id);

		if (! $tender->canShowTabs() || ! $this->canMarkTenderSelesai($tender)) {
			return $this->_access_denied();
		}

		app(\App\Services\TenderProcessStatusService::class)->setStatus($tender, TenderProcessStatus::SELESAI);
		TenderHistory::log($tender->id, 'mark-selesai');

		return redirect('tenders/' . $tender->id . '/vendors')->with('success', 'Tender telah ditanda sebagai Selesai.');
	}

	protected function canMarkTenderSelesai(Tender $tender): bool
	{
		if ((int) $tender->status_process_id === TenderProcessStatus::SELESAI) {
			return false;
		}

		return $this->canCloseIklanTender(auth()->user(), $tender);
	}

	/**
	 * Admin, Agency Admin, and holders of Tender:execute may create Tender/Sebut Harga.
	 */
	protected function canCreateTenderOrSebutHarga($user): bool
	{
		if ($user === null) {
			return false;
		}

		return $user->hasRole('Admin')
			|| $user->hasRole('Agency Admin')
			|| $user->can('Tender:execute');
	}

	/**
	 * Iklan-only kaedah never reach SST, so admin, urusetia, and pemilik projek
	 * may close them from Maklumat Syarikat. Other kaedah stay on the SST path.
	 */
	protected function canCloseIklanTender($user, Tender $tender): bool
	{
		if ($user === null || ! $tender->usesIklanDokumen()) {
			return false;
		}

		if ($user->hasRole('Admin') || $user->hasRole('Agency Urusetia')) {
			return true;
		}

		$pemilik = $user->hasRole('Agency User')
			|| $user->hasRole('Agency Admin')
			|| $user->can('Tender:execute');
		if (! $pemilik) {
			return false;
		}

		if ($user->organization_unit_id) {
			return (int) $tender->organization_unit_id === (int) $user->organization_unit_id;
		}

		return (int) $tender->creator_id === (int) $user->id;
	}

	public function eligibles(Request $request, $id)
	{
		$tender = Tender::with('siteVisits')->findOrFail($id);

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		if ($request->ajax()) {
			$canSend = auth()->user() && auth()->user()->ability(['Admin'], []);
			$eligibles = TenderEligible::with('vendor')->whereTenderId($tender->id)
				->whereIn('tender_eligibles.email', [1, 2, 3, 4])
				->whereHas('vendor', function ($query) {
					$query->canParticipate();
				})
				->select(
					'tender_eligibles.id',
					'vendors.registration',
					'vendors.registration as vendor_registration',
					'vendors.name as vendor_name',
					'vendors.name',
					'users.email as user_email',
					'users.email',
					'tender_eligibles.created_at',
					'tender_eligibles.sent_at',
					'tender_eligibles.email as email_status',
					'tender_eligibles.vendor_id'
				)
				->leftJoin('vendors', 'tender_eligibles.vendor_id', '=', 'vendors.id')
				->leftJoin('users', 'users.vendor_id', '=', 'vendors.id');

			$datatable = Datatables::of($eligibles)
				->editColumn('vendor_registration', function ($eligible) {
					// return link_to_route('vendors.show', $eligible->vendor_registration, [$eligible->vendor_id]) . '<br><small>' . $eligible->vendor->status . '</small>';
					return '<a href="' . route('vendors.show', $eligible->vendor_id) . '">' . $eligible->vendor_registration . '</a><br><small>' . $eligible->vendor->status . '</small>';
				})
				->editColumn('vendor_name', function ($eligible) {
					return link_to_route('vendors.show', $eligible->vendor_name, $eligible->vendor_id);
				})
				->editColumn('user_email', function ($eligible) use ($canSend) {
					return $canSend ? $eligible->user_email : '';
				})
				->editColumn('created_at', function ($eligible) {
					return \Carbon\Carbon::parse($eligible->created_at)->format('d/m/Y H:i:s');
				})
				->editColumn('sent_at', function ($eligible) {
					if ((int) $eligible->email_status === 3) {
						return 'Dalam Barisan';
					}
					if ((int) $eligible->email_status === 4) {
						return 'Gagal — perlu dihantar semula';
					}
					return $eligible->sent_at ? \Carbon\Carbon::parse($eligible->sent_at)->format('d/m/Y H:i:s') : boolean_icon(false);
				})
				->addColumn('actions', function ($eligible) use ($tender, $canSend) {
					if (!$canSend) {
						return '';
					}

					if ((int) $eligible->email_status === 3) {
						return '<button type="button" class="btn btn-sm btn-secondary" disabled>Dalam Barisan</button>';
					}
					$label = in_array((int) $eligible->email_status, [2, 4], true) ? 'Hantar Semula' : 'Hantar Emel';
					$class = in_array((int) $eligible->email_status, [2, 4], true) ? 'btn-outline-primary' : 'btn-primary';
					$url = route('tenders.eligibles.send-email', [$tender->id, $eligible->id]);

					return '<button type="button" class="btn btn-sm ' . $class . ' btn-send-eligible-email"'
						. ' data-url="' . e($url) . '"'
						. ' data-name="' . e($eligible->vendor_name) . '">'
						. '<i class="ti ti-mail me-1"></i>' . $label
						. '</button>';
				});

			return $datatable->rawColumns(['vendor_registration', 'vendor_name', 'created_at', 'sent_at', 'actions'])->make();
		}

		return view('tenders.eligibles', compact('tender'));
	}

	/**
	 * Queue one eligible vendor email; sent_at is recorded only after SMTP acceptance.
	 */
	public function sendEligibleEmail(Request $request, $id, $eligible)
	{
		if (!auth()->user() || !auth()->user()->ability(['Admin'], [])) {
			return $this->_access_denied();
		}

		$tender = Tender::findOrFail($id);
		if (!$tender->canShowTabs()) {
			return $this->_access_denied();
		}

		$eligibleRecord = TenderEligible::with('vendor.user')
			->where('tender_id', $tender->id)
			->findOrFail($eligible);

		if ((int) $eligibleRecord->email === 3) {
			$result = ['success' => false, 'message' => 'Emel syarikat ini sudah berada dalam barisan penghantaran.'];
			if ($request->ajax() || $request->wantsJson()) {
				return response()->json($result, 409);
			}
			return redirect()->route('tenders.eligibles', $tender->id)->with('error', $result['message']);
		}

		$result = $this->dispatchEligibleEmail($eligibleRecord, $tender);

		if ($request->ajax() || $request->wantsJson()) {
			return response()->json($result, $result['success'] ? 200 : 422);
		}

		return redirect()
			->route('tenders.eligibles', $tender->id)
			->with($result['success'] ? 'success' : 'error', $result['message']);
	}

	/**
	 * Blast eligibility emails to all vendors on this tender that have not been emailed yet.
	 */
	public function blastEligibleEmails(Request $request, $id)
	{
		if (!auth()->user() || !auth()->user()->ability(['Admin'], [])) {
			return $this->_access_denied();
		}

		$tender = Tender::findOrFail($id);
		if (!$tender->canShowTabs()) {
			return $this->_access_denied();
		}

		$eligibles = TenderEligible::with('vendor.user')
			->where('tender_id', $tender->id)
			->whereIn('email', [1, 4])
			->whereNull('sent_at')
			->whereHas('vendor', function ($query) {
				$query->canParticipate();
			})
			->get();

		$queued = 0;
		$failed = 0;
		$errors = [];

		foreach ($eligibles as $eligibleRecord) {
			$result = $this->dispatchEligibleEmail($eligibleRecord, $tender);
			if ($result['success']) {
				$queued++;
			} else {
				$failed++;
				$errors[] = ($eligibleRecord->vendor->name ?? 'Syarikat') . ': ' . $result['message'];
			}
		}

		$message = $queued > 0
			? "Emel layak dimasukkan ke barisan penghantaran untuk {$queued} syarikat."
			: 'Tiada emel dimasukkan ke barisan penghantaran.';
		if ($failed > 0) {
			$message .= " {$failed} gagal.";
		}

		if ($request->ajax() || $request->wantsJson()) {
			return response()->json([
				'success' => $queued > 0 || $failed === 0,
				'message' => $message,
				'queued' => $queued,
				'failed' => $failed,
				'errors' => $errors,
			], ($queued > 0 || $eligibles->isEmpty()) ? 200 : 422);
		}

		return redirect()
			->route('tenders.eligibles', $tender->id)
			->with($queued > 0 ? 'success' : 'error', $message);
	}

	/**
	 * Send one eligibility email and update its queue/send status.
	 *
	 * @return array{success:bool,message:string}
	 */
	protected function dispatchEligibleEmail(TenderEligible $eligible, Tender $tender): array
	{
		$vendor = $eligible->vendor;
		$user = $vendor ? $vendor->user : null;
		$to = trim((string) ($user->email ?? ''));

		if (!$vendor || !$user) {
			$eligible->update(['email' => 0, 'sent_at' => null]);
			return ['success' => false, 'message' => 'Syarikat atau pengguna tidak dijumpai.'];
		}

		if (!$vendor->canParticipateInTenders()) {
			$eligible->update(['email' => 0, 'sent_at' => null]);
			return ['success' => false, 'message' => 'Syarikat tidak memenuhi syarat penyertaan semasa.'];
		}

		if ($user->isEmailBlacklist()) {
			$eligible->update(['email' => 0, 'sent_at' => null]);
			return ['success' => false, 'message' => 'Emel syarikat berada dalam senarai hitam.'];
		}

		if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
			$eligible->update(['email' => 0, 'sent_at' => null]);
			return ['success' => false, 'message' => 'Alamat emel tidak sah.'];
		}

		$subject = 'Sistem Tender Online Selangor: Layak Sertai Tender / Sebut Harga - ' . $tender->name;
		$status = $this->sendMail('html', $to, $subject, '', 'tenders.emails.eligible', [
			'tender_id' => $tender->id,
			'vendor_id' => $vendor->id,
		], [], ['tender_eligible_id' => $eligible->id]);

		if ($status === 'Email send to queue') {
			$eligible->update(['email' => 3, 'sent_at' => null]);
			return ['success' => true, 'message' => 'Emel dimasukkan ke dalam barisan penghantaran.'];
		}

		if ($status === 'Email sent via Laravel mailer') {
			$eligible->update(['email' => 2, 'sent_at' => now()]);
			return [
				'success' => true,
				'message' => 'Emel diterima oleh mailer untuk penghantaran.',
				'sent_at' => Carbon::parse($eligible->fresh()->sent_at)->format('d/m/Y H:i:s'),
			];
		}

		$eligible->update(['email' => 4, 'sent_at' => null]);

		if (!$this->emailSendSucceeded((string) $status)) {
			return ['success' => false, 'message' => 'Gagal menghantar emel. Semak log pelayan untuk maklumat lanjut.'];
		}

		return ['success' => false, 'message' => 'Gagal menghantar emel.'];
	}

	public function printVendors($id)
	{
		$tender    = Tender::with('siteVisits')->findOrFail($id);
		$purchases = $tender->participants()->has('vendor')->get();

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		return view('tenders.print_vendors', compact('tender', 'purchases'));
	}

	public function updateVendors(Request $request, $id)
	{

		$tender     = Tender::with('siteVisits')->findOrFail($id);
		$purchases  = $tender->participants;
		$existingVendorIds = $purchases->pluck('vendor_id')->map(fn($vendorId) => (int) $vendorId)->all();

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		$data = $request->all();
		$deleteIds = array_values(array_unique(array_filter(array_map(
			'intval',
			(array) ($data['delete'] ?? [])
		))));

		if ($deleteIds !== []) {
			$tender->participants()->whereIn('id', $deleteIds)->delete();
		}

		$tender->participants()->update(['winner' => 0]);

		// foreach ($tender->participants as $purchase) {  // REVERT: original, stale copies lost a re-saved winner
		foreach ($tender->participants()->get() as $purchase) {
			if (in_array((int) $purchase->id, $deleteIds, true)) {
				continue;
			}

			if (isset($data['briefing']) && isset($data['briefing'][$purchase->id])) {
				$purchase->briefing = 1;
			} else {
				$purchase->briefing = 0;
			}

			if (isset($data['participate']) && isset($data['participate'][$purchase->id]) && !$purchase->participate) {
				$purchase->participate = 1;
				$purchase->ref_number  = TenderVendor::generateNumber($tender->id);
				$purchase->amount      = $tender->price;
			}

			if (isset($data['winner']) && $data['winner'] == $purchase->id) {
				$purchase->winner           = 1;
				$purchase->project_timeline = $data['project_timeline'];
			}

			if (isset($data['price']) && $data['price'][$purchase->id]) $purchase->price = $data['price'][$purchase->id];
			if (isset($data['label']) && $data['label'][$purchase->id]) $purchase->label = $data['label'][$purchase->id];

			$purchase->save();
		}

		// Kehadiran lawatan tapak is confirmed in the Lawatan Tapak module only


		if (!empty($data['vendor_ids'])) {
			$ids = array_values(array_unique(array_filter(array_map(
				'intval',
				preg_split('/\s*,\s*/', (string) $data['vendor_ids'])
			))));
			$newIds = array_diff($ids, $existingVendorIds);
			// Added companies are never marked bought: Iklan Sahaja cannot be purchased online (paid at the agency counter), Online pays via FPX
			$recordsCounterPurchase = false;

			foreach ($newIds as $vendorId) {
				if (!Vendor::query()->whereKey($vendorId)->exists()) {
					continue;
				}

				$row = ['vendor_id' => $vendorId];

				if ($recordsCounterPurchase) {
					$row['participate'] = 1;
					$row['amount'] = $tender->price;
					$row['ref_number'] = TenderVendor::generateNumber($tender->id);
				}

				$tender->participants()->save(new TenderVendor($row));
			}
		}

		// kod_pembekal assigned when vendor hantar dokumen, not when invited/purchased

		TenderHistory::log($tender->id, 'update-vendors');

		return redirect('tenders/' . $tender->id . '/vendors')->with('success', 'Maklumat Syarikat dikemaskini.');
	}

	public function exception(Request $request, $id)
	{
		$tender = Tender::with('siteVisits')->findOrFail($id);

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		$data   = $request->all();

		$vendor = Vendor::find($data['exception_id']);

		if (empty($vendor) || ! $vendor->canParticipateInTenders()) {
			return redirect('tenders/' . $tender->id . '/vendors')->with('error', 'Syarikat dipilih tidak layak untuk diberi kebenaran khas.');
		}

		$participate = $tender->participants()->whereVendorId($vendor->id)->first();

		if ($participate && $participate->exception == 1) {
			return redirect('tenders/' . $tender->id . '/vendors')->with('error', 'Syarikat dipilih telah diberi kebenaran khas.');
		}

		if (!$participate)
			$participate = new TenderVendor(['vendor_id' => $vendor->id, 'tender_id' => $tender->id]);

		$participate->exception = 1;
		$participate->save();

		TenderHistory::log($tender->id, 'update-vendors');

		return redirect('tenders/' . $tender->id . '/vendors')->with('success', 'Maklumat Kebenaran Khas disimpan.');
	}

	public function updateInvites(Request $request, $id)
	{
		$tender     = Tender::with('invites')->findOrFail($id);
		$invites    = $tender->invites;
		$tender_ids = $invites->pluck('vendor_id')->toArray();

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		$data = $request->all();

		if (!empty($data['invite_ids'])) {
			$ids     = explode(',', $data['invite_ids']);
			$new_ids = array_diff($ids, $tender_ids);

			foreach ($new_ids as $vendor_id) {
				$tender->invites()->save(new TenderInvite([
					'vendor_id' => $vendor_id
				]));
			}
		}

		if (isset($data['deleted_invites'])) {
			foreach ($data['deleted_invites'] as $index => $id) {
				$participate = $tender->participants()->where('vendor_id', $id)->first();

				if (!$participate) {
					$tender->invites()->where('vendor_id', $id)->delete();
				}
			}
		}

		TenderHistory::log($tender->id, 'update-invites');

		return redirect('tenders/' . $tender->id . '#tf-invites')->with('success', 'Maklumat Jemputan dikemaskini.');
	}

	public function publish(Request $request, $id)
	{
		$tender = Tender::findOrFail($id);

		if (!$tender->canPublish()) {
			return $this->_access_denied();
		}
		if ($tender->publishedByKetuaJabatan()) {
			return redirect('tenders/' . $tender->id)->with('error', 'Tender / Sebut Harga ini telah disiarkan.');
		}

		DB::beginTransaction();
		try {
			$tender = Tender::query()->whereKey($id)->lockForUpdate()->firstOrFail();

			if (!$tender->canPublish()) {
				DB::rollBack();
				return $this->_access_denied();
			}
			if ($tender->publishedByKetuaJabatan()) {
				DB::rollBack();
				return redirect('tenders/' . $tender->id)->with('error', 'Tender / Sebut Harga ini telah disiarkan.');
			}

			$approval          = new Approval;
			$approval->user_id = auth()->user()->id;
			$approval->save();

			// $tender->approver_id = $approval->id; // OLD CODE BUG: stores approval record ID, not user ID — FK references users.id
			$tender->approver_id = auth()->user()->id;

			// Siar opens vendor submission. Older tenders stay below status 5 because
			// publish never advanced the process status.
			if ((int) ($tender->status_process_id ?? 0) < TenderProcessStatus::PENYEDIAAN_IKLAN) {
				$tender->status_process_id = TenderProcessStatus::PENYEDIAAN_IKLAN;
			}

			$tender->save();
			DB::commit();
		} catch (\Throwable $e) {
			DB::rollBack();
			throw $e;
		}

		// Heavy post-publish work runs after the HTTP response so the gateway
		// does not 504 while eligible vendors / invite emails are processed.
		if (($tender->invitation == 1) && (!$request->get('email'))) {
			SendTenderInviteEmails::dispatch($tender->id)->afterResponse();
		} else {
			GenerateEligible::dispatch($tender->id, 1)->afterResponse();
		}

		TenderHistory::log($tender->id, 'publish');

		return redirect('tenders/' . $tender->id)->with('success', 'Tender / Sebut Harga berjaya disiarkan.');
	}

	public function cancel($id)
	{
		$tender = Tender::findOrFail($id);

		if (!$tender->canUpdate())
			return $this->_access_denied();
		if (empty($tender->approver_id))
			return redirect('tenders/' . $tender->id)->with('error', 'Tender / Sebut Harga belum disiarkan.');

		// Rewinding to Penyediaan Iklan is only safe before vendor documents are in.
		if ((int) ($tender->status_process_id ?? 0) >= TenderProcessStatus::HANTAR_DOKUMEN_SYARIKAT)
			return redirect('tenders/' . $tender->id)->with('error', 'Tender / Sebut Harga tidak boleh dibatal siar kerana proses telah melepasi peringkat penghantaran dokumen syarikat.');

		$tender->approver_id = null;

		// Allow re-editing Penyediaan Iklan after unpublish.
		if ((int) ($tender->status_process_id ?? 0) >= TenderProcessStatus::PENYEDIAAN_IKLAN) {
			$tender->status_process_id = TenderProcessStatus::penyediaanIklanListStatus();
		}

		$tender->save();

		TenderHistory::log($tender->id, 'unpublish');

		return redirect('tenders/' . $tender->id)->with('success', 'Tender / Sebut Harga telah di batal siar.');
	}

	public function publishPrices($id)
	{
		$tender = Tender::findOrFail($id);

		if (!$tender->canShowPrices())
			$this->_access_denied();

		if (!$tender->publish_prices) {
			$approval          = new Approval;
			$approval->user_id = auth()->user()->id;
			$approval->save();

			$tender->publish_prices = $approval->id;
			TenderHistory::log($tender->id, 'publish-prices');
		} else {
			$tender->publish_prices = 0;
			TenderHistory::log($tender->id, 'unpublish-prices');
		}

		$tender->save();

		return redirect('tenders/' . $tender->id)->with('success', 'Carta Tender telah dikemaskini.');
	}

	public function publishWinner($id)
	{
		$tender = Tender::findOrFail($id);

		if (!$tender->canShowPrices())
			$this->_access_denied();

		$winner = $tender->participants()->where('winner', 1)->first();

		if (!$winner)
			return redirect('tenders/' . $tender->id . '/vendors')->with('error', 'Sila pilih Penender Berjaya dahulu.');

		if (!$tender->publish_winner) {
			$approval          = new Approval;
			$approval->user_id = auth()->user()->id;
			$approval->save();

			$tender->publish_winner = $approval->id;
			TenderHistory::log($tender->id, 'publish-winner');
		} else {
			$tender->publish_winner = 0;
			TenderHistory::log($tender->id, 'unpublish-winner');
		}

		$tender->save();

		return redirect('tenders/' . $tender->id . '/vendors')->with('success', 'Penender Berjaya telah diumumkan.');
	}

	public function vendor($tender_id, $id)
	{
		$tender = Tender::findOrFail($tender_id);

		if (!$tender->canUpdate())
			return $this->_access_denied();

		$participate = $tender->participants()->where('vendor_id', $id)->first();
		$invite      = $tender->invites()->where('vendor_id', $id)->first();

		if (!($participate || $invite))
			return $this->_access_denied();

		$vendor = isset($participate) ? $participate->vendor : $invite->vendor;

		$transactions = $vendor->transactions()->where('type', 'subscription')->where('status', 'success')->get();

		foreach ($transactions as $transaction) {
			$transaction->subscription_id = $transaction->subscription->id;
			$transaction->start_date = Carbon::parse($transaction->subscription->start_date)->format('d/m/Y');
			$transaction->end_date = Carbon::parse($transaction->subscription->end_date)->format('d/m/Y');
		}

		return view('tenders.vendor', compact('tender', 'vendor', 'transactions'));
	}

	public function template($tender_id)
	{
		$tender = Tender::findOrFail($tender_id);
		if (!$tender->canUpdate())
			return $this->_access_denied();

		$response = new StreamedResponse(function () use ($tender) {
			$handle   = fopen('php://output', 'w');

			$headers = [
				'No. Syarikat',
				'Nama Syarikat'
			];
			$content = [
				'123456',
				'ACME Corp'
			];

			if ($tender->hasBriefing()) {
				$headers[] = 'Taklimat';
				$content[] = '1';
			}

			foreach ($tender->siteVisits()->orderBy('id', 'asc')->get() as $visit) {
				$headers[] = 'LT' . $visit->id;
				$content[] = '1';
			}

			fputcsv($handle, $headers);
			fputcsv($handle, $content);

			fclose($handle);
		}, 200, [
			'Content-Type' => 'text/csv',
			'Content-Disposition' => 'attachment; filename="template-' . $tender->id . '.csv"',
		]);

		return $response;
	}

	public function bulkUpdate(Request $request, $tender_id)
	{
		$tender = Tender::findOrFail($tender_id);
		if (!$tender->canUpdate())
			return $this->_access_denied();

		if (!$request->file('file'))
			return redirect()->back()->with('error', 'Sila muat naik fail data Maklumat Syarikat');

		$file   = $request->file('file');
		$handle = fopen($file->getRealPath(), 'r+');
		$csv    = [];
		$data   = [];

		while (!feof($handle)) {
			$extracted_csv_data = fgetcsv($handle);
			if ($extracted_csv_data !== false) {
				$csv[] = $extracted_csv_data;
			}
		}

		fclose($handle);

		$headers = array_shift($csv);
		foreach ($csv as $c) {
			$current = [];
			foreach ($headers as $index => $header) {
				$current[$header] = $c[$index];
			}
			$data[] = $current;
		}

		$visit_ids = $tender->siteVisits()->pluck('id');
		$vendors   = [];
		$notfound  = [];

		foreach ($data as $d) {
			$vendor = Vendor::whereRegistration($d['No. Syarikat'])->first();
			if (empty($vendor)) {
				$notfound[$d['No. Syarikat']] = $d['Nama Syarikat'];
				continue;
			}

			$tv = TenderVendor::whereVendorId($vendor->id)->whereTenderId($tender->id)->first();

			if (empty($tv)) {
				$tv = new TenderVendor(['vendor_id' => $vendor->id, 'tender_id' => $tender->id]);
			}

			if (isset($d['Taklimat'])) {
				$tv->briefing = $d['Taklimat'];
			} else {
				$tv->briefing = 0;
			}

			if (isset($d['Harga'])) {
				$tv->price = $d['Harga'];
			}

			if (isset($d['Label'])) {
				$tv->label = $d['Label'];
			}

			$tv->save();

			foreach ($headers as $header) {
				if (in_array($header, ['No. Syarikat', 'Nama Syarikat', 'Taklimat', 'Harga', 'Label']))
					continue;

				$visit_id = (int) str_replace('LT', '', $header);
				if (!in_array($visit_id, $visit_ids))
					continue;

				$tv1 = TenderVisitor::whereVisitId($visit_id)->whereVendorId($vendor->id)->first();

				if (empty($tv1)) {
					$visit            = new TenderVisitor;
					$visit->visit_id  = $visit_id;
					$visit->vendor_id = $vendor->id;
					$visit->save();
				}
			}
		}

		return redirect()->back()->with('success', 'Maklumat Syarikat telah dikemasini.')->with('bulk_errors', $notfound);
	}

	/**
	 * Constructor
	 */

	public function __construct()
	{
		$this->middleware(function ($request, $next) {
			$user = auth()->user();
			if (!$user || $user->hasRole('Admin') || $user->hasRole('Vendor')) {
				return $next($request);
			}

			$identifier = $request->route('tender_id')
				?? $request->route('tender')
				?? $request->input('tender_id')
				?? $request->query('tender_id');

			$route = $request->route();
			if ($identifier === null && str_contains((string) ($route?->uri() ?? ''), 'tender')) {
				// Kebenaran Khas Lulus: {id} is the exception id, not the tender id.
				$identifier = $route->getActionMethod() === 'approve_exception'
					? ExceptionTender::find($request->route('id'))?->tender_id
					: $request->route('id');
			}

			if ($identifier instanceof Tender) {
				$tender = $identifier;
			} elseif ($identifier !== null && $identifier !== '') {
				$query = Tender::query();
				$tender = is_numeric($identifier)
					? $query->find((int) $identifier)
					: $query->where('uuid', $identifier)
						->orWhere('no_tender', $identifier)
						->orWhere('ref_number', $identifier)
						->first();

				$this->assertOwnAgency($tender);
			} else {
				$tender = null;
			}

			if ($tender) {
				$this->assertOwnAgency($tender);
			}

			return $next($request);
		});

		// parent::__construct();
		// view()->share('controller', 'Tender');
		// 	Config::set('former::TwitterBootstrap3.labelWidths', [
		// 		'large' => 2,
		// 		'small' => 2,
		// 	]);
		// 	Config::set('former::TwitterBootstrap3.viewports', [
		// 		'large'  => 'lg',
		// 		'medium' => 'md',
		// 		'small'  => 'sm',
		// 		'mini'   => 'xs',
		// 	]);
		// Asset::push('js', 'tender-vue');
		// Asset::push('css', 'form');
	}

	public function sendEligible()
	{
		if (!auth()->user() || !auth()->user()->ability(['Admin'], [])) {
			return $this->_access_denied();
		}

		$eligibles = TenderEligible::with('tender', 'vendor.user')->whereNull('sent_at')
			->where('email', 1)
			->whereHas('vendor', function ($q) {
				$q->canParticipate();
			})
			->whereHas('tender', function ($q) {
				$q->whereRaw("submission_datetime > current_date");
			})
			->orderByDesc('tender_id')
			->orderBy('id')
			->limit(500)
			->get();

		foreach ($eligibles as $eligible) {
			$tender = $eligible->tender;
			if ($tender) {
				$this->dispatchEligibleEmail($eligible, $tender);
			}
		}

		return view('home.version-histories');
	}

	public function storeException(Request $request)
	{
		$user = auth()->user();
		$request['vendor_id'] = $user->vendor_id;
		$request['user_id'] = $user->id;

		$exception = ExceptionTender::where('vendor_id', $user->vendor_id)->where('tender_id', $request['tender_id'])->first();

		if (!$exception) {
			$exception = new ExceptionTender();
		} else {
			$request['rejection_reason'] = null;
			$request['rejection_template_id'] = null;
			$request['status'] = 0;
		}

		$data = $request->except('exception_letter');
		$exception->fill($data);

		if (!$exception->save())
			return $this->_validation_error($exception);

		return redirect('tenders/' . $request->tender_id)->with('success', $this->created_message);
	}


	public function exceptions($id)
	{

		if (!ExceptionTender::canList()) {
			return $this->_access_denied();
		}

		$tender    = Tender::with('siteVisits')->findOrFail($id);
		$exceptions = $tender->exceptions()->with('files')->orderBy('status', 'asc')->get();
		$templates = RejectTemplate::where('applicable_2', 1)->get(['id', 'title', 'content']);

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		view()->share('global_ou', $tender->tenderer);

		return view('tenders.exceptions', compact('tender', 'exceptions', 'templates'));
	}

	public function approve_exception($id)
	{
		if (!ExceptionTender::canApprove())
			return $this->_access_denied();


		$exception = ExceptionTender::findOrFail($id);
		$tender = Tender::with('siteVisits')->findOrFail($exception->tender_id);

		if (!$tender->canShowTabs())
			return $this->_access_denied();

		$vendor = Vendor::find($exception->vendor->id);

		if (empty($vendor) || ! $vendor->canParticipateInTenders()) {
			return redirect('tenders/' . $tender->id . '/exceptions')->with('error', 'Syarikat dipilih tidak layak untuk diberi kebenaran khas.');
		}

		$participate = $tender->participants()->whereVendorId($vendor->id)->first();

		if ($participate && $participate->exception == 1) {
			return redirect('tenders/' . $tender->id . '/exceptions')->with('error', 'Syarikat dipilih telah diberi kebenaran khas.');
		}

		if (!$participate)
			$participate = new TenderVendor(['vendor_id' => $vendor->id, 'tender_id' => $tender->id]);

		$participate->exception = 1;
		$participate->save();

		TenderHistory::log($tender->id, 'exception');

		$exception->status = 1;
		$exception->rejection_reason = null;
		$exception->rejection_template_id = null;
		$exception->save();
		return redirect('tenders/' . $tender->id . '/exceptions')->with('success', 'Permohonan kebenaran khas diterima');
	}

	public function reject_exception(Request $request, $id, $exception_id)
	{
		if (!ExceptionTender::canApprove())
			return $this->_access_denied();

		$template = null;
		$rejection_reason = null;
		if ($request->template != null) {
			$template = json_encode($request->template);
		}
		if ($request->reason != '') {
			$rejection_reason = $request->reason;
		}
		$exception = ExceptionTender::where('tender_id', $id)->findOrFail($exception_id);
		$exception->status = 2;
		$exception->rejection_reason = $rejection_reason;
		$exception->rejection_template_id = $template;
		$exception->save();

		session()->flash('info', 'Permohonan Ditolak.');
		return 'true';
	}

	public function regen_tender_eligible(Request $request)
	{
		$validated = $request->validate([
			'tender_id' => ['required', 'integer', 'min:1'],
		]);

		$tender = Tender::findOrFail($validated['tender_id']);

		if ($tender->approver_id < 1) {
			return response()->json(["status" => "Tender is not published yet"], 409);
		}

		$this->generateEligible($tender->id);

		// TenderHistory::log($tender->id, 'publish');

		return response()->json(["status" => "Tender Eligible regenerated successfully"]);
	}
}
