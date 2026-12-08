<?php

namespace App\Http\Controllers;

use App\Banner;
use App\CodeRequest;
use App\Comment;
use App\Gateway;
use App\Models\EbiddingJadualBidaan;
use App\Models\Refund;
use App\Models\VersionHistory;
use App\News;
use App\Tender;
use App\TenderEligible;
use App\TenderInvite;
use App\TenderVendor;
use App\Traits\Helper;
use App\Transaction;
use App\Vendor;
use App\VendorCode;
use App\OrganizationUnit;
use Carbon\Carbon;
use Datatables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Mail;
use Log;

class HomeController extends Controller
{

	use Helper;
	public function index(Request $request)
	{
		// If user is already logged in, redirect to appropriate page
		if (auth()->check()) {
			$user = auth()->user();

			if ($user->hasRole('Vendor')) {
				if (is_null($user->vendor)) {
					auth()->logout();
					session()->flash('error', 'Akaun anda mempunyai masalah.<br>Sila berhubung dengan Bahagian Teknologi Maklumat di <u>tenderadmin@selangor.gov.my</u> dan nyatakan alamat emel <b>(' . $user->email . '</b>) yang digunakan.');
					return redirect('/auth/login');
				}

				if (!$user->vendor->completed)
					return redirect('register/company');
				elseif (!$user->vendor->registration_paid)
					return redirect('register/payment');
				// Vendors can access the home page — no redirect to dashboard
			} elseif ($user->hasRole('Admin')) {
				return redirect()->route('dashboard.hq');
			} else {
				return redirect('agency/' . $user->organization_unit_id);
			}
		}

		if ($request->ajax()) {
			$formatDate = static function ($value, string $format = 'j M Y'): string {
				if ($value === null || $value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
					return '-';
				}
				try {
					return Carbon::parse($value)->format($format);
				} catch (\Throwable $e) {
					return '-';
				}
			};

			try {
				$base = Tender::orderBy('advertise_start_date', 'desc')
					->orderBy('submission_datetime', 'desc')
					->open()
					->advertised()
					->forPublic()
					->published();

				switch ($request->type) {
					case 'tenders':
						$tenders = $base->whereType('tender');
						break;
					case 'quotations':
						$tenders = $base->whereType('quotation');
						break;
					case 'pembelian_terus':
						$tenders = $base->whereType('pembelian_terus')->where('status_process_id', '>=', 5);
						break;
					case 'lantikan_terus':
						$tenders = $base->whereType('lantikan_terus')->where('status_process_id', '>=', 5);
						break;
					default:
						$tenders = $base->whereIn('type', ['tender', 'quotation', 'pembelian_terus', 'lantikan_terus']);
						break;
				}

				$tenders = $tenders->select([
					'id',
					'name',
					'type',
					'document_start_date',
					'submission_datetime',
					'price',
					'ref_number',
					'no_tender',
					'organization_unit_id',
					'briefing_required',
					'briefing_address',
					'briefing_datetime'
				])->with(['tenderer', 'siteVisits']);

				return Datatables::of($tenders)

					->filterColumn('name', function ($query, $keyword) {
						$sql = "CONCAT(name,'-',COALESCE(NULLIF(no_tender,''),ref_number)) like ?";
						$query->whereRaw($sql, ["%{$keyword}%"]);
					})
					->editColumn('name', function ($tender) use ($formatDate) {
						try {
							$string   = [];
							$agencyName = html_entity_decode((string) (optional($tender->tenderer)->name ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
							$string[] = '<strong><u>' . e($agencyName !== '' ? $agencyName : '-') . '</u></strong>';
							$string[] = '<small><strong>' . e($tender->displayNoTender()) . '</strong></small>';
							$detailUrl = match ($tender->type) {
								'pembelian_terus' => route('pembelianTerus.detailProject', $tender->id),
								'lantikan_terus' => route('sebutHargaTerus.show', $tender->id),
								default => route('tenders.show', $tender->id),
							};
							$string[] = '<a class="table-tender-title" href="' . e($detailUrl) . '">' . e($tender->name) . '</a>';

							if ($tender->briefing_required) {
								$string[] = '';
								$string[] = '<span class="glyphicon glyphicon-bullhorn"></span> <b><u><small>Kehadiran Taklimat Diwajibkan</small></u></b>';
								$string[] = $formatDate($tender->briefing_datetime, 'j M Y H:i');
								$string[] = nl2br(e((string) $tender->briefing_address));
							}

							if ($tender->siteVisits && count($tender->siteVisits) > 0) {
								$string[] = '';
								$string[] = '<span class="glyphicon glyphicon-road"></span> <b><u><small>Lawatan Tapak</small></u></b>';

								foreach ($tender->siteVisits->sortBy('id') as $visit) {
									$string[] = '';
									$string[] = $formatDate($visit->datetime, 'j M Y H:i');
									$visitAddress = html_entity_decode((string) $visit->address, ENT_QUOTES | ENT_HTML5, 'UTF-8');
									$string[] = nl2br(e($visitAddress));

									if ($visit->required) {
										$string[] = '<small><span class="glyphicon glyphicon-ok"></span> Wajib Hadir</small>';
									}
								}
							}

							return implode('<br>', $string);
						} catch (\Throwable $e) {
							Log::error('Homepage DT name column failed', [
								'tender_id' => $tender->id ?? null,
								'error' => $e->getMessage(),
							]);

							return e($tender->name ?? '-');
						}
					})
					->addColumn('codes', function ($tender) {
						try {
							$string = '';

							if (count($tender->mof_codes) > 0) {
								$string .= '<strong><u>MOF</u></strong><br>';

								foreach (tender_code_groups_display($tender->mof_code_groups_by_code) as $order => $data) {
									$code_count = count($data['codes']);
									$i = 1;
									$string .= '<small>';

									foreach ($data['codes'] as $id => $code) {
										$string .= e((string) $code);
										if ($i != $code_count)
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

								foreach ($tender->cidb_grades as $code) {
									$grade = optional($code->code)->code;
									if ($grade) {
										$string .= e($grade) . '&nbsp;&nbsp;';
									}
								}

								$string .= '</small><br><br>';
							}

							if (count($tender->cidb_codes) > 0) {
								$string .= '<strong><u>CIDB</u></strong><br>';

								foreach (tender_code_groups_display($tender->cidb_code_groups_by_code) as $order => $data) {
									$code_count = count($data['codes']);
									$i = 1;
									$string .= '<small>';

									foreach ($data['codes'] as $id => $code) {
										$string .= e((string) $code);
										if ($i != $code_count)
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
						} catch (\Throwable $e) {
							Log::error('Homepage DT codes column failed', [
								'tender_id' => $tender->id ?? null,
								'error' => $e->getMessage(),
							]);

							return '';
						}
					})
					->editColumn('document_start_date', function ($tender) use ($formatDate) {
						return $formatDate($tender->document_start_date);
					})
					->editColumn('submission_datetime', function ($tender) use ($formatDate) {
						return $formatDate($tender->submission_datetime);
					})
					->editColumn('price', function ($tender) {
						return sprintf('RM %.2f', $tender->price);
					})

					->removeColumn('organization_unit_id')
					->removeColumn('id')
					->removeColumn('briefing_required')
					->removeColumn('briefing_datetime')
					->removeColumn('briefing_address')
					->removeColumn('ref_number')
					->removeColumn('no_tender')
					->rawColumns(['name', 'codes', 'document_start_date', 'submission_datetime', 'price'])
					->make();
			} catch (\Throwable $e) {
				Log::error('Homepage tender list AJAX failed', [
					'type' => $request->type,
					'error' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]);

				return response()->json([
					'draw' => (int) $request->get('draw', 0),
					'recordsTotal' => 0,
					'recordsFiltered' => 0,
					'data' => [],
					'error' => 'Gagal memuatkan senarai. Sila cuba lagi.',
				], 200);
			}
		}

		switch ($request->type) {
			case 'tenders':
				$path = '/?type=tenders';
				break;
			case 'quotations':
				$path = '/?type=quotations';
				break;
			case 'pembelian_terus':
				$path = '/?type=pembelian_terus';
				break;
			case 'lantikan_terus':
				$path = '/?type=lantikan_terus';
				break;
			default:
				$path = '/';
				break;
		}

		$banners = Banner::visibleNow()
			->orderBy('created_at', 'desc')
			->get();
		// $global_news = News::where('show_main', '1')->orderBy('published_at', 'desc')->get();
		$global_news = News::wherePublish(1)->orderBy('published_at', 'desc')->take(10)->get();
		$user = auth()->user();
		return view('home.index', compact('banners', 'path', 'global_news', 'user'));
	}

	public function prices(Request $request)
	{

		if ($request->ajax()) {

			// Temporarily commented out to fix column issue
			// $base = Tender::orderBy('submission_datetime', 'desc')->forPublic()->published()->publishedPrices()->closed();
			$base = Tender::orderBy('submission_datetime', 'desc')->forPublic()->publishedPrices()->closed();

			switch ($request->type) {
				case 'tenders':
					$tenders = $base->whereType('tender');
					break;
				case 'quotations':
					$tenders = $base->whereType('quotation');
					break;
				default:
					$tenders = $base;
					break;
			}

			$tenders = $tenders->select([
				'id',
				'submission_datetime',
				'organization_unit_id',
				'name',
				'ref_number',
				'no_tender',
			]);

			return Datatables::of($tenders)

				->filterColumn('name', function ($query, $keyword) {
					$sql = "CONCAT(name,'-',COALESCE(NULLIF(no_tender,''),ref_number)) like ?";
					$query->whereRaw($sql, ["%{$keyword}%"]);
				})

				->editColumn('name', function ($tender) {
					$string     = [];
					$string[]   = '<a href="' . e(action('TendersController@vendors', $tender->id)) . '">';
					$string[]   = '<strong>' . e($tender->displayNoTender()) . '</strong><br>';
					$string[]   = e($tender->name) . '</a>';
					return implode('', $string);
				})
				->editColumn('organization_unit_id', function ($tender) {
					$agencyName = html_entity_decode((string) $tender->tenderer->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
					return e($agencyName);
				})
				->editColumn('submission_datetime', function ($tender) {
					return Carbon::parse($tender->submission_datetime)->format('j M Y');
				})
				->removeColumn('id')
				->removeColumn('no_tender')
				->rawColumns(['submission_datetime', 'organization_unit_id', 'name'])
				->make();
		}
		switch ($request->type) {
			case 'tenders':
				$path = '/prices?type=tenders';
				break;
			case 'quotations':
				$path = '/prices?type=quotations';
				break;
			default:
				$path = '/prices';
				break;
		}

		return view('home.prices', compact('path'));
	}

	public function results(Request $request)
	{
		if ($request->ajax()) {
			// Temporarily commented out to fix column issue
			// $base = Tender::orderBy('submission_datetime', 'desc')->forPublic()->published()->publishedPrices()->publishedWinner();
			$base = Tender::orderBy('submission_datetime', 'desc')->forPublic()->publishedPrices()->publishedWinner();
			switch ($request->type) {
				case 'tenders':
					$tenders = $base->whereType('tender');
					break;
				case 'quotations':
					$tenders = $base->whereType('quotation');
					break;
				default:
					$tenders = $base;
					break;
			}

			$tenders = $tenders->select([
				'id',
				'submission_datetime',
				'organization_unit_id',
				'name',
				'ref_number',
				'no_tender',
			]);

			return Datatables::of($tenders)

				->filterColumn('name', function ($query, $keyword) {
					$sql = "CONCAT(name,'-',COALESCE(NULLIF(no_tender,''),ref_number)) like ?";
					$query->whereRaw($sql, ["%{$keyword}%"]);
				})
				->editColumn('name', function ($tender) {
					$string     = [];
					$string[]   = '<a href="' . e(action('TendersController@vendors', [$tender->id, 'show' => 'winner'])) . '">';
					$string[]   = '<strong>' . e($tender->displayNoTender()) . '</strong><br>';
					$string[]   = e($tender->name) . '</a>';
					return implode('', $string);
				})
				->editColumn('organization_unit_id', function ($tender) {
					$agencyName = html_entity_decode((string) $tender->tenderer->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
					return e($agencyName);
				})
				->editColumn('submission_datetime', function ($tender) {
					return Carbon::parse($tender->submission_datetime)->format('j M Y');
				})
				->removeColumn('id')
				->removeColumn('no_tender')
				->rawColumns(['submission_datetime', 'organization_unit_id', 'name'])
				->make();
		}

		switch ($request->type) {
			case 'tenders':
				$path = '/results?type=tenders';
				break;
			case 'quotations':
				$path = '/results?type=quotations';
				break;
			default:
				$path = '/results';
				break;
		}

		return view('home.results', compact('path'));
	}

	public function dashboard(Request $request, $id = null)
	{
		$user   = auth()->user();

		// if (!$user || !$user->vendor)
		if (!$user) {
			return $this->_access_denied();
		}

		if ($user->vendor || $user->hasRole('Admin')) {
			// Vendor: guna vendor_id sendiri.
			// Admin: paparkan semua dokumen dibeli dalam sistem supaya mudah uji paparan.

			if ($user->vendor) {
				$vendorId = $user->vendor_id;

				$invites   = TenderInvite::query()
					->where('vendor_id', $vendorId)
					->whereHas('tender')
					->with(['tender.tenderer'])
					->get();

				$purchases  = TenderVendor::whereNotNull('ref_number')
					->where('vendor_id', $vendorId)
					->where('participate', 1)
					->with(['tender.tenderer'])
					->orderBy('created_at', 'desc')
					->get();

				$eligibles_ids = TenderEligible::where('vendor_id', $vendorId)->groupBy('tender_id')->pluck('tender_id');
				$exception_ids = TenderVendor::where('vendor_id', $vendorId)->whereException(1)->pluck('tender_id');
			} else {
				// Admin view: dokumen dibeli global (semua vendor) + tiada invites / refund spesifik
				$invites   = collect([]);

				$purchases = TenderVendor::whereNotNull('ref_number')
					->where('participate', 1)
					->with(['tender.tenderer'])
					->orderBy('created_at', 'desc')
					->take(100)
					->get();

				$eligibles_ids = collect([]);
				$exception_ids = collect([]);
			}

			// Temporarily commented out to fix column issue
			// $eligibles = Tender::forPublic()->published()->where('submission_datetime', '>', date('Y-m-d H:i:s'))->has('codes', '=', '0')->get();
			$eligibles = Tender::forPublic()->open()->has('codes', '=', '0')->with('tenderer')->get();

			$purchasedTenderIds = $purchases->pluck('tender_id')->filter()->unique()->values();
			$additionalEligibleIds = $eligibles_ids->merge($exception_ids)->filter()->unique()->values();
			$eligibles = $eligibles
				->merge(Tender::whereIn('id', $additionalEligibleIds)->open()->with('tenderer')->get())
				->unique('id')
				->reject(function ($eligible) use ($purchasedTenderIds) {
					return $purchasedTenderIds->contains($eligible->id);
				})
				->sortByDesc('submission_datetime')
				->values();

			$refunds = $user->vendor
				? Refund::where('vendor_id', $user->vendor_id)->with('transaction')->get()
				: collect([]);

			foreach ($refunds as $refund) {
				$refund->ref_num = $this->refundNumGenerator($refund->number);
				$refund->status = $refund->refundStatus();
				$refund->receipt = $refund->transaction
					? $this->receiptNumGenerator($refund->transaction->number, date('d-m-Y', strtotime($refund->transaction->created_at)))
					: '-';
			}

			// Projek Pembelian Terus / Lantikan Terus yang dimenangi oleh vendor.
			$directWins = collect();
			$ebiddingInvites = collect();
			if ($user->vendor) {
				$vendorId = (int) $user->vendor_id;

				$ptWonIds = DB::table('pembelian_terus_offers')
					->where('vendor_id', $vendorId)
					->where('selected', 1)
					->pluck('tender_id');

				$ltWonIds = DB::table('lantikan_terus_offers')
					->where('vendor_id', $vendorId)
					->where('selected', 1)
					->pluck('tender_id');

				$tvWonIds = TenderVendor::query()
					->where('vendor_id', $vendorId)
					->where('winner', 1)
					->whereHas('tender', function ($q) {
						$q->whereIn('type', ['pembelian_terus', 'lantikan_terus']);
					})
					->pluck('tender_id');

				$wonIds = $ptWonIds->merge($ltWonIds)->merge($tvWonIds)->unique()->filter()->values();

				if ($wonIds->isNotEmpty()) {
					$directWins = Tender::with('tenderer')
						->whereIn('id', $wonIds)
						->whereIn('type', ['pembelian_terus', 'lantikan_terus'])
						->orderByDesc('submission_datetime')
						->get();
				}

				$ebiddingInvites = $this->vendorEbiddingInvites($vendorId);
			}

			return view('home.dashboard', compact('purchases', 'eligibles', 'invites', 'refunds', 'directWins', 'ebiddingInvites'));
		} else {
			if (!$user->organization_unit_id) {
				return $this->_access_denied();
			}

			if ($user->organization_unit_id != $id) {
				return $this->_access_denied();
			}

			$organizationunit = OrganizationUnit::findOrFail($id);
			$tenders          = Tender::where('organization_unit_id', $organizationunit->id)->orderBy('created_at', 'desc')->orderBy('name', 'asc');

			if (!auth()->check() || auth()->user()->hasRole('Vendor') || !Tender::canViewInternal($organizationunit->id)) {
				$tenders = $tenders->where(function ($query) {
					$query->advertised()->forPublic()->published()->open();
				});
			}

			switch ($request->type) {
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

			switch ($request->state) {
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

			if ($request->ajax()) {
				$tenders = $tenders->select(
					[
						'id',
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
						'created_at'
					]
				);

				$datatable = Datatables::of($tenders)->editColumn('name', function ($tender) {
					$string   = [];
					$string[] = '<small><strong>' . e($tender->displayNoTender()) . '</strong></small>';
					if (!auth()->check()) {
						$string[] = link_to_route('tenders.show', e($tender->name), $tender->id, ['class' => 'table-tender-title']);
					} else {
						$string[] = link_to_route('tender.show', e($tender->name), $tender->id, ['class' => 'table-tender-title']);
					}
					// $string[] = link_to_route('tender.show', $tender->name, $tender->id, ['class' => 'table-tender-title']);

					if ($tender->briefing_required) {
						$string[] = '';
						$string[] = '<span class="glyphicon glyphicon-bullhorn"></span> <b><u><small>Kehadiran Taklimat Diwajibkan</small></u></b>';
						$string[] = Carbon::parse($tender->briefing_datetime)->format('j M Y H:i');
						$string[] = nl2br($tender->briefing_address);
					}

					if (count($tender->siteVisits) > 0) {
						$string[] = '';
						$string[] = '<span class="glyphicon glyphicon-road"></span> <b><u><small>Lawatan Tapak</small></u></b>';

						foreach ($tender->siteVisits->sortBy('id') as $visit) {
							$string[] = '';
							$string[] = Carbon::parse($visit->datetime)->format('j M Y H:i');
							$string[] = nl2br($visit->address);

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
						return $tender->status;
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
						$str   = [];
						$str[] = '<div class="btn-group btn-group-vertical">';
						if (empty($tender->approver_id)) $str[] = link_to_route('tenders.edit', 'Kemaskini', $tender->id, ['class' => 'btn btn-xs btn-primary']);
						if ($tender->canCancelSiar() && $tender->approver_id > 0)
							$str[] = link_to_action('TendersController@cancel', 'Batal Siar', $tender->id, ['class' => 'btn btn-xs btn-danger', 'onclick' => 'return confirm(\'Batal siar tender ini? Status akan kembali ke peringkat Penyediaan Iklan.\')']);
						if ($tender->canUpdate() && empty($tender->approver_id))
							$str[] = link_to_action('TendersController@publish', 'Siar', $tender->id, ['class' => 'btn btn-xs btn-warning']);
						return implode('', $str);
					});

					$datatable = $datatable->addColumn('report', function ($tender) use ($id) {
						$str   = [];
						$str[] = '<div class="btn-group btn-group-vertical">';
						if ($tender->canCancel() && $tender->approver_id > 0)
							$str[] = link_to_action('OrganizationUnitsController@report', 'Lihat', [$id, $tender->id], ['class' => 'btn btn-xs btn-primary']);

						return implode('', $str);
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
					->rawColumns(['name', 'codes', 'document_start_date', 'submission_datetime', 'price', 'actions', 'report'])
					->make();
			}

			$count_1     = $organizationunit->tenders()->whereNull('approver_id')->count();
			// Temporarily commented out to fix column issue
			$count_2     = $organizationunit->tenders()->whereNotNull('approver_id')->where('publish_prices', 0)->where('publish_winner', 0)->count();
			$count_3     = $organizationunit->tenders()->whereNotNull('approver_id')->where('publish_prices', '>', 0)->where('publish_winner', 0)->count();
			// $count_2     = $organizationunit->tenders()->where('publish_prices', 0)->where('publish_winner', 0)->count();
			// $count_3     = $organizationunit->tenders()->where('publish_prices', '>', 0)->where('publish_winner', 0)->count();
			$global_news = $organizationunit->news()->where('publish', 1)->orderBy('published_at', 'desc')->take(10)->get();
			view()->share('global_ou', $organizationunit);
			$pendingExceptions = \App\Models\ExceptionTender::pendingTenders($organizationunit->id);
			return view('organizationunits.agency.show', compact('organizationunit', 'tenders', 'count_1', 'count_2', 'count_3', 'global_news', 'path', 'pendingExceptions'));
		}
	}

	public function managementDashboard(Request $request)
	{
		$view = $request->view ?? '';

		return view('dashboard.hq.index', compact('view'));
	}

	public function vendor()
	{

		$user   = auth()->user();
		if (!$user || !$user->vendor)
			return $this->_access_denied();

		$vendor = $user->vendor;

		$transactions = $vendor->transactions()->where('type', 'subscription')->where('status', 'success')->get();

		foreach ($transactions as $transaction) {
			$transaction->subscription_id = $transaction->subscription->id;
			$transaction->start_date = Carbon::parse($transaction->subscription->start_date)->format('d/m/Y');
			$transaction->end_date = Carbon::parse($transaction->subscription->end_date)->format('d/m/Y');
		}

		return view('vendors.show', compact('vendor', 'transactions'));
	}

	public function registrations()
	{
		$user = auth()->user();
		return view('home.registrations');
	}

	public function renewal()
	{

		$user   = auth()->user();
		$vendor = $user->vendor;

		if (!$user || !$user->vendor)
			return $this->_access_denied();

		if ($vendor->expired) {
			$start_date = Carbon::now();
			$end_date   = Carbon::now()->addYear();
		} else {
			$start_date = Carbon::parse($vendor->expiry_date);
			$end_date   = Carbon::parse($vendor->expiry_date)->addYear();
		}

		$fpx    = Gateway::whereType('fpx')->whereDefault(1)->whereActive(1)->first();
		$ebpg   = config('services.ebpg.enabled') ? Gateway::whereType('ebpg')->whereDefault(1)->whereActive(1)->first() : null;

		return view('home.renewal', compact('start_date', 'end_date', 'fpx', 'ebpg'));
	}

	public function storeRenewal(Request $request)
	{

		$user   = auth()->user();
		$vendor = $user->vendor;

		$validMethods = ['fpx-1', 'fpx-2'];
		if (config('services.ebpg.enabled')) $validMethods[] = 'ebpg';
		if (!in_array($request->method, $validMethods))
			return redirect()->back()->with('error', 'Sila pilih saluran pembayaran yang sah.');

		if ($vendor->expired) {
			$start_date = Carbon::now();
			$end_date   = Carbon::now()->addYear();
		} else {
			$start_date = Carbon::parse($vendor->expiry_date);
			$end_date   = Carbon::parse($vendor->expiry_date)->addYear();
		}

		$cached_data = [
			'renewal' => true,
			'start_date' => $start_date,
			'end_date' => $end_date
		];

		$method = $request->method;
		if (in_array($request->method, ['fpx-1', 'fpx-2'])) {
			$method = 'fpx';
		}

		$gateway    = Gateway::whereType($method)->whereDefault(1)->whereActive(1)->first();
		if (! $gateway || ! $gateway->isReady()) {
			return redirect()->back()->with('error', 'Pembayaran dalam talian belum tersedia buat masa ini. Sila cuba lagi kemudian.');
		}

		$transaction = $vendor->transactions()->save(new Transaction([
			'type'                  => 'subscription',
			'renewal'               => true,
			'method'                => $method,
			'status'                => 'pending',
			'user_id'               => $user->id,
			'organization_unit_id'  => isset($gateway) ? $gateway->organization_unit_id : config('app.global_cart_ou'),
			'amount'                => config('app.vendor_registration_fee', 0.10),
			'ip'                    => request()->ip(),
			'gateway_id'            => isset($gateway) ? $gateway->id : null,
			'cached_data'           => serialize($cached_data)
		]));

		session()->put('txn_id', $transaction->id);
		session()->put('txn_type', 'renewal');
		if (in_array($request->method, ['fpx-1', 'fpx-2'])) {
			session()->put('fpx_type', $request->method);
		}
		if ($method == 'fpx' && $gateway->version == '7.0') {
			$redirect = redirect('payment/' . $method . "/bank-list");
		} else {
			$redirect = redirect('payment/' . $method . "/connect");
		}
		return $redirect;
	}

	public function callbackRenewal($transaction_id)
	{

		// $transaction    = Transaction::findOrFail(session('txn_id', Input::get('transaction_id')));
		$transaction = Transaction::findOrFail($transaction_id);
		$vendor         = $transaction->vendor;
		$subscription   = $transaction->subscription;

		$year = date('d-m-Y', strtotime($transaction->created_at));
		$receipt = $this->receiptNumGenerator($transaction->number, $year);

		session()->forget('txn_id');
		session()->forget('txn_type');

		if ($transaction->user_id != auth()->user()->id)
			return $this->_access_denied();

		return view('home.callback_renewal', compact('transaction', 'subscription', 'vendor', 'receipt'));
	}

	public function contact(Request $request)
	{

		$comment = new Comment;
		$comment->fill($request->all());
		return view('home.contact', compact('comment'));
	}

	public function doContact(Request $request)
	{

		$data = $request->all();
		Comment::setRules('contact');
		$data['organization_unit_id'] = config('app.global_ou');

		$comment = new Comment;
		$comment->fill($data);

		$redirect = redirect('contact');
		if ($comment->save()) {
			Mail::send(array('text' => 'emails.contact'), ['comment' => $comment], function ($message) use ($comment) {
				$message->from(trim($comment->email));
				$message->to('tenderadmin@selangor.gov.my');
				$message->bcc(trim($comment->email));
				$message->subject('Pesanan dari Sistem Tender Online Selangor');
			});

			$redirect->with('notice', 'Pesanan anda telah dihantar ke agensi berkenaan.');
		} else {
			$redirect->withInput()->withErrors($comment->validationErrors)->with('error', 'Sila pastikan anda mengisi semua medan.');
		}
		return $redirect;
	}

	public function companySearch(Request $request)
	{
		// Kembali from Kemaskini Alamat Emel reopens the last company result
		if ($request->has('kembali') && $vendor = Vendor::find(session('company_search'))) {
			session()->flash('company_search', $vendor->id);
			return view('home.view_company', compact('vendor'));
		}

		return view('home.search_company');
	}

	public function doCompanySearch(Request $request)
	{
		$validator = Validator::make(
			$request->only('company_no', 'mof_no', 'cidb_no', 'company_name'),
			[
				'company_no'    => 'required',
				'mof_no'        => 'required_without_all:cidb_no,company_name',
				'cidb_no'       => 'required_without_all:mof_no,company_name',
				'company_name'       => 'required_without_all:cidb_no,mof_no',
			],
			[
				'company_no.required'       => 'No. SSM diperlukan.',
				'mof_no.required_without_all'   => 'No. Rujukan Pendaftaran MOF diperlukan jika tiada No. Pendaftaran CIDB dan Nama Syarikat.',
				'cidb_no.required_without_all'  => 'No. Pendaftaran CIDB diperlukan jika tiada No. Rujukan Pendaftaran MOF dan Nama Syarikat.',
				'company_name.required_without_all'  => 'Nama syarikat diperlukan jika tiada No. Rujukan Pendaftaran MOF dan No. Pendaftaran CIDB.',
			]
		);

		if ($validator->fails()) {
			return redirect()->back()->withErrors($validator)->withInput();
		}

		$vendor = Vendor::whereRaw("(UPPER(REGEXP_REPLACE(registration , '[^[:alnum:]]+', ''))) = '" . $this->removeCharacter($request->company_no) . "'");

		if ($request->mof_no) {
			$vendor = $vendor->where('mof_ref_no', $request->mof_no);
		}

		if ($request->cidb_no) {
			$vendor = $vendor->where('cidb_ref_no', $request->cidb_no);
		}

		if ($request->company_name) {
			$vendor = $vendor->where(DB::raw('lower(name)'), 'like', '%' . strtolower($request->company_name) . '%');
		}

		$vendor = $vendor->first();

		if (!$vendor) {
			return redirect()->back()->with('error', 'Harap maaf, tiada syarikat yang berdaftar dengan no pendaftaran <strong>' . $request->company_no . '</strong>!');
		}

		session()->flash('company_search', $vendor->id);

		return view('home.view_company', compact('vendor'));
	}

	public function confirm_email($token)
	{

		$user = User::whereEmailToken($token)->whereNull('email_verify_at')->first();

		if (empty($user)) {
			return redirect('/')->with('error', 'Pautan Pengesahan Emel adalah tidak sah.');
		}

		$user->email_verify_at = Carbon::now();
		$user->save();

		return redirect('/')->with('success', 'Alamat Emel anda telah disahkan.');
	}

	public function changeEmail()
	{
		if (!session()->has('company_search')) {
			return redirect('/')->with('error', 'Sila buat semakan syarikat terlebih dahulu.');
		}

		$vendor = Vendor::find(session('company_search'));

		if (empty($vendor)) {
			return redirect('/')->with('error', 'Sila buat semakan syarikat terlebih dahulu.');
		}

		session()->keep(['company_search']);

		return view('home.change_email', compact('vendor'));
	}

	public function doChangeEmail(Request $request)
	{

		if (!session()->has('company_search')) {
			return redirect('/')->with('error', 'Sila buat semakan syarikat terlebih dahulu.');
		}

		$vendor = Vendor::find(session('company_search'));

		if (empty($vendor)) {
			return redirect('/')->with('error', 'Sila buat semakan syarikat terlebih dahulu.');
		}

		session()->keep(['company_search']);

		$validator = Validator::make(
			$request->only('new_email', 'sijil_ssm', 'sijil_ic', 'sijil_auth'),
			[
				'new_email' => 'required|unique:users,email',
				'sijil_ssm' => 'required',
				'sijil_ic'  => 'required',
				'sijil_auth' => 'required'
			],
			[
				'new_email.required'    => 'Alamat Emel Baru diperlukan',
				'new_email.unique'      => 'Alamat Emel Baru telah digunpakai',
				'sijil_ssm.required'    => 'Salinan Sijil SSM diperlukan',
				'sijil_ic.required'     => 'Salinan Kad Pengenalan Pemilik / Pengarah diperlukan',
				'sijil_auth.required'   => 'Surat Kebenaran diperlukan'
			]
		);

		if ($validator->fails()) {
			return redirect()->back()->withErrors($validator)->withInput();
		}

		if (!CodeRequest::canCreateFor($vendor->id, 'email'))
			return redirect()->back()->with('error', 'Alamat Emel Syarikat Anda tidak boleh dikemaskini buat masa ini.');

		$data = [
			'email' => $request->new_email,
			'type' => 'email'
		];

		$request = new CodeRequest;
		$request->user()->associate($vendor->registeredBy);
		$request->vendor()->associate($vendor);
		$request->processData($data);
		if (!$request->save())
			return redirect()->back()->with('error', 'Alamat Emel Syarikat Anda tidak boleh dikemaskini buat masa ini.');

		return redirect('/')->with('success', 'Permohonan Kemaskini anda sedang diproses.');
	}

	public function verifyChangeEmail($token)
	{
		$user = User::whereUnconfirmedEmailToken($token)->whereNotNull('unconfirmed_email')->first();

		if (empty($user)) {
			return redirect('/')->with('error', 'Pautan Pengesahan Emel adalah tidak sah.');
		}

		$user->email = $user->username = $user->unconfirmed_email;
		$user->unconfirmed_email = $user->unconfirmed_email_token = null;
		$user->save();

		return redirect('/')->with('success', 'Alamat Emel anda telah disahkan.');
	}

	/**
	 * Selang dan had semakan bagi halaman "menunggu respons bayaran".
	 *
	 * Satu sumber sahaja: teks pada halaman dan pemasa JS kedua-duanya membaca
	 * nilai ini. Sebelum ini ketiga-tiga angka berlainan — teks kata 3 minit
	 * sebanyak 5 kali, JS muat semula setiap 10 saat, kod menyerah pada 3.
	 *
	 * 10 saat x 30 = 5 minit. requery:fpx berjalan setiap minit, jadi tempoh ini
	 * memberi rekonsiliasi sekurang-kurangnya lima peluang menjawab.
	 */
	private const TXN_STATUS_INTERVAL_SECONDS = 10;
	private const TXN_STATUS_MAX_CHECKS = 30;

	public function txnStatus($id)
	{
		$refresh = (int) session('txn_status_' . $id, 0);

		if ($refresh >= self::TXN_STATUS_MAX_CHECKS) {
			session()->forget('txn_status_' . $id);

			return redirect('/')->with('error', 'Bayaran anda masih dalam pengesahan. Statusnya akan dikemas kini secara automatik sebaik sahaja bank mengesahkan — sila semak semula sebentar lagi.');
		}

		// $refresh + 1, bukan $refresh++: post-increment memulangkan nilai lama,
		// jadi kaunter kekal 0 dan halaman ini memuat semula tanpa henti.
		session()->put('txn_status_' . $id, $refresh + 1);

		$transaction = Transaction::whereUserId(auth()->user()->id)->findOrFail($id);

		if ($transaction->status != 'pending') {
			if ($transaction->type == 'purchase') {
				session()->forget('txn_status_' . $id);

				return redirect('cart/callback/' . $transaction->id);
			}

			if ($transaction->type == 'subscription') {
				session()->forget('txn_status_' . $id);

				return redirect('renewal_callback/' . $transaction->id);
			}
		}

		return view('home.txn_status', [
			'transaction'     => $transaction,
			'intervalSeconds' => self::TXN_STATUS_INTERVAL_SECONDS,
			'maxChecks'       => self::TXN_STATUS_MAX_CHECKS,
		]);
	}

	public function versionHistories()
	{
		if (! VersionHistory::canList()) {
			return $this->_access_denied();
		}

		$versionHistories = VersionHistory::orderBy('released_at', 'desc')->get();
		return view('home.version-histories', compact('versionHistories'));
	}

	public function privacy()
	{
		return view('home.privacy_security');
	}

	public function tender_summary_dashboard(Request $request)
	{
		if (!isset($request->year_summary)) {
			$request->year_summary = date('Y');
		}

		$tenders = DB::table('view_tender_dashboard')->select(DB::raw('count(*) as total'))->where('year', $request->year_summary)->groupBy('type');

		$data['tender_count'] = (clone $tenders)->where('type', 'tender')->first();
		$data['quotation_count'] = (clone $tenders)->where('type', 'quotation')->first();

		$tender = $data['tender_count']->total ?? 0;
		$quotation = $data['quotation_count']->total ?? 0;

		$data['total_tender'] = number_format($tender + $quotation);
		$data['tender_count'] = number_format($tender);
		$data['quotation_count'] = number_format($quotation);

		return response()->json($data);
	}

	public function tender_dashboard(Request $request)
	{
		$defaults = ['tender', 'quotation'];
		$data = [];
		$tenders = DB::table('view_tender_dashboard');

		if (!isset($request->tender_view_type)) {
			$request->tender_view_type = 'tender_yearly';
			$request->year_start = date('Y');
		}

		if ($request->tender_view_type == 'tender_yearly') {
			$tenders->select('type', 'month', 'year', DB::raw('count(*) as total'))->where('year', $request->year_start)->groupBy('type', 'month', 'year')->orderBy('type')->orderBy('month');
			foreach ($defaults as $default) {
				$$default = (clone $tenders)->where('type', $default)->pluck('total', 'month');
			}

			for ($i = 1; $i <= 12; $i++) {
				foreach ($defaults as $default) {
					if (!isset($$default[$i])) {
						$$default[$i] = 0;
					}
				}
			}

			foreach ($defaults as $default) {
				if ($default == 'quotation') {
					$new_default = 'Sebutharga';
				} else {
					$new_default = 'Tender';
				}

				$data[$new_default] = array(
					// "data" => $$default->sortKeys()->keys()->all(),
					"data" => ['jan', 'feb', 'mac', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'],
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Bulan';
			$data['y'] = 'Bilangan';
			$data['title'] = 'Tahun ' . $request->year_start;
		} else if ($request->tender_view_type == 'tender_monthly') {
			// dd($request->all());
			$date = strtotime($request->monthly_start);
			$month = date('m', $date);
			$year = date('Y', $date);

			$tenders->select('type', 'date', DB::raw('count(*) as total'))->where('year', $year)->where('month', $month)->groupBy('type', 'date')->orderBy('type')->orderBy('date');
			foreach ($defaults as $default) {
				$$default = (clone $tenders)->where('type', $default)->pluck('total', 'date');
			}

			foreach ($defaults as $default) {
				if ($default == 'quotation') {
					$new_default = 'Sebutharga';
				} else {
					$new_default = 'Tender';
				}

				$data[$new_default] = array(
					"data" => $$default->sortKeys()->keys()->all(),
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Hari bulan';
			$data['y'] = 'Bilangan';
			$data['title'] = 'Bulan ' . $month . '/' . $year;
		} else if ($request->tender_view_type == 'tender_weekly') {
			// dd($request->all());

			$tenders->select('type', 'week', DB::raw('count(*) as total'))->where('year', $request->year_quarter)->where('quarter', $request->quarter_start)->groupBy('type', 'week')->orderBy('type')->orderBy('week');
			foreach ($defaults as $default) {
				$$default = (clone $tenders)->where('type', $default)->pluck('total', 'week');
			}

			foreach ($defaults as $default) {
				if ($default == 'quotation') {
					$new_default = 'Sebutharga';
				} else {
					$new_default = 'Tender';
				}

				$data[$new_default] = array(
					"data" => $$default->sortKeys()->keys()->all(),
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Minggu';
			$data['y'] = 'Bilangan';
			$data['title'] = 'Suku ' . $request->quarter_start . ', ' . $request->year_quarter;
		}

		return response()->json($data);
	}

	public function transaction_value_dashboard(Request $request)
	{
		$defaults = ['purchase', 'subscription'];
		$data = [];
		$transactions = DB::table('view_transaction_dashboard');

		if (!isset($request->transaction_view_type)) {
			$request->transaction_view_type = 'transaction_yearly';
			$request->year_start = date('Y');
		}

		if ($request->transaction_view_type == 'transaction_yearly') {
			$transactions->select('type', 'month', 'year', DB::raw('sum(amount) as total'))->where('year', $request->year_start)->groupBy('type', 'month', 'year')->orderBy('type')->orderBy('month');
			foreach ($defaults as $default) {
				$$default = (clone $transactions)->where('type', $default)->pluck('total', 'month');
			}

			for ($i = 1; $i <= 12; $i++) {
				foreach ($defaults as $default) {
					if (!isset($$default[$i])) {
						$$default[$i] = 0;
					}
				}
			}

			foreach ($defaults as $default) {
				if ($default == 'purchase') {
					$new_default = 'Pembelian Dokumen';
				} else {
					$new_default = 'Langganan';
				}

				$data[$new_default] = array(
					// "data" => $$default->sortKeys()->keys()->all(),
					"data" => ['jan', 'feb', 'mac', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'],
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Bulan';
			$data['y'] = 'RM';
			$data['title'] = 'Tahun ' . $request->year_start;
		} else if ($request->transaction_view_type == 'transaction_monthly') {
			// dd($request->all());
			$date = strtotime($request->monthly_start);
			$month = date('m', $date);
			$year = date('Y', $date);

			$transactions->select('type', 'date', DB::raw('sum(amount) as total'))->where('year', $year)->where('month', $month)->groupBy('type', 'date')->orderBy('type')->orderBy('date');
			foreach ($defaults as $default) {
				$$default = (clone $transactions)->where('type', $default)->pluck('total', 'date');
			}

			foreach ($defaults as $default) {
				if ($default == 'purchase') {
					$new_default = 'Pembelian Dokumen';
				} else {
					$new_default = 'Langganan';
				}

				$data[$new_default] = array(
					"data" => $$default->sortKeys()->keys()->all(),
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Hari bulan';
			$data['y'] = 'RM';
			$data['title'] = 'Bulan ' . $month . '/' . $year;
		} else if ($request->transaction_view_type == 'transaction_weekly') {
			// dd($request->all());

			$transactions->select('type', 'week', DB::raw('sum(amount) as total'))->where('year', $request->year_quarter)->where('quarter', $request->quarter_start)->groupBy('type', 'week')->orderBy('type')->orderBy('week');
			foreach ($defaults as $default) {
				$$default = (clone $transactions)->where('type', $default)->pluck('total', 'week');
			}

			foreach ($defaults as $default) {
				if ($default == 'purchase') {
					$new_default = 'Pembelian Dokumen';
				} else {
					$new_default = 'Langganan';
				}

				$data[$new_default] = array(
					"data" => $$default->sortKeys()->keys()->all(),
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Minggu';
			$data['y'] = 'RM';
			$data['title'] = 'Suku ' . $request->quarter_start . ', ' . $request->year_quarter;
		}

		return response()->json($data);
	}

	public function transaction_dashboard(Request $request)
	{
		$defaults = ['purchase', 'subscription'];
		$data = [];
		$transactions = DB::table('view_transaction_dashboard');

		if (!isset($request->transaction_view_type)) {
			$request->transaction_view_type = 'transaction_yearly';
			$request->year_start = date('Y');
		}

		if ($request->transaction_view_type == 'transaction_yearly') {
			$transactions->select('type', 'month', 'year', DB::raw('count(*) as total'))->where('year', $request->year_start)->groupBy('type', 'month', 'year')->orderBy('type')->orderBy('month');
			foreach ($defaults as $default) {
				$$default = (clone $transactions)->where('type', $default)->pluck('total', 'month');
			}

			for ($i = 1; $i <= 12; $i++) {
				foreach ($defaults as $default) {
					if (!isset($$default[$i])) {
						$$default[$i] = 0;
					}
				}
			}

			foreach ($defaults as $default) {
				if ($default == 'purchase') {
					$new_default = 'Pembelian Dokumen';
				} else {
					$new_default = 'Langganan';
				}

				$data[$new_default] = array(
					// "data" => $$default->sortKeys()->keys()->all(),
					"data" => ['jan', 'feb', 'mac', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'],
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Bulan';
			$data['y'] = 'Bilangan';
			$data['title'] = 'Tahun ' . $request->year_start;
		} else if ($request->transaction_view_type == 'transaction_monthly') {
			// dd($request->all());
			$date = strtotime($request->monthly_start);
			$month = date('m', $date);
			$year = date('Y', $date);

			$transactions->select('type', 'date', DB::raw('count(*) as total'))->where('year', $year)->where('month', $month)->groupBy('type', 'date')->orderBy('type')->orderBy('date');
			foreach ($defaults as $default) {
				$$default = (clone $transactions)->where('type', $default)->pluck('total', 'date');
			}

			foreach ($defaults as $default) {
				if ($default == 'purchase') {
					$new_default = 'Pembelian Dokumen';
				} else {
					$new_default = 'Langganan';
				}

				$data[$new_default] = array(
					"data" => $$default->sortKeys()->keys()->all(),
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Hari bulan';
			$data['y'] = 'Bilangan';
			$data['title'] = 'Bulan ' . $month . '/' . $year;
		} else if ($request->transaction_view_type == 'transaction_weekly') {
			// dd($request->all());

			$transactions->select('type', 'week', DB::raw('count(*) as total'))->where('year', $request->year_quarter)->where('quarter', $request->quarter_start)->groupBy('type', 'week')->orderBy('type')->orderBy('week');
			foreach ($defaults as $default) {
				$$default = (clone $transactions)->where('type', $default)->pluck('total', 'week');
			}

			foreach ($defaults as $default) {
				if ($default == 'purchase') {
					$new_default = 'Pembelian Dokumen';
				} else {
					$new_default = 'Langganan';
				}

				$data[$new_default] = array(
					"data" => $$default->sortKeys()->keys()->all(),
					"value" => $$default->sortKeys()->values()->all(),
				);
			}

			$data['x'] = 'Minggu';
			$data['y'] = 'Bilangan';
			$data['title'] = 'Suku ' . $request->quarter_start . ', ' . $request->year_quarter;
		}

		return response()->json($data);
	}

	public function transaction_summary_dashboard(Request $request)
	{
		$stats = $this->hqTransactionYearStats($request->year_summary ?? date('Y'));

		$subscription = (int) ($stats['subscription']->total_count ?? 0);
		$purchase = (int) ($stats['purchase']->total_count ?? 0);

		return response()->json([
			'total_transaction' => number_format($subscription + $purchase),
			'subscription_count' => number_format($subscription),
			'purchase_count' => number_format($purchase),
		]);
	}

	public function transaction_value_summary_dashboard(Request $request)
	{
		$stats = $this->hqTransactionYearStats($request->year_summary ?? date('Y'));

		$subscription = (float) ($stats['subscription']->total_amount ?? 0);
		$purchase = (float) ($stats['purchase']->total_amount ?? 0);

		return response()->json([
			'total_transaction' => number_format($subscription + $purchase, 2),
			'subscription_sum' => number_format($subscription, 2),
			'purchase_sum' => number_format($purchase, 2),
		]);
	}

	/**
	 * HQ cards: one indexed range scan on transactions instead of scanning
	 * view_transaction_dashboard twice per card group (that view + YEAR()
	 * filter is what leaves the cards stuck on "Loading.." / 504).
	 *
	 * @return array{subscription?:object,purchase?:object}
	 */
	protected function hqTransactionYearStats($year): array
	{
		$year = (int) $year;
		$start = Carbon::create($year, 1, 1)->startOfDay();
		$end = Carbon::create($year, 12, 31)->endOfDay();

		return DB::table('transactions')
			->selectRaw('type, COUNT(*) as total_count, COALESCE(SUM(amount), 0) as total_amount')
			->where('status', 'success')
			->whereIn('type', ['subscription', 'purchase'])
			->whereBetween('created_at', [$start, $end])
			->groupBy('type')
			->get()
			->keyBy('type')
			->all();
	}

	public function circulars()
	{
		// Return circulars view - you may need to create this view
		return view('home.circulars');
	}

	public function aduanCreate()
	{
		// Return aduan create view - you may need to create this view
		return view('home.aduan-create');
	}

	public function manualShow($manual)
	{
		// Return manual show view - you may need to create this view
		return view('home.manual-show', compact('manual'));
	}

	public function chatWidget()
	{
		// Return chat widget view - you may need to create this view
		return view('home.chat-widget');
	}

	/**
	 * Vendor dashboard: jemputan / status bidaan (in-app, besides email).
	 *
	 * @return \Illuminate\Support\Collection<int, object>
	 */
	private function vendorEbiddingInvites(int $vendorId)
	{
		if ($vendorId <= 0
			|| ! \Illuminate\Support\Facades\Schema::hasColumn('tenders', 'is_ebidding')
			|| ! \Illuminate\Support\Facades\Schema::hasTable('ebidding_jadual_bidaans')) {
			return collect();
		}

		$hasPemilihanInvites = \Illuminate\Support\Facades\Schema::hasTable('jawatankuasa_perolehan_pemilihan_petenders')
			&& \Illuminate\Support\Facades\Schema::hasColumn('jawatankuasa_perolehan_pemilihan_petenders', 'vendor_id')
			&& \Illuminate\Support\Facades\Schema::hasTable('jawatankuasa_perolehan_pemilihan_items');

		$tenders = Tender::query()
			->with('tenderer')
			->where('is_ebidding', 1)
			->where(function ($query) use ($vendorId, $hasPemilihanInvites) {
				$query->whereExists(function ($eligible) use ($vendorId) {
					$eligible->selectRaw('1')
						->from('tender_eligibles')
						->whereColumn('tender_eligibles.tender_id', 'tenders.id')
						->where('tender_eligibles.vendor_id', $vendorId);
				});

				if ($hasPemilihanInvites) {
					$query->orWhereExists(function ($petender) use ($vendorId) {
						$petender->selectRaw('1')
							->from('jawatankuasa_perolehan_pemilihan_petenders as p')
							->join('jawatankuasa_perolehan_pemilihan_items as i', 'i.id', '=', 'p.pemilihan_item_id')
							->whereColumn('i.tender_id', 'tenders.id')
							->where('p.vendor_id', $vendorId);
					});
				}
			})
			->where(function ($q) {
				$q->whereIn('ebidding_process_stage_id', [2, 3, 4])
					->orWhereIn('status_process_id', [5, 6, 7]);
			})
			->orderByDesc('id')
			->get();

		if ($tenders->isEmpty()) {
			return collect();
		}

		$tenderIds = $tenders->pluck('id');
		$schedules = DB::table('ebidding_jadual_bidaans')
			->whereIn('tender_id', $tenderIds)
			->select([
				'tender_id',
				'tarikh_bidaan_mula',
				'masa_bidaan_mula',
				'tarikh_bidaan_tamat',
				'masa_bidaan_tamat',
			])
			->get()
			->keyBy('tender_id');

		$submittedIds = collect();
		if (\Illuminate\Support\Facades\Schema::hasTable('ebidding_vendor_bid_items')) {
			$submittedIds = DB::table('ebidding_vendor_bid_items')
				->where('vendor_id', $vendorId)
				->whereIn('tender_id', $tenderIds)
				->whereNotNull('submitted_at')
				->pluck('tender_id')
				->unique()
				->flip();
		}

		$now = Carbon::now();

		return $tenders->map(function (Tender $tender) use ($schedules, $submittedIds, $now) {
			$schedule = $schedules->get($tender->id);
			$startAt = null;
			$endAt = null;
			$isOpen = false;
			$hasEnded = false;

			if ($schedule
				&& ! empty($schedule->tarikh_bidaan_mula)
				&& ! empty($schedule->masa_bidaan_mula)
				&& ! empty($schedule->tarikh_bidaan_tamat)
				&& ! empty($schedule->masa_bidaan_tamat)) {
				$startAt = EbiddingJadualBidaan::combine($schedule->tarikh_bidaan_mula, $schedule->masa_bidaan_mula);
				$endAt = EbiddingJadualBidaan::combine($schedule->tarikh_bidaan_tamat, $schedule->masa_bidaan_tamat);
				$isOpen = $startAt && $endAt && $now->betweenIncluded($startAt, $endAt);
				$hasEnded = $endAt ? $now->greaterThan($endAt) : false;
			}

			$hasSubmitted = $submittedIds->has($tender->id);

			// Hide from vendor list once bidding window has ended.
			if ($hasEnded) {
				return null;
			}

			if ($hasSubmitted) {
				$statusKey = 'submitted';
				$statusLabel = 'Sudah Dihantar';
			} elseif ($isOpen) {
				$statusKey = 'open';
				$statusLabel = 'Bidaan Dibuka';
			} else {
				$statusKey = 'pending';
				$statusLabel = 'Menunggu';
			}

			return (object) [
				'tender' => $tender,
				'start_at' => $startAt,
				'end_at' => $endAt,
				'is_open' => $isOpen,
				'has_submitted' => $hasSubmitted,
				'status_key' => $statusKey,
				'status_label' => $statusLabel,
				'url' => route('eBidding.show', ['id' => $tender->id]),
			];
		})->filter()->values();
	}
}
