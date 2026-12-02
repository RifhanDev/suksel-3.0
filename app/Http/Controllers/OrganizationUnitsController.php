<?php

namespace App\Http\Controllers;

use App\Models\Tender as ModelsTender;
use App\Models\TenderVendor;
use Illuminate\Http\Request;
use Datatables;
use DB;
use Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use App\OrganizationType;
use App\OrganizationUnit;
use App\VendorCode;
use App\Tender;
use App\News;


class OrganizationUnitsController extends Controller
{
	/**
	 * Display a listing of organizationunits
	 *
	 * @return Response
	 */
	public function index(Request $request, $type_id = null)
	{
		$type = null;
		$parent = null;

		if ($request->type) {
			$type = OrganizationType::findOrFail($request->type);
		}

		if ($request->parent) {
			$parent = OrganizationUnit::findOrFail($request->parent);
		}

		if ($request->ajax()) {
			$fields = [
				'organization_units.id',
				'organization_units.name',
				'organization_units.address',
				'organization_units.tel',
				'organization_units.type_id'
			];

			$organization_units = OrganizationUnit::select($fields);

			if (isset($type)) {
				$organization_units = $organization_units->where('type_id', $type->id);
				// if ($type->id == 1) {
				// 	$organization_units = $organization_units->whereIn('depth', [0, 1]);
				// } else {
				// 	$organization_units = $organization_units->where('depth', 0);
				// }
			} elseif (isset($parent)) {
				$organization_units = $parent->descendantsAndSelf()->select($fields);
			} else {
				$organization_units = $organization_units->with('type');
			}

			$datatable = Datatables::of($organization_units)
				->addColumn('actions', function ($organization_unit) use ($request) {
					$actions   = [];
                    
                    $isAuth = auth()->check() && !auth()->user()->hasRole('Vendor');
                    $btnCls = $isAuth ? 'rounded-8 px-3 text-nowrap' : 'text-nowrap';

                    if ($organization_unit->canShow())
                        $actions[] = '<a href="' . route('agencies.show', $organization_unit->id) . '" class="btn btn-sm btn-primary ' . $btnCls . '">Lihat Tender</a>';

                    if (($organization_unit->type_id > 3) && ($organization_unit->canShow()) && ($organization_unit->children()->count() > 0) && ($organization_unit->id != $request->parent))
                        $actions[] = '<a href="' . route('agencies.index', ['parent' => $organization_unit->id]) . '" class="btn btn-sm btn-warning ' . $btnCls . '">Agensi Bawahan</a>';

                    if ($organization_unit->canUpdate())
                        $actions[] = '<a href="' . route('agencies.edit', $organization_unit->id) . '" class="btn btn-sm btn-warning ' . $btnCls . '">Kemaskini</a>';

                    return '<div class="d-flex gap-2 justify-content-center flex-nowrap">' . implode('', $actions) . '</div>';
				})
				->removeColumn('id');

			if (isset($type)) {
				$datatable = $datatable->removeColumn('type_id');
				$datatable->rawColumns(['name', 'address', 'tel', 'actions']);
			} else {
				$datatable = $datatable->editColumn('type_id', function ($ou) {
					return isset($ou->type) ? $ou->type->name : '';
				});
				$datatable->rawColumns(['name', 'address', 'tel', 'type_id', 'actions']);
			}

			return $datatable->make(true);
		}

		// [OLD CODE] return view('organizationunits.index', compact('type', 'parent'));
		// Serve index_auth (v3.master layout) for logged-in non-Vendor users,
		// otherwise serve index (modernLanding layout) for public / Vendor users.
		$view = (Auth::check() && !Auth::user()->hasRole('Vendor'))
			? 'organizationunits.index_auth'
			: 'organizationunits.index';
		return view($view, compact('type', 'parent'));
	}

	/**
	 * Show the form for creating a new organizationunit
	 *
	 * @return Response
	 */
	public function create(Request $request)
	{
		if ($request->ajax()) {
			return _ajax_denied();
		}
		if (!OrganizationUnit::canCreate()) {
			return $this->_access_denied();
		}
		return view('organizationunits.create');
	}

	/**
	 * Store a newly created organizationunit in storage.
	 *
	 * @return Response
	 */
	public function store(Request $request)
	{
		$validator = Validator::make($data = $request->all(), OrganizationUnit::$rules['store']);
		if (!OrganizationUnit::canCreate()) {
			return $this->_access_denied();
		}
		if ($validator->fails()) {
			return $this->_validation_error($validator->messages());
		}
		$organizationunit = OrganizationUnit::create($data);
		if (!isset($organizationunit->id)) {
			return $this->_create_error();
		}
		if (isset($data['parent_id'])) {
			$parent = OrganizationUnit::find($data['parent_id']);
			if ($parent) {
				$organizationunit->makeChildOf($parent);
				$parent->touch();
			}
		}
		if ($request->ajax()) {
			return response()->json($organizationunit->toJson(), 201);
		}
		return redirect('agencies')->with('success', $this->created_message);
	}

	/**
	 * Display the specified organizationunit.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function agency(Request $request, $id)
	{
		$organizationunit = OrganizationUnit::findOrFail($id);
		$tenders          = Tender::where('organization_unit_id', $organizationunit->id)
			->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])
			->orderBy('created_at', 'desc')
			->orderBy('name', 'asc');

		if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canViewInternal($organizationunit->id))
		{
			$tenders = $tenders->where(function ($query)
			{
				$query->advertised()->forPublic()->published()->open();
			});
		}

		switch ($request->type) 
		{
			case 'tenders':
				$tenders = $tenders->whereType('tender');
				$path    = url('agency', $organizationunit->id) . '?type=tenders';
				break;
			case 'quotations':
				$tenders = $tenders->whereType('quotation');
				$path    = url('agency', $organizationunit->id) . '?type=quotations';
				break;
			default:
				$tenders = $tenders;
				$path    = url('agency', $organizationunit->id);
				break;
		}

		switch ($request->state)
		{
			case 1:
				$tenders = $tenders->whereNull('approver_id');
				$path    = url('agency', $organizationunit->id) . '?state=1';
				break;
			case 2:
				// Temporarily commented out to fix column issue
				$tenders = $tenders->whereNotNull('approver_id')->where('publish_prices', 0)->where('publish_winner', 0);
				// $tenders = $tenders->where('publish_prices', 0)->where('publish_winner', 0);
				$path    = url('agency', $organizationunit->id) . '?state=2';
				break;
			case 3:
				// Temporarily commented out to fix column issue
				$tenders = $tenders->whereNotNull('approver_id')->where('publish_prices', '>', 0)->where('publish_winner', 0);
				// $tenders = $tenders->where('publish_prices', '>', 0)->where('publish_winner', 0);
				$path    = url('agency', $organizationunit->id) . '?state=3';
				break;
		}

		if ($request->ajax())
		{
			// Filter card, same rules as the admin Senarai Tender
			if ($request->filled('filter_no_tender')) {
				$keyword = '%' . trim($request->input('filter_no_tender')) . '%';
				$tenders->where(fn ($q) => $q->where('no_tender', 'like', $keyword)->orWhere('ref_number', 'like', $keyword));
			}

			if ($request->filled('filter_tajuk')) {
				$tenders->where('name', 'like', '%' . trim($request->input('filter_tajuk')) . '%');
			}

			if ($request->filled('filter_tarikh')) {
				try {
					$date = Carbon::createFromFormat('!d/m/Y', trim($request->input('filter_tarikh')))->format('Y-m-d');
					$tenders->where(fn ($q) => $q->whereDate('document_start_date', $date)->orWhereDate('submission_datetime', $date));
				} catch (\Throwable $e) {
					$tenders->whereRaw('1 = 0');
				}
			}

			$tenders = $tenders->select(
			[
				'id',
			'uuid',
				'name',
				'document_start_date',
				'submission_datetime',
				'price',
				'organization_unit_id',
				'publish_prices',
				'approver_id',
				'publish_winner',
				'briefing_required',
				'briefing_address',
				'briefing_datetime',
				'ref_number',
				'no_tender',
				'created_at',
				'tender_peringkat',
				'kaedah_dokumen_id',
				// Lajur untuk label status (TenderStatusPresenter) — elak status dianggap 0.
				'type',
				'status_process_id',
				'only_advertise',
				'advertise_stop_date',
				'is_ebidding',
				'ebidding_process_stage_id',
			])->with('kaedahDokumen');

			$datatable = Datatables::of($tenders)->editColumn('name', function ($tender)
			{
					$string   = [];
					$string[] = '<small><strong>' . e($tender->displayNoTender()) . '</strong></small>';
					if(!auth()->check())
					{
						$string[] = link_to_route('tender.show', e($tender->name), $tender->id, ['class' => 'table-tender-title']);
					}
					else
					{
						$string[] = link_to_route('tender.show', e($tender->name), $tender->id, ['class' => 'table-tender-title']);
					}
					// $string[] = link_to_route('tender.show', $tender->name, $tender->id, ['class' => 'table-tender-title']);

					if ($tender->briefing_required)
					{
						$string[] = '';
						$string[] = '<span class="glyphicon glyphicon-bullhorn"></span> <b><u><small>Kehadiran Taklimat Diwajibkan</small></u></b>';
						$string[] = Carbon::parse($tender->briefing_datetime)->format('j M Y H:i');
						$string[] = nl2br(e($tender->briefing_address));
					}

					if (count($tender->siteVisits) > 0)
					{
						$string[] = '';
						$string[] = '<span class="glyphicon glyphicon-road"></span> <b><u><small>Lawatan Tapak</small></u></b>';

						foreach ($tender->siteVisits->sortBy('id') as $visit) {
							$string[] = '';
							$string[] = Carbon::parse($visit->datetime)->format('j M Y H:i');
							$visitAddress = html_entity_decode((string) $visit->address, ENT_QUOTES | ENT_HTML5, 'UTF-8');
							$string[] = nl2br(e($visitAddress));

							if ($visit->required) {
								$string[] = '<small><span class="glyphicon glyphicon-ok"></span> Wajib Hadir</small>';
							}
						}
					}

					return implode('<br>', $string);
			})
			->editColumn('document_start_date', function ($tender)
			{
				return Carbon::parse($tender->document_start_date)->format('j M Y');
			})
			->editColumn('submission_datetime', function ($tender)
			{
				return Carbon::parse($tender->submission_datetime)->format('j M Y');
			})
			->editColumn('price', function ($tender)
			{
				return sprintf('RM %.2f', $tender->price);
			})
			// Teks status sahaja, sepadan dengan senarai admin. Butang Lantik
			// dahulunya dipaparkan di sini tanpa logik peringkat dan tanpa modal;
			// ia kini berada dalam kolum 'actions' melalui CommitteeAction.
			->addColumn('status', function ($tender)
			{
				return \App\Support\TenderStatusPresenter::html($tender);
			})
			->addColumn('codes', function ($tender)
			{
				$string = '';

				if (count($tender->mof_codes) > 0)
				{
					$string    .= '<strong><u>MOF</u></strong><br>';

					foreach (tender_code_groups_display($tender->mof_code_groups_by_code) as $order => $data) {
						$code_count = count($data['codes']);
						$i          = 1;
						$string     .= '<small>';

						foreach ($data['codes'] as $id => $code) {
							$string .= $code;
							if ($i   != $code_count)
								$string .= tender_code_rule_html($data['inner_rule'], 'or');
							$i++;
						}

						$string .= '</small>';

						if ($data['join_after'] !== null)
							$string .= '<br>' . tender_code_rule_html($data['join_after']) . '<br>';
					}

					$string .= '<br><br>';
				}

				if (count($tender->cidb_grades) > 0)
				{
					$string .= '<strong><u>Gred CIDB</u></strong><br><small>';

					foreach ($tender->cidb_grades as $code)
						$string .= $code->code->code . '&nbsp;&nbsp;';

					$string .= '</small><br><br>';
				}

				if (count($tender->cidb_codes) > 0)
				{
					$string    .= '<strong><u>CIDB</u></strong><br>';

					foreach (tender_code_groups_display($tender->cidb_code_groups_by_code) as $order => $data) {
						$code_count = count($data['codes']);
						$i          = 1;
						$string     .= '<small>';

						foreach ($data['codes'] as $id => $code) {
							$string .= $code;
							if ($i   != $code_count)
								$string .= tender_code_rule_html($data['inner_rule']);
							$i++;
						}

						$string .= '</small>';

						if ($data['join_after'] !== null)
							$string .= '<br>' . tender_code_rule_html($data['join_after'], 'or') . '<br>';
					}

					$string .= '<br><br>';
				}

				return $string;
			});

			// Syarat sama dengan senarai admin /tender, dari sumber yang sama.
			$datatable = $datatable->addColumn('actions', function ($tender)
			{
				return \App\Support\CommitteeAction::button($tender);
			});

			if (Tender::canShowUpdate($organizationunit->id))
			{
				$datatable = $datatable->addColumn('report', function ($tender) use ($id)
				{
					$str   = [];
					$str[] = '<div class="btn-group btn-group-vertical">';
					if ($tender->canCancel() && $tender->approver_id > 0)
						$str[] = link_to_action('OrganizationUnitsController@report', 'Lihat', [$id, $tender->id], ['class' => 'btn btn-xs btn-primary']);

					return implode('', $str);
				});
			}

			return $datatable
				->filterColumn('name', function ($query, $keyword)
				{
					$sql = "CONCAT(name,'-',COALESCE(NULLIF(no_tender,''),ref_number)) like ?";
					$query->whereRaw($sql, ["%{$keyword}%"]);
				})
				->removeColumn('organization_unit_id')
				->removeColumn('approver_id')
				->removeColumn('publish_prices')
				->removeColumn('publish_winner')
				->removeColumn('id')
				->removeColumn('briefing_required')
				->removeColumn('briefing_datetime')
				->removeColumn('briefing_address')
				->removeColumn('kaedah_dokumen_id')
				->removeColumn('no_tender')
				->rawColumns(['name', 'codes', 'document_start_date', 'submission_datetime', 'price', 'status', 'actions', 'report'])
				->make();
		}

		$count_1     = $organizationunit->tenders()->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])->whereNull('approver_id')->count();
		// Temporarily commented out to fix column issue
		$count_2     = $organizationunit->tenders()->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])->whereNotNull('approver_id')->where('publish_prices', 0)->where('publish_winner', 0)->count();
		$count_3     = $organizationunit->tenders()->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])->whereNotNull('approver_id')->where('publish_prices', '>', 0)->where('publish_winner', 0)->count();
		// $count_2     = $organizationunit->tenders()->where('publish_prices', 0)->where('publish_winner', 0)->count();
		// $count_3     = $organizationunit->tenders()->where('publish_prices', '>', 0)->where('publish_winner', 0)->count();
		$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();
		view()->share('global_ou', $organizationunit);
		$pendingExceptions = \App\Models\ExceptionTender::pendingTenders($organizationunit->id);
		return view('organizationunits.agency.show', compact('organizationunit', 'tenders', 'count_1', 'count_2', 'count_3', 'global_news', 'path', 'pendingExceptions'));
	}

	public function show(Request $request, $id)
	{

		$organizationunit = OrganizationUnit::findOrFail($id);
		$tenders          = Tender::where('organization_unit_id', $organizationunit->id)
			->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])
			->orderBy('created_at', 'desc')
			->orderBy('name', 'asc');

		if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canShowUpdate($organizationunit->id)) {
			$tenders = $tenders->where(function ($query) {
				$query->advertised()->forPublic()->published()->open();
			});
		}

		switch ($request->type) {
			case 'tenders':
				$tenders = $tenders->whereType('tender');
				$path    = url('agencies', $organizationunit->id) . '?type=tenders';
				break;
			case 'quotations':
				$tenders = $tenders->whereType('quotation');
				$path    = url('agencies', $organizationunit->id) . '?type=quotations';
				break;
			default:
				$tenders = $tenders;
				$path    = url('agencies', $organizationunit->id);
				break;
		}

		switch ($request->state) {
			case 1:
				$tenders = $tenders->whereNull('approver_id');
				$path    = url('agencies', $organizationunit->id) . '?state=1';
				break;
			case 2:
				// Temporarily commented out to fix column issue
				// $tenders = $tenders->whereNotNull('approver_id')->where('publish_prices', 0)->where('publish_winner', 0);
				$tenders = $tenders->where('publish_prices', 0)->where('publish_winner', 0);
				$path    = url('agencies', $organizationunit->id) . '?state=2';
				break;
			case 3:
				// Temporarily commented out to fix column issue
				// $tenders = $tenders->whereNotNull('approver_id')->where('publish_prices', '>', 0)->where('publish_winner', 0);
				$tenders = $tenders->where('publish_prices', '>', 0)->where('publish_winner', 0);
				$path    = url('agencies', $organizationunit->id) . '?state=3';
				break;
		}

		if ($request->ajax()) {
			$tenders = $tenders->select([
				'id',
			'uuid',
				'name',
				'document_start_date',
				'submission_datetime',
				'price',
				'organization_unit_id',
				'publish_prices',
				'approver_id',
				'publish_winner',
				'briefing_required',
				'briefing_address',
				'briefing_datetime',
				'ref_number',
				'no_tender',
				'created_at',
				'tender_peringkat'
			]);

			$datatable = Datatables::of($tenders)

				->editColumn('name', function ($tender) {
					$string   = [];
					$string[] = '<small><strong>' . e($tender->displayNoTender()) . '</strong></small>';
					$string[] = link_to_route('tender.show', e($tender->name), $tender->id, ['class' => 'table-tender-title']);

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
							$string[] = Carbon::parse($visit->datetime)->format('j M Y H:i');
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
					return Carbon::parse($tender->document_start_date)->format('j M Y');
				})
				->editColumn('submission_datetime', function ($tender) {
					return Carbon::parse($tender->submission_datetime)->format('j M Y');
				})
				->editColumn('price', function ($tender) {
					return sprintf('RM %.2f', $tender->price);
				})
				->addColumn('status', function ($tender) {
					if (!$tender->isLegacy20() && in_array($tender->status, ['Tiada Jawatan Kuasa', 'Draf Pelantikan Jawatankuasa']) && auth()->check() && auth()->user()->ability([], ['committee:create'])) {
						$p = $tender->tender_peringkat ?? null;
						$url = ((int) $p === 1) ? '/pelantikan-jawatankuasa-1-peringkat?tender=' . $tender->uuid : '/pelantikan-jawatankuasa?tender=' . $tender->uuid;
						$btnText = $p ? 'Sambung Proses Lantikan' : 'Lantik Jawatan Kuasa';
						return '<a href="' . $url . '" class="btn btn-sm btn-info rounded-8 px-3 text-nowrap">' . $btnText . '</a>';
					}
					if ($tender->approver_id) {
						return '<span class="badge-status badge-status-success">Disiarkan</span>';
					}
					return '<span class="badge-status badge-status-warning">Draf</span>';
				})
				->addColumn('codes', function ($tender) {
					$string = '';

					if (count($tender->mof_codes) > 0) {
						$string    .= '<strong><u>MOF</u></strong><br>';

						foreach (tender_code_groups_display($tender->mof_code_groups_by_code) as $order => $data) {
							$code_count = count($data['codes']);
							$i          = 1;
							$string     .= '<small>';

							foreach ($data['codes'] as $id => $code) {
								$string .= $code;
								if ($i   != $code_count)
									$string .= tender_code_rule_html($data['inner_rule'], 'or');
								$i++;
							}

							$string .= '</small>';

							if ($data['join_after'] !== null)
								$string .= '<br>' . tender_code_rule_html($data['join_after']) . '<br>';
						}

						$string .= '<br><br>';
					}

					if (count($tender->cidb_grades) > 0) {
						$string .= '<strong><u>Gred CIDB</u></strong><br><small>';

						foreach ($tender->cidb_grades as $code)
							$string .= $code->code->code . '&nbsp;&nbsp;';

						$string .= '</small><br><br>';
					}

					if (count($tender->cidb_codes) > 0) {
						$string    .= '<strong><u>CIDB</u></strong><br>';

						foreach (tender_code_groups_display($tender->cidb_code_groups_by_code) as $order => $data) {
							$code_count = count($data['codes']);
							$i          = 1;
							$string     .= '<small>';

							foreach ($data['codes'] as $id => $code) {
								$string .= $code;
								if ($i   != $code_count)
									$string .= tender_code_rule_html($data['inner_rule']);
								$i++;
							}

							$string .= '</small>';

							if ($data['join_after'] !== null)
								$string .= '<br>' . tender_code_rule_html($data['join_after'], 'or') . '<br>';
						}

						$string .= '<br><br>';
					}

					return $string;
				});

			if (Tender::canShowUpdate($organizationunit->id)) {
				$datatable = $datatable->addColumn('actions', function ($tender) {
					$str = [];
					if (empty($tender->approver_id)) $str[] = link_to_route('tender.edit', 'Kemaskini', $tender->id, ['class' => 'btn btn-sm btn-warning rounded-8 px-3 text-nowrap']);
					if ($tender->canCancelSiar() && $tender->approver_id > 0) $str[] = link_to_action('TendersController@cancel', 'Batal Siar', $tender->id, ['class' => 'btn btn-sm btn-danger rounded-8 px-3 text-nowrap', 'onclick' => 'return confirm(\'Batal siar tender ini? Status akan kembali ke peringkat Penyediaan Iklan.\')']);
					if ($tender->canUpdate() && empty($tender->approver_id)) $str[] = link_to_action('TendersController@publish', 'Siar', $tender->id, ['class' => 'btn btn-sm btn-success rounded-8 px-3 text-nowrap']);
					return '<div class="d-flex gap-1 justify-content-center flex-nowrap">' . implode('', $str) . '</div>';
				});

				$datatable = $datatable->addColumn('report', function ($tender) use ($id) {
					$str = [];
					if ($tender->canCancel() && $tender->approver_id > 0) $str[] = link_to_action('OrganizationUnitsController@report', 'Lihat', [$id, $tender->id], ['class' => 'btn btn-sm btn-primary rounded-8 px-3 text-nowrap']);
					return '<div class="d-flex gap-1 justify-content-center flex-nowrap">' . implode('', $str) . '</div>';
				});
			} else {
				$datatable = $datatable->removeColumn('actions');
			}

			return $datatable
				->filterColumn('name', function ($query, $keyword) {
					$sql = "CONCAT(name,'-',COALESCE(NULLIF(no_tender,''),ref_number)) like ?";
					$query->whereRaw($sql, ["%{$keyword}%"]);
				})
				->removeColumn('organization_unit_id')
				->removeColumn('approver_id')
				->removeColumn('publish_prices')
				->removeColumn('publish_winner')
				->removeColumn('id')
				->removeColumn('briefing_required')
				->removeColumn('briefing_datetime')
				->removeColumn('briefing_address')
				->removeColumn('no_tender')
				->rawColumns(['name', 'codes', 'document_start_date', 'submission_datetime', 'price', 'status', 'actions', 'report'])
				->make();
		}

		$count_1     = $organizationunit->tenders()->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])->whereNull('approver_id')->count();
		// Temporarily commented out to fix column issue
		// $count_2     = $organizationunit->tenders()->whereNotNull('approver_id')->where('publish_prices', 0)->where('publish_winner', 0)->count();
		// $count_3     = $organizationunit->tenders()->whereNotNull('approver_id')->where('publish_prices', '>', 0)->where('publish_winner', 0)->count();
		$count_2     = $organizationunit->tenders()->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])->where('publish_prices', 0)->where('publish_winner', 0)->count();
		$count_3     = $organizationunit->tenders()->whereNotIn('type', ['pembelian_terus', 'lantikan_terus'])->where('publish_prices', '>', 0)->where('publish_winner', 0)->count();
		$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();
		view()->share('global_ou', $organizationunit);
		// [OLD CODE] return view('organizationunits.show', compact('organizationunit', 'tenders', 'count_1', 'count_2', 'count_3', 'global_news', 'path'));
		// Serve show_auth (v3.master layout) for logged-in non-Vendor users,
		// otherwise serve show (modernLanding layout) for public / Vendor users.
		$view = (Auth::check() && !Auth::user()->hasRole('Vendor'))
			? 'organizationunits.show_auth'
			: 'organizationunits.show';
		return view($view, compact('organizationunit', 'tenders', 'count_1', 'count_2', 'count_3', 'global_news', 'path'));
	}

	public function agencyReport($organization_unit_id, $tender_id)
	{
		if (!Tender::canShowUpdate($organization_unit_id))
			return $this->_access_denied();

		$purchasers = TenderVendor::where('tender_id', $tender_id)->orderBy('created_at', 'asc')->with('vendor')->get();
		$tender = Tender::with(['creator', 'officer'])->findOrFail($tender_id);
		$organization = OrganizationUnit::findOrFail($organization_unit_id);

		if ($tender->type == 'tender') {
			$label = 'TENDER';
		} else if ($tender->type == 'quotation') {
			$label = 'SEBUT HARGA';
		}

		return view('organizationunits.tender.report', compact('tender', 'organization', 'label', 'purchasers'));
	}

	public function report($organization_unit_id, $tender_id)
	{
		if (!Tender::canShowUpdate($organization_unit_id))
			return $this->_access_denied();

		$purchasers = TenderVendor::where('tender_id', $tender_id)->orderBy('created_at', 'asc')->with('vendor')->get();
		$tender = Tender::with(['creator', 'officer'])->findOrFail($tender_id);
		$organization = OrganizationUnit::findOrFail($organization_unit_id);

		if ($tender->type == 'tender') {
			$label = 'TENDER';
		} else if ($tender->type == 'quotation') {
			$label = 'SEBUT HARGA';
		}

		return view('organizationunits.tender.report', compact('tender', 'organization', 'label', 'purchasers'));
	}

	public function agencyPrices(Request $request, $id)
	{
		$organizationunit = OrganizationUnit::findOrFail($id);
		$base = $organizationunit->tenders()->orderBy('submission_datetime', 'desc')->published();
		if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canShowUpdate($organizationunit->id))
		{
			$base = $base->forPublic()->publishedPrices();
		}

		switch ($request->type)
		{
			case 'tenders':
				$tenders = $base->whereType('tender')->get();
				break;
			case 'quotations':
				$tenders = $base->whereType('quotation')->get();
				break;
			default:
				$tenders = $base->get();
				break;
		}
		$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();

		view()->share('global_ou', $organizationunit);

		return view('organizationunits.agency.prices', compact('organizationunit', 'tenders', 'global_news'));
	}

	public function prices(Request $request, $id)
	{

		$organizationunit = OrganizationUnit::findOrFail($id);
		$base = $organizationunit->tenders()->orderBy('submission_datetime', 'desc')->published();
		if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canShowUpdate($organizationunit->id)) {
			$base = $base->forPublic()->publishedPrices();
		}

		switch ($request->type) {
			case 'tenders':
				$tenders = $base->whereType('tender')->get();
				break;
			case 'quotations':
				$tenders = $base->whereType('quotation')->get();
				break;
			default:
				$tenders = $base->get();
				break;
		}
		$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();

		view()->share('global_ou', $organizationunit);

		return view('organizationunits.prices', compact('organizationunit', 'tenders', 'global_news'));
	}

	public function agencyNews(Request $request, $id)
	{

		$news = null;
		$organizationunit = OrganizationUnit::findOrFail($id);

		if ($request->ajax())
		{
			$news = News::where('organization_unit_id', $organizationunit->id)->where('publish', 1)->orderBy('published_at', 'desc');
			$news = $news->select(
			[
				'id',
				'published_at',
				'created_at',
				'title',
				'notification',
			]);

			$datatable = Datatables::of($news)
				->editColumn('created_at', function ($news)
				{
					return Carbon::parse($news->published_at)->format('j M Y');
				})
				->editColumn('title', function ($news)
				{
					$string = '';
					$string .= '<h4>' . $news->title . '</h4>';
					$string .= '<p>' . Str::words($news->notification, 20) . '</p>';
					return $string;
				})
				->addColumn('actions', function ($news)
				{
					return link_to_route('news.show', 'Selanjutnya', $news->id, ['class' => 'btn btn-xs btn-primary']);
				})
				->removeColumn('id')
				->removeColumn('notification')
				->rawColumns(['created_at', 'title', 'actions'])
				->make(true);

			return $datatable;
		}
		return view('organizationunits.agency.news', compact('organizationunit', 'news'));
	}

	public function news(Request $request, $id)
	{

		$news = null;
		$organizationunit = OrganizationUnit::findOrFail($id);

		if ($request->ajax()) {
			$news = News::where('organization_unit_id', $organizationunit->id)->where('publish', 1)->orderBy('published_at', 'desc');
			$news = $news->select([
				'id',
				'published_at',
				'created_at',
				'title',
				'notification',
			]);

			$datatable = Datatables::of($news)
				->editColumn('created_at', function ($news) {
					return Carbon::parse($news->published_at)->format('j M Y');
				})
				->editColumn('title', function ($news) {
					$string = '';
					$string .= '<h4>' . $news->title . '</h4>';
					$string .= '<p>' . Str::words($news->notification, 20) . '</p>';
					return $string;
				})
				->addColumn('actions', function ($news) {
					return link_to_route('news.show', 'Selanjutnya', $news->id, ['class' => 'btn btn-xs btn-primary']);
				})
				->removeColumn('id')
				->removeColumn('notification')
				->rawColumns(['created_at', 'title', 'actions'])
				->make(true);

			return $datatable;
		}
		return view('organizationunits.news', compact('organizationunit', 'news'));
	}

	public function agencyResults(Request $request, $id)
	{

		$organizationunit = OrganizationUnit::findOrFail($id);
		$base = $organizationunit->tenders()->orderBy('submission_datetime', 'desc')->published()->publishedPrices();
		if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canShowUpdate($organizationunit->id))
		{
			$base = $base->forPublic()->publishedWinner();
		}

		switch ($request->type)
		{
			case 'tenders':
				$tenders = $base->whereType('tender')->get();
				break;
			case 'quotations':
				$tenders = $base->whereType('quotation')->get();
				break;
			default:
				$tenders = $base->get();
				break;
		}

		$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();
		view()->share('global_ou', $organizationunit);
		return view('organizationunits.agency.results', compact('organizationunit', 'tenders', 'global_news'));
	}

	public function results(Request $request, $id)
	{

		$organizationunit = OrganizationUnit::findOrFail($id);
		$base = $organizationunit->tenders()->orderBy('submission_datetime', 'desc')->published()->publishedPrices();
		if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canShowUpdate($organizationunit->id)) {
			$base = $base->forPublic()->publishedWinner();
		}

		switch ($request->type) {
			case 'tenders':
				$tenders = $base->whereType('tender')->get();
				break;
			case 'quotations':
				$tenders = $base->whereType('quotation')->get();
				break;
			default:
				$tenders = $base->get();
				break;
		}

		$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();
		view()->share('global_ou', $organizationunit);
		return view('organizationunits.results', compact('organizationunit', 'tenders', 'global_news'));
	}
	/**
	 * Show the form for editing the specified organizationunit.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function edit(Request $request, $id)
	{
		$organizationunit = OrganizationUnit::find($id);
		if ($request->ajax()) {
			return _ajax_denied();
		}
		if (!$organizationunit->canUpdate() || !auth()->check() || auth()->user()->hasRole('Vendor'))
		{
			return $this->_access_denied();
		}
		view()->share('global_ou', $organizationunit);
		return view('organizationunits.edit', compact('organizationunit'));
	}

	/**
	 * Update the specified organizationunit in storage.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function update(Request $request, $id)
	{

		$organizationunit = OrganizationUnit::findOrFail($id);
		if (!$organizationunit->canUpdate()) {
			return $this->_access_denied();
		}
		$data = $request->all();
		if (!isset($data['confirmation_agency'])) $data['confirmation_agency'] = 0;
		$validator = Validator::make($data, OrganizationUnit::$rules['update']);
		if ($validator->fails()) {
			return $this->_validation_error($validator->messages());
		}
		if (!$organizationunit->update($data)) {
			return $this->_update_error();
		}
		if ((int) $organizationunit->parent_id !== (int) $data['parent_id']) {
			if (!empty($data['parent_id'])) {
				$organizationunit->makeChildOf($data['parent_id']);
				OrganizationUnit::find($data['parent_id'])->touch();
			} else {
				OrganizationUnit::find($organizationunit->parent_id)->touch();
				$organizationunit->makeRoot();
			}
		}
		if ($request->ajax()) {
			return $organizationunit;
		}

		session()->forget('_old_input');
		return redirect('agency/' . $organizationunit->id)->with('success', $this->updated_message);
	}

	/**
	 * Remove the specified organizationunit from storage.
	 *
	 * @param  int  $id
	 * @return Response
	 */
	public function destroy($id)
	{
		$organizationunit = OrganizationUnit::findOrFail($id);
		if (!$organizationunit->canDelete()) {
			return $this->_access_denied();
		}
		if (!$organizationunit->delete()) {
			return $this->_delete_error();
		}
		if ($request->ajax()) {
			return response()->json($this->deleted_message);
		}
		return redirect('agencies.index')->with('success', $this->deleted_message);
	}

	// public function __construct()
	// {
	//     parent::__construct();
	//     view()->share('controller', 'OrganizationUnitsController');
	// }
}
