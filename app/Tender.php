<?php

namespace App;

use App\Models\PetenderPerformance;
use App\Models\VendorCode;
use App\Support\TenderProcessStatus;
use App\Traits\Helper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Carbon\Carbon;
use DB;
use Venturecraft\Revisionable\RevisionableTrait;

class Tender extends Model
{
	/** Cache per-instance: blade memanggil showDokumenSenaraiTab() beberapa kali. */
	private ?string $kaedahPerolehanKindCache = null;

	private bool $kaedahPerolehanKindResolved = false;

	/** Cache per-instance untuk isLegacy20() bila lajur tidak dipilih dalam query. */
	private ?bool $legacy20Cache = null;

	use Helper;
	use RevisionableTrait;

	/**
	 * Tender identifiers and addresses are plain text. Some older records were
	 * stored with one or more layers of HTML entities, so decode when read; Blade/DataTables must
	 * still escape these values when writing them into HTML.
	 */
	public function getNameAttribute($value)
	{
		return $this->decodePlainTextAttribute($value);
	}

	public function getRefNumberAttribute($value)
	{
		return $this->decodePlainTextAttribute($value);
	}

	public function getNoTenderAttribute($value)
	{
		return $this->decodePlainTextAttribute($value);
	}

	public function getNoKontrakAttribute($value)
	{
		return $this->decodePlainTextAttribute($value);
	}

	public function getBriefingAddressAttribute($value)
	{
		return $this->decodePlainTextAttribute($value);
	}

	public function getSubmissionLocationAddressAttribute($value)
	{
		return $this->decodePlainTextAttribute($value);
	}

	private function decodePlainTextAttribute($value)
	{
		if (!is_string($value) || $value === '') {
			return $value;
		}

		$decoded = $value;
		for ($i = 0; $i < 5; $i++) {
			$next = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			if ($next === $decoded) {
				break;
			}
			$decoded = $next;
		}

		return $decoded;
	}

	static $types = [
		'tender'          => 'Tender',
		'quotation'       => 'Sebut Harga',
		'pembelian_terus' => 'Pembelian Terus',
		'lantikan_terus'  => 'Lantikan Terus',
	];

	/**
	 * $show_authorize_flag
	 * 0 => all
	 * 1 => show mine only
	 * 2 => if i'm a head of ou, show all under my ou
	 * 3 => if i'm a head of ou, show all under my ou and other entries under his ou's children
	 */
	static $show_authorize_flag = 0;

	/**
	 * $update_authorize_flag
	 * 0 => all
	 * 1 => show mine only
	 * 2 => if i'm a head of ou, show all under my ou
	 * 3 => if i'm a head of ou, show all under my ou and other entries under his ou's children
	 */
	static $update_authorize_flag = 0;

	/**
	 * $delete_authorize_flag
	 * 0 => all
	 * 1 => show mine only
	 * 2 => if i'm a head of ou, show all under my ou
	 * 3 => if i'm a head of ou, show all under my ou and other entries under his ou's children
	 */
	static $delete_authorize_flag = 0;

	/**
	 * Fillable columns
	 */
	protected $fillable = [
		'name',
		'ref_number',
		'creator_id',
		'officer_id',
		'organization_unit_id',
		'price',
		'allow_exception',
		'advertise_start_date',
		'advertise_stop_date',
		'document_start_date',
		'document_stop_date',
		'submission_datetime',
		'submission_location_address',
		'tender_rules',
		'publish_prices',
		'publish_shortlists',
		'publish_winner',
		'briefing_datetime',
		'briefing_address',
		'briefing_latlng',
		'briefing_required',
		'invitation',
		'district_id',
		'only_selangor',
		'only_bumiputera',
		'type',
		'only_advertise',
		'kaedah_dokumen_id',
		'mof_cidb_rule',
		'district_list_rule',
		// New fields for version 3.0
		'kaedah_perolehan_id',
		'kategori_perolehan_id',
		'kategori_perolehan_detail_id',
		'jenis_tender_id',
		'jenis_kontrak_id',
		'lokaliti_id',
		'no_tender',
		'no_kontrak',
		'sumber_lain_text',
		'harga_indikatif',
		'anggaran_jabatan',
		'tarikh_dicipta',
		'sumber_peruntukan',
		'terbuka_kepada',
		'tempoh_siap_val',
		'tempoh_siap_unit',
		'tempoh_kontrak_bulan',
		'tempoh_kontrak_unit',
		'zon_lokasi',
		'jawatankuasa',
		'lawatan_tapak',
		'penilaian_fizikal',
		'status_process_id',
		'is_ebidding',
		'ebidding_process_stage_id',
		'tender_peringkat',
	];

	/**
	 * These attributes excluded from the model's JSON form.
	 * @var array
	 */
	protected $hidden = [
		// 'password'
	];

	/**
	 * Validation Rules
	 */
	private static $_rules = [
		'store'                       => [
			'name'                        => 'required',
			'ref_number'                  => 'required',
			'creator_id'                  => 'required',
			'organization_unit_id'        => 'required',
			'price'                       => 'required',
			'advertise_start_date'        => 'required',
			'advertise_stop_date'         => 'required',
			'document_start_date'         => 'required',
			'document_stop_date'          => 'required',
			'submission_datetime'         => 'required',
			'submission_location_address' => 'required',
			'tender_rules'                => 'required',
		],
		'update'                      => [
			'name'                        => 'required',
			'ref_number'                  => 'required',
			'creator_id'                  => 'required',
			'organization_unit_id'        => 'required',
			'price'                       => 'required',
			'advertise_start_date'        => 'required',
			'advertise_stop_date'         => 'required',
			'document_start_date'         => 'required',
			'document_stop_date'          => 'required',
			'submission_datetime'         => 'required',
			'submission_location_address' => 'required',
			'tender_rules'                => 'required'
		]
	];

	public static $rules = [];

	public static function setRules($name)
	{
		self::$rules = self::$_rules[$name];
	}

	public function getProcurementLabelAttribute()
	{
		return $this->type === 'quotation'
			? 'Sebut Harga'
			: 'Tender';
	}

	/**
	 * ACL
	 */

	public function canException()
	{
		if ($this->allow_exception) {
			return true;
		}
		return false;
	}

	public static function canList()
	{
		return true;
	}

	public static function canCreate()
	{
		return (auth()->user() && auth()->user()->ability(['Admin', 'Agency Admin', 'Agency User'], ['Tender:create']));
	}

	public function canShow()
	{
		if (auth()->check()) $user = auth()->user();

		// Dashboard "Muat Turun" opens this page. Vendors who already bought /
		// participate must be able to open it even for jemputan tenders (invite
		// row missing) or after batal siar (approver_id cleared).
		if (
			auth()->check()
			&& $user->hasRole('Vendor')
			&& $user->vendor_id
			&& $this->hasParticipate($user->vendor_id)
		) {
			return true;
		}

		if ($this->invitation) {
			if (auth()->check()) {
				if ($user->hasRole('Admin')) {
					return true;
				} elseif ($user->ability(['Agency Admin', 'Agency User'], ['Tender:edit']) && $this->organization_unit_id == $user->organization_unit_id) {
					return true;
				} elseif (
					$user->hasRole('Vendor')
					&& $this->publishedByKetuaJabatan()
					&& $this->invites()->where('vendor_id', $user->vendor_id)->first()
				) {
					return true;
				} elseif (self::canViewInternal($this->organization_unit_id)) {
					// Kakitangan dalaman agensi pemilik. Senarai agensi memaparkan
					// tender ini kepada mereka, jadi menolak halaman butirannya
					// hanya menghasilkan 403 selepas satu klik.
					return true;
				} else {
					return false;
				}
			} else {
				return false;
			}
		} elseif (empty($this->approver_id)) {
			if (auth()->check() && $user->hasRole('Admin')) {
				return true;
			} elseif (auth()->check() && $user->ability(['Agency Admin', 'Agency User'], ['Tender:edit']) && $this->organization_unit_id == $user->organization_unit_id) {
				return true;
			} elseif (self::canViewInternal($this->organization_unit_id)) {
				// Tender belum diluluskan. Sebelum ini hanya Agency Admin/User
				// dibenarkan, jadi Urusetia yang perlu menggerakkannya melalui
				// aliran kerja dihalang daripada membuka tendernya sendiri.
				return true;
			} else {
				return false;
			}
		} else {
			return true;
		}
	}

	public function canUpdate()
	{
		if (auth()->check()) {
			$user = auth()->user();

			if ($user->hasRole('Admin')) {
				return true;
			} elseif ($user->ability(['Agency Admin', 'Agency User'], ['Tender:edit']) && $this->organization_unit_id == $user->organization_unit_id) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}

	/**
	 * Public siar is done by the ketua jabatan (or an admin). Urusetia submission of
	 * penyediaan iklan does not publish the tender onto the public list.
	 */
	public function canPublish(): bool
	{
		if (! auth()->check()) {
			return false;
		}

		$user = auth()->user();

		if ($user->hasRole('Admin')) {
			return true;
		}

		return $user->hasRole('Agency Ketua Jabatan')
			&& (int) $this->organization_unit_id === (int) $user->organization_unit_id;
	}

	/**
	 * Tarikh go-live 3.0 (config app.tender_v3_golive, .env TENDER_V3_GOLIVE).
	 */
	public static function v3GoLiveAt(): string
	{
		return \Carbon\Carbon::parse(config('app.tender_v3_golive', '2026-11-16'))->startOfDay()->format('Y-m-d H:i:s');
	}

	/**
	 * Tender 2.0 = dicipta sebelum go-live 3.0 DAN tiada kaedah dokumen.
	 * kaedah_dokumen_id hanya wujud dalam 3.0 dan diisi oleh Cipta Tender 3.0.
	 * Tidak bergantung pada status_process_id kerana tender 2.0 boleh mendapat
	 * status selepas migrasi (cth. Siar semula dalam 3.0 menetapkan status 5).
	 */
	public function isLegacy20(): bool
	{
		if ($this->legacy20Cache !== null) {
			return $this->legacy20Cache;
		}

		$attributes = $this->getAttributes();

		if (array_key_exists('created_at', $attributes) && array_key_exists('kaedah_dokumen_id', $attributes)) {
			$createdAt = $attributes['created_at'];
			$kaedahDokumenId = $attributes['kaedah_dokumen_id'];
		} elseif ($this->exists && $this->getKey()) {
			// Query senarai yang tidak memilih lajur ini — ambil sekali, jangan teka.
			$row = static::query()->whereKey($this->getKey())->first(['created_at', 'kaedah_dokumen_id']);
			if (! $row) {
				return $this->legacy20Cache = false;
			}
			$createdAt = $row->getAttributes()['created_at'] ?? null;
			$kaedahDokumenId = $row->getAttributes()['kaedah_dokumen_id'] ?? null;
		} else {
			return false;
		}

		if ($kaedahDokumenId !== null || empty($createdAt)) {
			return $this->legacy20Cache = false;
		}

		return $this->legacy20Cache = \Carbon\Carbon::parse($createdAt)->lt(\Carbon\Carbon::parse(static::v3GoLiveAt()));
	}

	public function scopeLegacy20($q)
	{
		return $q->whereNull($q->qualifyColumn('kaedah_dokumen_id'))
			->where($q->qualifyColumn('created_at'), '<', static::v3GoLiveAt());
	}

	public function publishedByKetuaJabatan(): bool
	{
		if (empty($this->approver_id)) {
			return false;
		}

		// 2.0 menyimpan approvals.id (bukan users.id) dalam approver_id, jadi semakan
		// peranan di bawah akan melihat pengguna yang salah. Dalam 2.0, approver_id
		// hanya diisi semasa Siar — ia sudah disiarkan.
		if ($this->isLegacy20()) {
			return true;
		}

		$approver = $this->relationLoaded('approver') ? $this->approver : $this->approver()->first();

		return $approver
			&& ($approver->hasRole('Agency Ketua Jabatan') || $approver->hasRole('Admin'));
	}

	public function canAllowEdit()
	{
		if (auth()->check()) {
			$user = auth()->user();

			if ($this->approver_id > 0) {
				return false;
			}
			if ($user->hasRole('Admin')) {
				return true;
			} elseif ($user->ability(['Agency Admin', 'Agency User'], ['Tender:edit']) && $this->organization_unit_id == $user->organization_unit_id) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}

	/**
	 * Peranan yang terikat kepada sesebuah agensi, bukan kepada umum atau
	 * pembekal. Diambil daripada Role::scopeAvailableRoles() berserta
	 * 'Agency Admin' yang memberikannya.
	 */
	public const INTERNAL_AGENCY_ROLES = [
		'Agency Admin',
		'Agency User',
		'Agency Finance',
		'Agency Urusetia',
		'Agency Jawatankuasa',
		'Agency Lembaga Perolehan',
		'Jawatankuasa Sebut Harga Agensi',
		'Agency Ketua Jabatan',
	];

	/**
	 * Kakitangan dalaman agensi yang berhak melihat tender agensi sendiri,
	 * termasuk yang belum diiklankan.
	 *
	 * Sengaja berasingan daripada canShowUpdate(). Kaedah itu tentang hak
	 * MENGEMAS KINI dan digunakan di lebih 20 tempat untuk mengawal butang
	 * sunting; menambah peranan ke dalamnya akan memberi kuasa yang tidak
	 * diminta. Melihat bukan mengemas kini, jadi ia diasingkan.
	 *
	 * Dalam 2.0 mencipta tender bermakna terus mengiklankannya, jadi
	 * advertise_start_date sentiasa berisi dan senarai agensi sentiasa
	 * memaparkannya. Dalam 3.0 pengiklanan ialah peringkat kelima, jadi tender
	 * yang baru dicipta mempunyai advertise_start_date NULL dan tersingkir
	 * daripada penapis awam — menjadikan kakitangan agensi tidak nampak kerja
	 * mereka sendiri.
	 */
	public static function canViewInternal($organization_unit_id)
	{
		if (!auth()->check()) {
			return false;
		}

		$user = auth()->user();

		// Peranan pusat / negeri — sama dengan RestrictsTenderByRole::userBypassesTenderScoping().
		// Tanpa ini, Admin UPEN di /agency/{id} hanya nampak tender awam (sudah diiklankan).
		if ($user->hasRole('Admin')
			|| $user->hasRole('Admin UPEN')
			|| $user->hasRole('Admin PWN')
			|| $user->hasRole('Admin Kewangan')
			|| $user->hasRole('Front Desk')
			|| $user->hasRole('Lembaga Perolehan Negeri Selangor')) {
			return true;
		}

		if (empty($user->organization_unit_id)) {
			return false;
		}

		// Bandingkan sebagai integer: id daripada laluan URL boleh jadi rentetan,
		// dan perbandingan ketat pada jenis bercampur gagal secara senyap.
		return (int) $organization_unit_id === (int) $user->organization_unit_id
			&& $user->hasRole(self::INTERNAL_AGENCY_ROLES);
	}

	public static function canShowUpdate($organization_unit_id)
	{
		if (auth()->check()) {
			$user = auth()->user();

			if ($user->hasRole('Admin')) {
				return true;
			} elseif ($user->ability(['Agency Admin', 'Agency User'], ['Tender:edit']) && (int) $organization_unit_id === (int) $user->organization_unit_id) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}

	public function canShowTabs()
	{
		if ($this->publish_prices > 0) {
			return true;
		} else {
			if (auth()->check()) {
				$user = auth()->user();

				if ($user->can('Tender:vendors:all')) {
					return true;
				} elseif ($user->can('Tender:vendors') && $this->organization_unit_id == $user->organization_unit_id) {
					return true;
				} else {
					return false;
				}
			}
		}
	}

	public function canShowFiles($vendor_id)
	{
		if (auth()->check()) {
			$user = auth()->user();

			if ($user->hasRole('Admin')) {
				return true;
			} elseif ($user->ability(['Agency Admin', 'Agency User', 'Agency Ketua Jabatan'], []) && $this->organization_unit_id == $user->organization_unit_id) {
				// Agency Ketua Jabatan dihadkan kepada agensinya sendiri, sama seperti
				// Agency Admin dan Agency User — hanya Admin melihat semua agensi.
				return true;
			} elseif ($user->hasRole('Vendor') && $this->hasParticipate($vendor_id)) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}

	public function onlyShowPrices()
	{
		if (auth()->check() && auth()->user()->hasRole('Vendor')) {
			return true;
		} elseif (!auth()->check()) {
			return true;
		} elseif (auth()->user()->ability(['Agency Admin', 'Agency User'], []) && $this->organization_unit_id != auth()->user()->organization_unit_id) {
			return true;
		} else {
			return false;
		}
	}

	/**
	 * Admin-only hard delete, and only before the tender is posted to public Iklan
	 * (Siar). Once approver_id / ketua-jabatan publish is set, deletion is blocked.
	 * Also blocked when vendors have already purchased / unlocked the dokumen.
	 */
	public function canDelete()
	{
		if (! auth()->check() || ! auth()->user()->hasRole('Admin')) {
			return false;
		}

		if ($this->publishedByKetuaJabatan() || ! empty($this->approver_id)) {
			return false;
		}

		if ($this->participants()->where('participate', 1)->exists()) {
			return false;
		}

		return true;
	}

	public function canCancel()
	{
		if (auth()->check()) {
			if (auth()->user()->hasRole('Admin')) {
				return true;
			} elseif (auth()->user()->ability(['Agency Admin'], ['Tender:cancel'])) {
				return true;
			}
		} else {
			return false;
		}
	}

	// Batal Siar rewinds the tender to Penyediaan Iklan, so block it once vendor documents are in.
	public function canCancelSiar()
	{
		if (!$this->canCancel()) {
			return false;
		}

		return (int) ($this->status_process_id ?? 0) < TenderProcessStatus::HANTAR_DOKUMEN_SYARIKAT;
	}

	public function canApprove()
	{
		if (auth()->check()) {
			if (auth()->user()->hasRole('Admin')) {
				return true;
			}
		} else {
			return false;
		}
	}

	public function canPurchase()
	{
		if (auth()->check() && auth()->user()->hasRole('Vendor')) {
			// Iklan Sahaja: paparan iklan sahaja — tiada beli / tambah ke senarai.
			if (! $this->publishedByKetuaJabatan()) {
				return false;
			} elseif ($this->isIklanSahaja()) {
				return false;
			} elseif ($this->manual_payment) {
				return false;
			} elseif ($this->hasParticipate(auth()->user()->vendor_id)) {
				return false;
			} elseif (in_array($this->id, session('cart_items', []))) {
				return false;
			} elseif (!$this->canParticipate(auth()->user()->vendor_id)) {
				return false;
			} elseif ($this->documentSalesNotYetOpen() || $this->documentSalesClosed()) {
				return false;
			} else {
				return true;
			}
		} else {
			return false;
		}
	}

	/**
	 * Relationships
	 */

	public function creator()
	{
		return $this->belongsTo('App\User', 'creator_id', 'id');
	}

	public function approver()
	{
		return $this->belongsTo('App\User', 'approver_id', 'id');
	}

	public function officer()
	{
		return $this->belongsTo('App\User', 'officer_id', 'id');
	}

	public function tenderer()
	{
		return $this->belongsTo('App\OrganizationUnit', 'organization_unit_id');
	}

	public function jawatankuasas()
	{
		return $this->hasMany(\App\Models\Jawatankuasa::class, 'tender_id');
	}

	public function kaedahPerolehan()
	{
		return $this->belongsTo(\App\Models\Ref\RefKaedahPerolehan::class, 'kaedah_perolehan_id');
	}

	public function kaedahDokumen()
	{
		return $this->belongsTo(\App\Models\Ref\RefKaedahDokumen::class, 'kaedah_dokumen_id');
	}

	public function iklanDokumens()
	{
		return $this->hasMany(\App\Models\TenderIklanDokumen::class, 'tender_id')->orderBy('sort_order')->orderBy('id');
	}

	public function usesIklanDokumen(): bool
	{
		if (! $this->relationLoaded('kaedahDokumen')) {
			$this->load('kaedahDokumen');
		}

		return (bool) $this->kaedahDokumen?->skips_to_penyediaan_iklan;
	}

	/**
	 * Kaedah "Bayaran Dokumen Secara Online" (ref_kaedah_dokumens.code = online).
	 */
	public function isBayaranDokumenOnline(): bool
	{
		if (! $this->relationLoaded('kaedahDokumen')) {
			$this->load('kaedahDokumen');
		}

		return ($this->kaedahDokumen?->code ?? '') === 'online';
	}

	/**
	 * Kaedah "Bayaran Dokumen dan Penilaian secara online" (code = online_penilaian).
	 */
	public function isBayaranDokumenOnlinePenilaian(): bool
	{
		if (! $this->relationLoaded('kaedahDokumen')) {
			$this->load('kaedahDokumen');
		}

		return ($this->kaedahDokumen?->code ?? '') === 'online_penilaian';
	}

	/**
	 * Vendor must pay dokumen via FPX cart (online / online_penilaian).
	 */
	public function requiresOnlineDokumenPayment(): bool
	{
		return $this->isBayaranDokumenOnline() || $this->isBayaranDokumenOnlinePenilaian();
	}

	/**
	 * Kaedah "Pembelian & Bayaran Manual di Agensi (Iklan Sahaja)" (code = manual).
	 * No online payment — vendor may "add to list" to unlock dokumen downloads.
	 */
	public function isIklanSahajaManual(): bool
	{
		if (! $this->relationLoaded('kaedahDokumen')) {
			$this->load('kaedahDokumen');
		}

		return ($this->kaedahDokumen?->code ?? '') === 'manual';
	}

	/**
	 * Only Manual (Iklan Sahaja) skips FPX — "Tambah ke Senarai".
	 * Online kaedah must use cart + FPX.
	 */
	public function shouldBypassDokumenPayment(): bool
	{
		return $this->isIklanSahajaManual();
	}

	public function vendorDokumenActionLabel(): string
	{
		if ($this->isIklanSahajaManual()) {
			return 'Tambah ke Senarai';
		}

		return 'Tambah Kepada Senarai Tempahan';
	}

	/**
	 * Record vendor as purchased (participate=1) without a payment gateway transaction.
	 */
	public function grantBypassDokumenPurchase(int $vendorId): TenderVendor
	{
		$purchase = $this->participants()->where('vendor_id', $vendorId)->first();

		if ($purchase) {
			$purchase->participate = 1;
			$purchase->amount = $this->price;
			if (empty($purchase->ref_number)) {
				$purchase->ref_number = TenderVendor::generateNumber($this->id);
			}
			$purchase->save();
		} else {
			$purchase = $this->participants()->save(new TenderVendor([
				'vendor_id' => $vendorId,
				'participate' => 1,
				'amount' => $this->price,
				'ref_number' => TenderVendor::generateNumber($this->id),
			]));
		}

		// kod_pembekal assigned on hantar dokumen, not on purchase/bypass

		return $purchase;
	}

	public const LEMBAGA_ANGGARAN_THRESHOLD = 5000000.0;

	public function scopeAppointedTo($query, $user, string|array $jenis)
	{
		$jenis = (array) $jenis;
		$table = $query->getModel()->getTable();
		$committeeTable = \Illuminate\Support\Facades\Schema::hasTable('jawatankuasas')
			? 'jawatankuasas'
			: 'jawatankuasa';

		return $query->whereIn("{$table}.id", function ($sub) use ($user, $jenis, $committeeTable) {
			$sub->from($committeeTable)
				->select('tender_id')
				->where('user_id', $user->id)
				->whereIn('jenis_jawatankuasa', $jenis);
			if ($committeeTable === 'jawatankuasas') {
				$sub->where('is_current', true);
			}
		});
	}

	public function isAppointedTo($user, string|array $jenis): bool
	{
		if (!$user) {
			return false;
		}

		return $this->jawatankuasas()
			->where('user_id', $user->id)
			->whereIn('jenis_jawatankuasa', (array) $jenis)
			->exists();
	}

	public function scopeForLembagaDecision($query, $user)
	{
		$threshold = self::LEMBAGA_ANGGARAN_THRESHOLD;
		$isAgency = $user && $user->hasRole('Agency Lembaga Perolehan');
		$isNegeri = $user && $user->hasRole('Lembaga Perolehan Negeri Selangor');

		if ($isAgency && $isNegeri) {
			return $query;
		}

		if ($isAgency) {
			return $query->where(function ($q) use ($threshold) {
				$q->where(function ($q2) {
					$q2->whereHas('kaedahPerolehan', fn ($k) => $k->where('name', 'Sebut Harga'))
						->orWhere(function ($q3) {
							$q3->whereNull('kaedah_perolehan_id')->where('type', 'quotation');
						});
				})->orWhere(function ($q2) use ($threshold) {
					$q2->where(function ($q3) {
						$q3->whereHas('kaedahPerolehan', fn ($k) => $k->where('name', 'Tender'))
							->orWhere(function ($q4) {
								$q4->whereNull('kaedah_perolehan_id')->where('type', 'tender');
							});
					})->where('anggaran_jabatan', '<', $threshold);
				});
			});
		}

		if ($isNegeri) {
			return $query->where(function ($q) {
				$q->whereHas('kaedahPerolehan', fn ($k) => $k->where('name', 'Tender'))
					->orWhere(function ($q2) {
						$q2->whereNull('kaedah_perolehan_id')->where('type', 'tender');
					});
			})->where('anggaran_jabatan', '>=', $threshold);
		}

		if ($user && $user->hasRole('Jawatankuasa Sebut Harga Agensi')) {
			return $query->where(function ($q) {
				$q->whereHas('kaedahPerolehan', fn ($k) => $k->where('name', 'Sebut Harga'))
					->orWhere(function ($q2) {
						$q2->whereNull('kaedah_perolehan_id')->where('type', 'quotation');
					});
			});
		}

		return $query;
	}

	public function isVisibleToLembaga($user): bool
	{
		if (!$user) {
			return false;
		}

		$threshold = self::LEMBAGA_ANGGARAN_THRESHOLD;
		$isSebutHarga = $this->isSebutHargaKaedah();
		$isTender = $this->isTenderKaedah();
		$anggaran = (float) ($this->anggaran_jabatan ?? 0);

		if ($user->hasRole('Agency Lembaga Perolehan') && $user->hasRole('Lembaga Perolehan Negeri Selangor')) {
			return true;
		}

		if ($user->hasRole('Agency Lembaga Perolehan')) {
			return $isSebutHarga || ($isTender && $anggaran < $threshold);
		}

		if ($user->hasRole('Lembaga Perolehan Negeri Selangor')) {
			return $isTender && $anggaran >= $threshold;
		}

		if ($user->hasRole('Jawatankuasa Sebut Harga Agensi')) {
			return $isSebutHarga;
		}

		return true;
	}

	public function news()
	{
		return $this->hasMany('App\News');
	}

	public function exceptions()
	{
		return $this->hasMany('App\Models\ExceptionTender');
	}

	public function siteVisits()
	{
		return $this->hasMany('App\TenderVisit');
	}

	public function codes()
	{
		return $this->hasMany('App\TenderCode');
	}

	public function participants()
	{
		return $this->hasMany('App\TenderVendor');
	}

	/**
	 * Morph class names written into uploads.uploadable_type across 2.0 / 3.0.
	 *
	 * @return list<string>
	 */
	public static function uploadMorphTypes(): array
	{
		return array_values(array_unique([
			self::class,
			'App\Tender',
			'App\Models\Tender',
		]));
	}

	/**
	 * Tender attachments (meja public=1 + dokumen tender/tawaran public=0).
	 * Uses hasMany + type aliases so migrated 2.0 rows still resolve when
	 * uploadable_type is App\Models\Tender vs App\Tender.
	 */
	public function files()
	{
		return $this->hasMany(Upload::class, 'uploadable_id', 'id')
			->whereIn('uploadable_type', static::uploadMorphTypes());
	}

	public function invites()
	{
		return $this->hasMany('App\TenderInvite');
	}

	public function histories()
	{
		return $this->hasMany('App\TenderHistory');
	}

	public function eligibles()
	{
		return $this->hasMany('App\TenderEligible');
	}

	public function petenderPerformances()
	{
		return $this->hasMany(PetenderPerformance::class, 'tender_id');
	}

	public function kewanganProgress()
	{
		return $this->hasOne(\App\Models\TenderKewanganProgress::class, 'tender_id');
	}

	/**
	 * Decorators
	 */

	public function getAdvertiseDateRangeAttribute()
	{
		if (isset($this->advertise_start_date) && isset($this->advertise_stop_date)) {
			return implode(' - ', [
				Carbon::parse($this->advertise_start_date)->format('d M Y'),
				Carbon::parse($this->advertise_stop_date)->format('d M Y')
			]);
		} else {
			return null;
		}
	}

	public function getDocumentDateRangeAttribute()
	{
		if (isset($this->document_start_date) && isset($this->document_stop_date)) {
			return implode(' - ', [
				Carbon::parse($this->document_start_date)->format('d M Y'),
				Carbon::parse($this->document_stop_date)->format('d M Y')
			]);
		} else {
			return null;
		}
	}

	public function getTarikhIklanDisplayAttribute(): string
	{
		return $this->formatDateRangeDisplay($this->advertise_start_date, $this->advertise_stop_date);
	}

	public function getTarikhJualDisplayAttribute(): string
	{
		return $this->formatDateRangeDisplay($this->document_start_date, $this->document_stop_date);
	}

	public function getTarikhTutupDisplayAttribute(): string
	{
		if (empty($this->submission_datetime)) {
			return '-';
		}

		return Carbon::parse($this->submission_datetime)->format('j M Y');
	}

	public function getMasaTutupDisplayAttribute(): string
	{
		if (empty($this->submission_datetime)) {
			return '-';
		}

		return Carbon::parse($this->submission_datetime)->format('g:i A');
	}

	protected function formatDateRangeDisplay($start, $stop): string
	{
		if (empty($start) && empty($stop)) {
			return '-';
		}

		$startLabel = empty($start) ? '-' : Carbon::parse($start)->format('j M Y');
		$stopLabel = empty($stop) ? '-' : Carbon::parse($stop)->format('j M Y');

		return $startLabel . ' - ' . $stopLabel;
	}

	public function getMofCodesAttribute()
	{
		return $this->codes()->with('code')->orderBy('order', 'asc')->where('code_type', 'mof')->get();
	}

	public function getMofCodeGroupsAttribute()
	{
		$data = $this->mof_codes;
		$groups = array();

		foreach ($data as $d) {
			if (! $d->code) {
				continue;
			}
			$order = $d['order'];
			if (isset($groups[$order])) {
				$groups[$order]['codes'][$d['code_id']] =  $d->code->label2;
			} else {
				$groups[$order] = array(
					'inner_rule' => $d['inner_rule'],
					'join_rule' => $d['join_rule'],
					'codes' => array(
						$d['code_id'] => $d->code->label2
					)
				);
			}
		}

		return $groups;
	}

	public function getMofCodeGroupsByCodeAttribute()
	{
		$data = $this->mof_codes;
		$groups = array();

		foreach ($data as $d) {
			if (! $d->code) {
				continue;
			}
			$order = $d['order'];
			if (isset($groups[$order])) {
				$groups[$order]['codes'][$d['code_id']] =  $d->code->code;
			} else {
				$groups[$order] = array(
					'inner_rule' => $d['inner_rule'],
					'join_rule' => $d['join_rule'],
					'codes' => array(
						$d['code_id'] => $d->code->code
					)
				);
			}
		}

		return $groups;
	}


	public function getCidbCodesAttribute()
	{
		return $this->codes()->with('code')->orderBy('order', 'asc')->where('code_type', 'cidb')->get();
	}

	public function getCidbCodeGroupsAttribute()
	{
		$data = $this->cidb_codes;
		$groups = array();

		foreach ($data as $d) {
			if (! $d->code) {
				continue;
			}
			$order = $d['order'];
			if (isset($groups[$order])) {
				$groups[$order]['codes'][$d['code_id']] =  $d->code->label2;
			} else {
				$groups[$order] = array(
					'inner_rule' => $d['inner_rule'],
					'join_rule' => $d['join_rule'],
					'codes' => array(
						$d['code_id'] => $d->code->label2
					)
				);
			}
		}

		return $groups;
	}

	public function getCidbCodeGroupsByCodeAttribute()
	{
		$data = $this->cidb_codes;
		$groups = array();

		foreach ($data as $d) {
			if (! $d->code) {
				continue;
			}
			$order = $d['order'];
			if (isset($groups[$order])) {
				$groups[$order]['codes'][$d['code_id']] =  $d->code->code;
			} else {
				$groups[$order] = array(
					'inner_rule' => $d['inner_rule'],
					'join_rule' => $d['join_rule'],
					'codes' => array(
						$d['code_id'] => $d->code->code
					)
				);
			}
		}

		return $groups;
	}

	public function getCidbGradesAttribute()
	{
		return $this->codes()->where('code_type', 'cidb-g')->get();
	}

	public function getTableFilesAttribute()
	{
		return $this->files()->where('public', 1)->orderBy('name', 'asc')->get();
	}

	public function getTenderFilesAttribute()
	{
		return $this->files()->where('public', 0)->orderBy('name', 'asc')->get();
	}

	/**
	 * Kaedah perolehan: 1 = Tender, 2 = Sebut Harga.
	 * Falls back to legacy type when kaedah_perolehan_id is null.
	 */
	public function resolvedKaedahPerolehanId(): ?int
	{
		if ($this->kaedah_perolehan_id !== null) {
			return (int) $this->kaedah_perolehan_id;
		}

		return match ($this->type) {
			'quotation' => 2,
			'tender' => 1,
			default => null,
		};
	}

	/**
	 * Kaedah perolehan tender ini, dinormalkan kepada 'tender' atau 'quotation'.
	 *
	 * Dahulunya ketiga-tiga predikat di bawah membandingkan id mentah dengan 1
	 * dan 2. Nilai itu bukan pengecam yang stabil — `ref_kaedah_perolehans`
	 * disemai semula oleh migration, jadi id sebenarnya bergantung pada
	 * AUTO_INCREMENT jadual pada masa itu (35 dan 36 pada pangkalan data ini).
	 * Setiap tender yang dicipta dengan kaedah_perolehan_id sebenar gagal
	 * padanan itu: tab Dokumen tersembunyi, dan setiap Sebut Harga dilabel
	 * sebagai Tender pada Surat SST serta laporan penilaian.
	 *
	 * Padanan kini dibuat mengikut nama baris rujukan, yang kekal walaupun id
	 * berubah.
	 */
	public function kaedahPerolehanKind(): ?string
	{
		if (! $this->kaedahPerolehanKindResolved) {
			$this->kaedahPerolehanKindResolved = true;
			$this->kaedahPerolehanKindCache = $this->resolveKaedahPerolehanKind();
		}

		return $this->kaedahPerolehanKindCache;
	}

	private function resolveKaedahPerolehanKind(): ?string
	{
		if ($this->kaedah_perolehan_id !== null) {
			$name = DB::table('ref_kaedah_perolehans')
				->where('id', $this->kaedah_perolehan_id)
				->value('name');

			return match (mb_strtolower(trim((string) $name))) {
				'tender'      => 'tender',
				'sebut harga' => 'quotation',
				default       => null,
			};
		}

		// Tender lama tiada kaedah_perolehan_id; `type` ialah sumber asalnya.
		return in_array($this->type, ['tender', 'quotation'], true) ? $this->type : null;
	}

	public function isTenderKaedah(): bool
	{
		return $this->kaedahPerolehanKind() === 'tender';
	}

	public function isSebutHargaKaedah(): bool
	{
		return $this->kaedahPerolehanKind() === 'quotation';
	}

	/**
	 * Kaedah pembayaran "Pembelian & Bayaran Manual di Agensi (Iklan Sahaja)"
	 * (ref_kaedah_dokumens.code = manual) — dipilih semasa cipta tender.
	 *
	 * Bukan checkbox syarat only_advertise; itu medan berasingan.
	 */
	public function isIklanSahaja(): bool
	{
		return $this->isIklanSahajaManual();
	}

	/**
	 * Syarikat perlu daftar wakil lawatan tapak (bukan untuk Iklan Sahaja — paparan sahaja).
	 */
	public function allowsWakilLawatanRegistration(): bool
	{
		return ! $this->isIklanSahaja();
	}

	public function showDokumenSenaraiTab(): bool
	{
		// Iklan Sahaja: pemilik projek tidak muat naik senarai Dokumen Tender/Sebut Harga.
		if ($this->isIklanSahaja()) {
			return false;
		}

		return $this->kaedahPerolehanKind() !== null;
	}

	public function canShowDokumenSenaraiTab($vendor_id = null): bool
	{
		return $this->showDokumenSenaraiTab() && $this->canShowFiles($vendor_id);
	}

	public function dokumenSenaraiTabLabel(): string
	{
		return $this->isSebutHargaKaedah()
			? 'Dokumen Sebut Harga'
			: 'Dokumen Tender/Tawaran';
	}

	/**
	 * No. Tender / Sebut Harga for UI lists & detail headers.
	 * Prefer no_tender; fall back to ref_number (No. Rujukan Fail) only if empty.
	 */
	public function displayNoTender(): string
	{
		$no = trim((string) ($this->no_tender ?? ''));
		if ($no !== '') {
			return $no;
		}

		$ref = trim((string) ($this->ref_number ?? ''));

		return $ref !== '' ? $ref : '-';
	}

	public function hasParticipate($id)
	{
		$participate = $this->participants()->where('vendor_id', $id)->first();
		if ($participate) {
			return $participate->participate;
		} else {
			return false;
		}
	}

	public function hasOfficer()
	{
		return isset($this->officer_id);
	}

	public function isBlacklisted($vendor_id)
	{
		$vendor = Vendor::find($vendor_id);

		if (!$vendor) return false;

		$that = $this;

		$blacklists = $vendor->blacklists()
			->where('start', '<=', date('Y-m-d'))
			->where('end', '>=', date('Y-m-d'))
			->where('status', 'active')
			->where(function ($q) use ($that) {
				$q->orWhere('organization_unit_id', $that->organization_unit_id)->orWhere('organization_unit_id', 'IS NULL');
			})
			->count();

		return $blacklists > 0;
	}

	public function canParticipate($vendor_id)
	{

		$vendor = Vendor::find($vendor_id);
		$purchase = TenderVendor::where('vendor_id', $vendor_id)->where('tender_id', $this->id)->first();
		if ($this->tenderer->is_gateway_locked) return false;
		if (!$vendor) return false;
		if (!$this->validDocumentDate()) return false;
		if ($purchase && $purchase->exception == 1) return true;

		$participate = true;

		if (!$vendor->canParticipateInTenders()) {
			$participate = false;
		}

		$mof_participate = true;
		// when mof codes == 0 then the mof_participate will always true
		if (count($this->mof_codes) > 0) {
			$mof_participate = $vendor->mofValid();
			$mof_participate = $mof_participate && $this->matchCodes($vendor->id, 'mof');

			if ($this->only_bumiputera) {
				$mof_participate = $mof_participate && $vendor->mof_bumi;
			}
		}

		$cidb_participate = true;
		if (count($this->cidb_grades) > 0) {
			$cidb_participate = $cidb_participate && $vendor->cidbValid();
			$cidb_participate = $cidb_participate && $this->matchCidbGrade($vendor->id);
			$cidb_participate = $cidb_participate && $this->matchCidbCodesInverse($vendor->id);

			if ($this->only_bumiputera) {
				$cidb_participate = $cidb_participate && $vendor->cidb_bumi;
			}
		}

		if ($this->mof_cidb_rule == 'and') {
			$participate = $participate && ($mof_participate && $cidb_participate);
		} else {
			$participate = $participate && ($mof_participate || $cidb_participate);
		}

		if ($this->only_selangor == 1) {
			$participate = $participate && !empty($vendor->district_id);
		}

		if ($this->district_id != null && $this->district_id > 0) {
			$participate = $participate && \App\Vendor::vendorMatchesDistrictRules(
				$vendor->district_id,
				[(int) $this->district_id]
			);
		}

		// dev 22/6/2023 [START]

		//change by zayid 9/6/2023
		$district_list_rule = json_decode($this->district_list_rule);

		if ($district_list_rule === []) {
			$district_list_rule = false;
		}

		if ($district_list_rule == null) {
			$district_list_rule = false;
		}
		//ended here - zayid


		$tender_open_for_state_id 		= [];
		$tender_open_for_state_desc		= [];
		$tender_open_for_district_id 	= [];
		$tender_open_for_district_desc 	= [];

		if ($district_list_rule !== false) {
			$current_vendor_state_id 	= auth()->user()->vendor->state_id ?? "0";
			$current_vendor_district_id = auth()->user()->vendor->district_id ?? "0";

			foreach ($district_list_rule as $row_rules) {
				if ($row_rules->district_id == 0 && $row_rules->state_id != 0) {
					$tender_open_for_state_id[]		= $row_rules->state_id;
					$tender_open_for_state_desc[]	= \App\Models\Ref\RefState::find($row_rules->state_id)->description ?? "";
				} elseif ($row_rules->state_id == 0 && $row_rules->district_id != 0) {
					$tender_open_for_district_id[]		= $row_rules->district_id;
					$tender_open_for_district_desc[]	= \App\Models\Vendor::$districts[$row_rules->district_id] ?? "";
				}
			}
		}

		if ($district_list_rule !== false) {
			if (!in_array($current_vendor_state_id, $tender_open_for_state_id) && $current_vendor_district_id == 0 && $this->getNegeriListExist()) {
				$allowed = false;
				$participate = $participate && $allowed;
			} elseif ($current_vendor_state_id == 0 && $this->getDaerahListExist()
				&& ! \App\Vendor::vendorMatchesDistrictRules($current_vendor_district_id, $tender_open_for_district_id)) {
				$allowed = false;
				$participate = $participate && $allowed;
			} else {
				$allowed = true;
				$participate = $participate && $allowed;
			}
		}

		if (auth()->user()->vendor->district_id == null && auth()->user()->vendor->state_id == null) {
			$participate = false;
		}

		// dev 22/6/2023 [END]

		if ($this->briefing_required) {
			if ($purchase) {
				$participate = $participate && $purchase->briefing;
			} else {
				$participate = false;
			}
		}

		$participate = $participate && $this->attendVisits($vendor->id);
		$participate = !$this->isBlacklisted($vendor_id) && $participate;
		// Iklan Sahaja (manual): vendors may still "add to list" to unlock dokumen.
		// Other only_advertise tenders stay blocked from purchase.
		if ($this->only_advertise && ! $this->isIklanSahajaManual()) {
			$participate = false;
		}

		return $participate;
	}

	public function hasRequiredSiteVisits(): bool
	{
		return count($this->siteVisits) > 0
			&& $this->siteVisits->contains(fn ($visit) => (bool) $visit->required);
	}

	public function attendVisits($vendor_id)
	{
		// Iklan Sahaja: lawatan paparan sahaja — tiada syarat wakil / kehadiran untuk beli.
		if ($this->isIklanSahaja()) {
			return true;
		}

		if (! $this->hasRequiredSiteVisits()) {
			return true;
		}

		$participate = true;
		foreach ($this->siteVisits as $visit) {
			if ($visit->required) {
				$participate = $participate && TenderVisitor::hasVisit($visit->id, $vendor_id);
			}
		}

		return $participate;
	}

	public function attendBriefing($vendor_id)
	{
		if (is_null($this->briefing_required) || $this->briefing_required == 0) {
			return true;
		}
		$purchase = $this->participants()->where('vendor_id', $vendor_id)->first();
		return isset($purchase) && $purchase->briefing;
	}

	/**
	 * Purchase / participate sales window uses tarikh jual (document_start_date),
	 * not tarikh iklan. Key-in after purchase uses isWithinVendorDokumenWindow().
	 */
	public function validDocumentDate()
	{
		return $this->isWithinDocumentSalesWindow();
	}

	/**
	 * Document sales open at tarikh jual (penyediaan iklan), falling back to document_start_date.
	 */
	public function documentSalesOpensAt(): ?Carbon
	{
		$iklan = $this->penyediaanIklanMeta();
		$fromMeta = $this->combineIklanDateTime(
			$iklan['tarikh_jual'] ?? null,
			$iklan['masa_jual'] ?? null,
			'00:00'
		);
		if ($fromMeta) {
			return $fromMeta;
		}

		if (! empty($this->document_start_date)) {
			return Carbon::parse($this->document_start_date)->startOfDay();
		}

		return null;
	}

	/**
	 * Document sales close at tarikh/masa tutup, falling back to document_stop_date end of day
	 * then submission_datetime.
	 */
	public function documentSalesClosesAt(): ?Carbon
	{
		$iklan = $this->penyediaanIklanMeta();
		$fromMeta = $this->combineIklanDateTime(
			$iklan['tarikh_tutup'] ?? null,
			$iklan['masa_tutup'] ?? null,
			'23:59'
		);
		if ($fromMeta) {
			return $fromMeta;
		}

		if (! empty($this->document_stop_date)) {
			return Carbon::parse($this->document_stop_date)->endOfDay();
		}

		if (! empty($this->submission_datetime)) {
			return Carbon::parse($this->submission_datetime);
		}

		return null;
	}

	public function isWithinDocumentSalesWindow(?Carbon $at = null): bool
	{
		$at = $at ?? Carbon::now();
		$opens = $this->documentSalesOpensAt();
		$closes = $this->documentSalesClosesAt();

		if ($opens === null && $closes === null) {
			return false;
		}

		if ($opens !== null && $at->lt($opens)) {
			return false;
		}

		if ($closes !== null && $at->gte($closes)) {
			return false;
		}

		return true;
	}

	/**
	 * Vendor dokumen key-in opens at tarikh/masa iklan (penyediaan iklan),
	 * falling back to advertise_start_date start of day.
	 */
	public function vendorDokumenOpensAt(): ?Carbon
	{
		$iklan = $this->penyediaanIklanMeta();
		$fromMeta = $this->combineIklanDateTime(
			$iklan['tarikh_iklan'] ?? null,
			$iklan['masa_iklan'] ?? null,
			'00:00'
		);
		if ($fromMeta) {
			return $fromMeta;
		}

		if (! empty($this->advertise_start_date)) {
			return Carbon::parse($this->advertise_start_date)->startOfDay();
		}

		return null;
	}

	/**
	 * Vendor dokumen key-in closes at tarikh/masa tutup, falling back to submission_datetime.
	 */
	public function vendorDokumenClosesAt(): ?Carbon
	{
		$iklan = $this->penyediaanIklanMeta();
		$fromMeta = $this->combineIklanDateTime(
			$iklan['tarikh_tutup'] ?? null,
			$iklan['masa_tutup'] ?? null,
			'12:00'
		);
		if ($fromMeta) {
			return $fromMeta;
		}

		if (! empty($this->submission_datetime)) {
			return Carbon::parse($this->submission_datetime);
		}

		return null;
	}

	public function isWithinVendorDokumenWindow(?Carbon $at = null): bool
	{
		$at = $at ?? Carbon::now();
		$opens = $this->vendorDokumenOpensAt();
		$closes = $this->vendorDokumenClosesAt();

		if ($opens === null && $closes === null) {
			return true;
		}

		if ($opens !== null && $at->lt($opens)) {
			return false;
		}

		if ($closes !== null && $at->gte($closes)) {
			return false;
		}

		return true;
	}

	public function vendorDokumenWindowBlockedReason(?Carbon $at = null): ?string
	{
		if ($this->isWithinVendorDokumenWindow($at)) {
			return null;
		}

		$at = $at ?? Carbon::now();
		$opens = $this->vendorDokumenOpensAt();
		$closes = $this->vendorDokumenClosesAt();

		if ($opens !== null && $at->lt($opens)) {
			return 'Tempoh key-in dokumen belum bermula. Dibuka pada '.$opens->format('d/m/Y H:i').'.';
		}

		if ($closes !== null && $at->gte($closes)) {
			return 'Tempoh key-in dokumen telah tamat pada '.$closes->format('d/m/Y H:i').'.';
		}

		return 'Di luar tempoh key-in dokumen.';
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function penyediaanIklanMeta(): array
	{
		$record = \App\Models\PenyediaanIklan::query()
			->where('tender_id', $this->id)
			->first();

		if (! $record || ! is_array($record->meta)) {
			return [];
		}

		$iklan = $record->meta['iklan'] ?? [];

		return is_array($iklan) ? $iklan : [];
	}

	protected function combineIklanDateTime(?string $date, ?string $time, string $defaultTime): ?Carbon
	{
		$parsedDate = $this->parseFlexibleIklanDate($date);
		if ($parsedDate === null) {
			return null;
		}

		$parsedTime = trim((string) $time);
		if ($parsedTime === '') {
			$parsedTime = $defaultTime;
		}

		try {
			return Carbon::parse($parsedDate.' '.$parsedTime);
		} catch (\Throwable) {
			try {
				return Carbon::parse($parsedDate)->setTimeFromTimeString($defaultTime);
			} catch (\Throwable) {
				return Carbon::parse($parsedDate)->startOfDay();
			}
		}
	}

	protected function parseFlexibleIklanDate(?string $value): ?string
	{
		if ($value === null || trim($value) === '') {
			return null;
		}

		$formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'j M Y', 'd M Y'];
		foreach ($formats as $format) {
			try {
				return Carbon::createFromFormat($format, trim($value))->format('Y-m-d');
			} catch (\Throwable) {
				continue;
			}
		}

		try {
			return Carbon::parse($value)->format('Y-m-d');
		} catch (\Throwable) {
			return null;
		}
	}

	public function documentSalesNotYetOpen(): bool
	{
		$opens = $this->documentSalesOpensAt();
		if ($opens === null) {
			return true;
		}

		return Carbon::now()->lt($opens);
	}

	public function documentSalesClosed(): bool
	{
		$closes = $this->documentSalesClosesAt();
		if ($closes === null) {
			return true;
		}

		return Carbon::now()->gte($closes);
	}

	public function nearSubmission()
	{
		if (empty($this->submission_datetime)) {
			return false;
		}

		$submission_date = Carbon::parse($this->submission_datetime);
		if ($submission_date->timestamp > time()) {
			$minus_a_day = $submission_date->subDay();
			return time() > $minus_a_day->timestamp;
		} else {
			return false;
		}
	}

	public function nearDocumentStop()
	{
		if (empty($this->document_stop_date)) {
			return false;
		}

		$submission_date = Carbon::parse($this->document_stop_date);
		if ($submission_date->subDay()->timestamp > time()) {
			return $submission_date->addDay()->timestamp < time();
		} else {
			return false;
		}
	}

	public function getCodes($type)
	{
		if (count($this->{$type . '_codes'}) == 0) return [];

		$codes = $this->{$type . '_code_groups'};

		$vendor_ids = [];

		foreach ($codes as $order => $data) {
			$vendors = Vendor::withCodes(array_keys($data['codes']), $type, $data['inner_rule']);

			if ($order == 1) {
				$vendor_ids = $vendors;
			} else {
				if ($codes[$order - 1]['join_rule'] == 'and') {

					if (!is_array($vendor_ids))
						$vendor_ids = $vendor_ids->toArray();
					if (!is_array($vendors))
						$vendors = $vendors->toArray();

					$vendor_ids = array_intersect($vendor_ids, $vendors);
				}
				if ($codes[$order - 1]['join_rule'] == 'or') {

					if (!is_array($vendor_ids))
						$vendor_ids = $vendor_ids->toArray();
					if (!is_array($vendors))
						$vendors = $vendors->toArray();

					$vendor_ids = array_merge($vendor_ids, $vendors);
				}
			}
		}

		return $vendor_ids;
	}

	public function matchCodes($vendor_id, $type)
	{
		if (count($this->{$type . '_codes'}) == 0)
			return true;

		//return in_array($vendor_id, (array) $this->getCodes($type));
		return in_array($vendor_id, json_decode(json_encode($this->getCodes($type)), true)); // Mirul 2019 Nov 26
	}


	public function matchCidbGrade($vendor_id)
	{
		$grades = $this->cidb_grades->pluck('code_id');
		return VendorCode::whereCodeType('cidb-g')->whereVendorId($vendor_id)->whereIn('code_id', $grades)->count() > 0;
	}

	public function getMatchCidbGrades($vendor_id)
	{
		$grades = $this->cidb_grades->pluck('code_id');
		return VendorCode::whereCodeType('cidb-g')->whereVendorId($vendor_id)->whereIn('code_id', $grades)->get();
	}

	public function matchCidbCodes($vendor_id)
	{
		$matched = false;
		$match_cidb_grades = $this->getMatchCidbGrades($vendor_id);

		if (count($match_cidb_grades) > 0 && count($this->cidb_codes)) {
			$code_groups = $this->cidb_code_groups;
			foreach ($match_cidb_grades as $vendor_code) {
				$grade_matched = false;

				foreach ($this->cidb_code_groups as $order => $group) {
					$code_matched = false;
					$vendor_code_count = $vendor_code->children()->whereIn('code_id', array_keys($group['codes']))->count();
					$group_code_count = count(array_keys($group['codes']));
					$code_matched = $group['inner_rule'] == 'and' ? $vendor_code_count == $group_code_count : $vendor_code_count > 0;

					if ($order > 1) {
						$join_rule = $this->cidb_code_groups[$order - 1]['join_rule'];
						$grade_matched = $join_rule == 'and' ? $grade_matched && $code_matched : $grade_matched || $code_matched;
					} else {
						$grade_matched = $code_matched;
					}
				}

				$matched = $grade_matched || $matched;
			}
		}

		return $matched;
	}

	public function matchCidbCodesInverse($vendor_id)
	{
		$vendor = Vendor::find($vendor_id);
		$grades = $this->cidb_grades->pluck('code_id');

		if (empty($vendor)) {
			return false;
		}

		if (empty($grades)) {
			return true;
		}

		// Grade-only filter: if no specialization groups were set on the tender,
		// matching the CIDB grade (already checked via matchCidbGrade) is enough.
		// Previously an empty group list always returned false and blocked every vendor.
		if (count($this->cidb_code_groups) === 0) {
			return true;
		}

		// Get parent cidb-g based on $grades in table code_vendor
		$parent_cidbg = $vendor->vendorCodes()->where('code_type', 'cidb-g')->whereIn('code_id', $grades->toArray())->pluck('id');


		$group_matched = false;

		foreach ($this->cidb_code_groups as $order => $group) {
			$inner_matched = false;

			// $codes = $vendor->vendorCodes()->whereCodeType('cidb')->whereIn('code_id', array_keys($group['codes']))->get();
			$codes = $vendor->vendorCodes()->where('code_type', 'cidb')->whereIn('parent_id', $parent_cidbg->toArray())->whereIn('code_id', array_keys($group['codes']))->get();

			$inner_matched = $inner_matched || ($group['inner_rule'] == 'and' ? count($codes) == count(array_keys($group['codes'])) : count($codes) > 0);


			foreach ($codes as $code) {
				if (!is_array($grades)) {
					$grades = $grades->toArray();
				}
				$inner_matched = $inner_matched && in_array($code->parent->code_id, $grades);
			}

			if ($order > 1) {
				$join_rule = $this->cidb_code_groups[$order - 1]['join_rule'];
				$group_matched = ($join_rule == 'and' ? $group_matched && $inner_matched : $group_matched || $inner_matched);
			} else {
				$group_matched = $inner_matched;
			}
		}

		return $group_matched;
	}

	public function canShowPrices()
	{
		return time() > strtotime($this->submission_datetime);
	}

	public function canShowWinner()
	{
		return $this->publish_prices;
	}

	public function hasBriefing()
	{
		return isset($this->briefing_datetime) && isset($this->briefing_address);
	}

	public function hasException()
	{
		return $this->allow_exception == 1;
	}

	public function updateTender($audit = true)
	{

		$data = request();
		$uploads = request()->file();

		if (isset($data['site_visits'])) {

			foreach ($data['site_visits'] as $visit) {
				if (isset($visit['id']) && !empty($visit['id'])) {
					$site_visit = $this->siteVisits()->find($visit['id']);

					if ($site_visit) {
						$site_visit->datetime  = Carbon::parse($visit['date']);
						$site_visit->address   = $visit['address'];
						$site_visit->meetpoint = $visit['meetpoint'];
						$site_visit->required  = isset($visit['required']);
						$site_visit->save();
					}
				} else {
					$test = $this->siteVisits()->save(new TenderVisit([
						'datetime'  => Carbon::parse($visit['date']),
						'address'   => $visit['address'],
						'meetpoint' => $visit['meetpoint'],
						'required'  => isset($visit['required'])
					]));
				}
			}
		}

		if (isset($data['deleted_site_visits'])) {
			$this->siteVisits()->whereIn('id', $data['deleted_site_visits'])->delete();
		}

		$this->codes()->delete();

		if (isset($data['mof_codes'])) {
			foreach ($data['mof_codes'] as $order => $d) {
				if (!isset($d['codes'])) break;
				$inner_rule = $d['inner_rule'];
				$join_rule = $d['join_rule'];

				foreach ($d['codes'] as $code) {
					$this->codes()->save(new TenderCode([
						'code_id'    => $code,
						'code_type'  => 'mof',
						'inner_rule' => $inner_rule,
						'join_rule'  => $join_rule,
						'order'      => $order + 1
					]));
				}
			}
		}

		if (isset($data['cidb_codes'])) {
			foreach ($data['cidb_codes'] as $order => $d) {
				if (!isset($d['codes'])) break;
				$inner_rule = $d['inner_rule'];
				$join_rule = $d['join_rule'];

				foreach ($d['codes'] as $code) {
					$this->codes()->save(new TenderCode([
						'code_id'    => $code,
						'code_type'  => 'cidb',
						'inner_rule' => $inner_rule,
						'join_rule'  => $join_rule,
						'order'      => $order + 1
					]));
				}
			}
		}

		if (isset($data['cidb_grade'])) {
			$this->codes()->where('code_type', 'cidb-g')->delete();
			foreach ($data['cidb_grade'] as $grade) {
				$this->codes()->save(new TenderCode([
					'code_id'    => $grade,
					'code_type'  => 'cidb-g',
					'inner_rule' => '',
					'join_rule'  => ''
				]));
			}
		}

		if (count($uploads) > 0) {
			Upload::setRules('store');
			foreach ($data['files'] as $index => $datum) {

				$hash = Str::random(40);
				// $file = $uploads[$index]['file'];
				$file = $datum['file'];
				if (is_null($file)) continue;

				$upload = [];
				$upload['path']   = public_path() . '/uploads/' . $hash . '/';
				$upload['name']   = $file->getClientOriginalName();
				$upload['size']   = $file->getSize();
				$upload['type']   = $file->getMimeType();
				$upload['public'] = isset($datum['public']);
				$upload['label']  = $datum['name'];
				$upload['url']    = request()->root() . '/uploads/' . $hash . '/' . $upload['name'];

				$upload['uploadable_type'] = 'App\Tender';
				$upload['uploadable_id'] = $this->id;

				$file->move($upload['path'], $upload['name']);

				if ($upload['public']) {
					if ($upload['type'] == 'application/pdf') {
						if (!is_dir($upload['path'])) {
							mkdir($upload['path']);
						}

						try {
							// $watermark = new \PDFWatermark(public_path() . '/images/etender-dokumen-watermark.png');
							// $watermarker = new \PDFWatermarker($upload['path'] . $upload['name'], $upload['path'] . $upload['name'], $watermark);
							// $watermarker->setWatermarkPosition('topright');
							// $watermarker->watermarkPdf();

							$pdf_file = $upload['path'] . $upload['name'];
							$watermark_file = public_path("images/etender-dokumen-watermark.png");
							$this->setWatermark($pdf_file, $watermark_file);
						} catch (\Exception $e) {
							$message = $upload['name'] . ' tidak berjaya di label sebagai "Dokumen Meja Terkawal". (' . $e->getMessage() . ')';
							session()->flash('upload_errors', array_merge((array) session()->get('upload_errors'), array($message)));
							continue;
						}
					}
				}

				\App\Support\AttachmentStorage::pushPublicFile($upload['path'] . $upload['name']);

				$new_upload = new Upload;
				$new_upload->fill($upload);
				$new_upload->save();
			}
		}

		if (isset($data['deleted_files'])) {
			$this->files()->whereIn('id', $data['deleted_files'])->delete();
		}

		$this->district_id = request('district_id', null);
		if ($this->district_id <= 0) $this->district_id = null;

		if ($audit) TenderHistory::log($this->id, 'edit');
	}

	public function getStatusAttribute()
	{
		$statusProcessId = (int) ($this->status_process_id ?? 0);

		// If still in initial stage (Cipta Tender / Lantikan Jawatankuasa) and committees not yet completed & notified
		if ($statusProcessId <= \App\Support\TenderProcessStatus::CIPTA_TENDER && !$this->hasCompleteJawatankuasa()) {
			if ($this->hasAnyJawatankuasa()) {
				return 'Draf Pelantikan Jawatankuasa';
			}
			return 'Tiada Jawatan Kuasa';
		}

		if (!$this->hasCompleteJawatankuasa() && $statusProcessId < \App\Support\TenderProcessStatus::PELANTIKAN_JAWATANKUASA) {
			if ($this->hasAnyJawatankuasa()) {
				return 'Draf Pelantikan Jawatankuasa';
			}
			return 'Tiada Jawatan Kuasa';
		}

		if (!$this->approver_id) {
			return 'Belum Disiarkan';
		} elseif ($this->approver_id) {
			if ($this->publish_prices && $this->publish_winner) {
				return 'Selesai';
			} elseif (!$this->publish_prices) {
				return 'Belum Umum Carta Tender';
			} elseif (!$this->publish_winner) {
				return 'Belum Umum Penender Berjaya';
			} else {
				return 'Disiarkan';
			}
		}
	}

	public function hasCompleteJawatankuasa()
	{
		$requiredJenis = \App\Models\Jawatankuasa::requiredJenisForPeringkat((int) $this->tender_peringkat);
		$tableName = DB::getSchemaBuilder()->hasTable('jawatankuasas') ? 'jawatankuasas' : 'jawatankuasa';

		$jawatankuasas = DB::table($tableName)
			->where('tender_id', $this->id)
			->when($tableName === 'jawatankuasas', fn ($query) => $query->where('is_current', true))
			->whereIn('jenis_jawatankuasa', $requiredJenis)
			->whereNotNull('user_id')
			->get(['jenis_jawatankuasa', 'peranan', 'user_id', 'dihantar_pemakluman_pada']);

		foreach ($requiredJenis as $jenis) {
			$jenisRecords = $jawatankuasas->where('jenis_jawatankuasa', $jenis);

			$pengerusiCount = $jenisRecords->filter(function ($row) {
				return (string) $row->peranan === \App\Models\Jawatankuasa::PERANAN_PENGERUSI && !empty($row->user_id);
			})->count();

			$ahliCount = $jenisRecords->filter(function ($row) {
				return (string) $row->peranan === \App\Models\Jawatankuasa::PERANAN_AHLI && !empty($row->user_id);
			})->count();

			if (!\App\Models\Jawatankuasa::satisfiesRequirement($jenis, $pengerusiCount, $ahliCount)) {
				return false;
			}
		}

		// All members must have been notified (dihantar_pemakluman_pada not null)
		$hasUnnotified = $jawatankuasas->contains(function ($row) {
			return empty($row->dihantar_pemakluman_pada);
		});

		if ($hasUnnotified) {
			return false;
		}

		return true;
	}

	public function hasAnyJawatankuasa(): bool
	{
		$tableName = DB::getSchemaBuilder()->hasTable('jawatankuasas') ? 'jawatankuasas' : 'jawatankuasa';
		return DB::table($tableName)
			->where('tender_id', $this->id)
			->when($tableName === 'jawatankuasas', fn ($query) => $query->where('is_current', true))
			->whereNotNull('user_id')
			->exists();
	}

	public function getNegeriListExist()
	{

		$district_list_rule = json_decode($this->district_list_rule);

		if ($district_list_rule === []) {
			$district_list_rule = false;
		}

		if ($district_list_rule == null) {
			$district_list_rule = false;
		}
		//ended here - zayid

		$tender_open_for_state_id 		= [];
		$tender_open_for_state_desc		= [];
		$tender_open_for_district_id 	= [];
		$tender_open_for_district_desc 	= [];

		if ($district_list_rule !== false) {
			$current_vendor_state_id 	= auth()->user()->vendor->state_id ?? "0";
			$current_vendor_district_id = auth()->user()->vendor->district_id ?? "0";

			foreach ($district_list_rule as $row_rules) {
				if ($row_rules->district_id == 0 && $row_rules->state_id != 0) {
					$tender_open_for_state_id[]		= $row_rules->state_id;
					$tender_open_for_state_desc[]	= \App\Models\Ref\RefState::find($row_rules->state_id)->description ?? "";
				} elseif ($row_rules->state_id == 0 && $row_rules->district_id != 0) {
					$tender_open_for_district_id[]		= $row_rules->district_id;
					$tender_open_for_district_desc[]	= \App\Models\Vendor::$districts[$row_rules->district_id] ?? "";
				}
			}
		}

		$response = false;

		if ($district_list_rule !== false) {
			if ($this->only_selangor == 2 && count($tender_open_for_state_desc) > 0) {
				$response = true;
			} elseif ($this->only_selangor == 1 || ($this->only_selangor == 2 && count($tender_open_for_state_desc) == 0)) {
				$response = true;
			} elseif (count($tender_open_for_state_desc) > 0) {
				$response = true;
			}
		}

		return $response;
	}

	public function hasDaerahLiputanProjek(): bool
	{
		if (! $this->zon_lokasi || empty($this->lokaliti_id)) {
			return false;
		}

		return DB::table('ref_lokalitis')
			->where('id', $this->lokaliti_id)
			->whereRaw('LOWER(TRIM(name)) = ?', ['daerah terpilih'])
			->exists();
	}

	public function getDaerahLiputanProjek(): string
	{
		$districtIds = DB::table('tender_lokaliti_districts')
			->where('tender_id', $this->id)
			->orderBy('district_id')
			->pluck('district_id')
			->map(fn ($districtId) => (int) $districtId)
			->all();

		$names = array_map(fn (int $districtId) => \App\Vendor::$districts[$districtId] ?? null, $districtIds);

		return implode(', ', array_filter($names)) ?: '-';
	}

	public function getNegeriList()
	{

		$district_list_rule = json_decode($this->district_list_rule);

		if ($district_list_rule === []) {
			$district_list_rule = false;
		}

		if ($district_list_rule == null) {
			$district_list_rule = false;
		}
		//ended here - zayid

		$tender_open_for_state_id 		= [];
		$tender_open_for_state_desc		= [];
		$tender_open_for_district_id 	= [];
		$tender_open_for_district_desc 	= [];

		if ($district_list_rule !== false) {
			foreach ($district_list_rule as $row_rules) {
				if ($row_rules->district_id == 0 && $row_rules->state_id != 0) {
					$tender_open_for_state_id[]		= $row_rules->state_id;
					$tender_open_for_state_desc[]	= \App\Models\Ref\RefState::find($row_rules->state_id)->description ?? "";
				} elseif ($row_rules->state_id == 0 && $row_rules->district_id != 0) {
					$tender_open_for_district_id[]		= $row_rules->district_id;
					$tender_open_for_district_desc[]	= \App\Models\Vendor::$districts[$row_rules->district_id] ?? "";
				}
			}
		}

		$response = "";

		if ($district_list_rule !== false) {
			if ($this->only_selangor == 2 && count($tender_open_for_state_desc) > 0) {
				$response = "Selangor, " . implode(", ", $tender_open_for_state_desc);
			} elseif ($this->only_selangor == 1 || ($this->only_selangor == 2 && count($tender_open_for_state_desc) == 0)) {
				$response = "Selangor";
			} elseif (count($tender_open_for_state_desc) > 0) {
				$response = implode(", ", $tender_open_for_state_desc);
			}
		}

		return $response;
	}

	public function getDaerahListExist()
	{

		$district_list_rule = json_decode($this->district_list_rule);

		if ($district_list_rule === []) {
			$district_list_rule = false;
		}

		if ($district_list_rule == null) {
			$district_list_rule = false;
		}
		//ended here - zayid

		$tender_open_for_state_id 		= [];
		$tender_open_for_state_desc		= [];
		$tender_open_for_district_id 	= [];
		$tender_open_for_district_desc 	= [];

		if ($district_list_rule !== false) {
			foreach ($district_list_rule as $row_rules) {
				if ($row_rules->district_id == 0 && $row_rules->state_id != 0) {
					$tender_open_for_state_id[]		= $row_rules->state_id;
					$tender_open_for_state_desc[]	= \App\Models\Ref\RefState::find($row_rules->state_id)->description ?? "";
				} elseif ($row_rules->state_id == 0 && $row_rules->district_id != 0) {
					$tender_open_for_district_id[]		= $row_rules->district_id;
					$tender_open_for_district_desc[]	= \App\Models\Vendor::$districts[$row_rules->district_id] ?? "";
				}
			}
		}

		$response = false;

		if ($district_list_rule !== false && !empty($tender_open_for_district_id)) {
			$response = true;
		}

		return $response;
	}

	public function getDaerahList()
	{

		$district_list_rule = json_decode($this->district_list_rule);

		if ($district_list_rule === []) {
			$district_list_rule = false;
		}

		if ($district_list_rule == null) {
			$district_list_rule = false;
		}
		//ended here - zayid

		$tender_open_for_state_id 		= [];
		$tender_open_for_state_desc		= [];
		$tender_open_for_district_id 	= [];
		$tender_open_for_district_desc 	= [];

		if ($district_list_rule !== false) {
			foreach ($district_list_rule as $row_rules) {
				if ($row_rules->district_id == 0 && $row_rules->state_id != 0) {
					$tender_open_for_state_id[]		= $row_rules->state_id;
					$tender_open_for_state_desc[]	= \App\Models\Ref\RefState::find($row_rules->state_id)->description ?? "";
				} elseif ($row_rules->state_id == 0 && $row_rules->district_id != 0) {
					$tender_open_for_district_id[]		= $row_rules->district_id;
					$tender_open_for_district_desc[]	= \App\Models\Vendor::$districts[$row_rules->district_id] ?? "";
				}
			}
		}

		$response = "";

		if ($district_list_rule !== false) {
			$response =  implode(", ", $tender_open_for_district_desc);
		}

		return $response;
	}

	/**
	 * Dashboard
	 */

	public static function tenderCount()
	{
		return self::where('type', 'tender')
			// Temporarily commented out to fix column issue
			// ->whereNotNull('approver_id')
			->where(DB::raw('YEAR(created_at)'), date('Y'))
			->count();
	}

	public static function quotationCount()
	{
		return self::where('type', 'quotation')
			// Temporarily commented out to fix column issue
			// ->whereNotNull('approver_id')
			->where(DB::raw('YEAR(created_at)'), date('Y'))
			->count();
	}

	public function codeErrors($vendor_id)
	{
		$error = false;

		if (count($this->mof_codes) > 0) {
			if (!$this->matchCodes($vendor_id, 'mof')) {
				$error = $error || true;
			}
		}

		if (count($this->cidb_codes) > 0) {
			$error = $error || !$this->matchCidbGrade($vendor_id) || !$this->matchCidbCodesInverse($vendor_id);
		}

		return $error;
	}

	public function scopeForPublic($q)
	{
		return $q->where(function ($query) {
			$query->whereNull('invitation')->orWhere('invitation', 0);
		});
	}

	public function scopeAdvertised($q)
	{
		return $q->where('advertise_start_date', '<=', date('Y-m-d'));
	}

	public function scopePublished($q)
	{
		return $q->where(function ($query) use ($q) {
			$query->where(function ($inner) {
				$inner->whereIn('type', ['tender', 'quotation'])
					->whereHas('approver', function ($approver) {
						$approver->whereHas('roles', function ($roles) {
							$roles->whereIn('name', ['Agency Ketua Jabatan', 'Admin']);
						});
					});
			})->orWhere(function ($legacy) use ($q) {
				// Tender 2.0: approver_id = approvals.id (bukan users.id), jadi semakan
				// peranan di atas melihat pengguna yang salah. Disiar dalam 2.0 bermaksud
				// approver_id diisi — jangan sorok daripada syarikat.
				$legacy->whereIn('type', ['tender', 'quotation'])
					->whereNull($q->qualifyColumn('kaedah_dokumen_id'))
					->where($q->qualifyColumn('created_at'), '<', static::v3GoLiveAt())
					->whereNotNull($q->qualifyColumn('approver_id'))
					->where($q->qualifyColumn('approver_id'), '>', 0);
			})->orWhereNotIn('type', ['tender', 'quotation']);
		});
	}

	public function scopePublishedPrices($q)
	{
		return $q->where('publish_prices', '>', 0);
	}

	public function scopePublishedWinner($q)
	{
		return $q->where('publish_winner', '>', 0);
	}

	/**
	 * Scope to filter tenders by submission_datetime
	 * Filters tenders where submission_datetime is less than or equal to current date and time
	 * (i.e., tenders that have closed)
	 *
	 * @param \Illuminate\Database\Eloquent\Builder $q
	 * @return \Illuminate\Database\Eloquent\Builder
	 */
	public function scopeClosed($q)
	{
		return $q->where('submission_datetime', '<=', date('Y-m-d H:i:s'));
	}

	/**
	 * Scope to filter tenders that are still open
	 * Filters tenders where submission_datetime is greater than current date and time
	 *
	 * @param \Illuminate\Database\Eloquent\Builder $q
	 * @return \Illuminate\Database\Eloquent\Builder
	 */
	public function scopeOpen($q)
	{
		return $q->where('submission_datetime', '>', Carbon::now()->format('Y-m-d H:i:s'));
	}

	public function saveAudit($action = null)
	{
		$this->histories()->save(new TenderHistory([
			'action' => $action,
			'user_id' => auth()->check() ? auth()->user()->id : null,
			'changed_data' => serialize(!empty($this->audit_data) ? $this->audit_data : null)
		]));
	}


	public function kategoriPerolehan()
	{
		return $this->belongsTo(\App\Models\Ref\RefKategoriJenisPerolehan::class, 'kategori_perolehan_id');
	}

	public function kategoriPerolehanDetail()
	{
		return $this->belongsTo(\App\Models\Ref\RefTypeOfPerolehan::class, 'kategori_perolehan_detail_id');
	}

	/**
	 * Determine the Kerja Penilaian Kewangan flow classification.
	 *
	 * Returns:
	 * - 'kerja_besar': Anggaran Jabatan > RM 10,000,000 (3 Peringkat: Borang 1 - 15)
	 * - 'kerja_kecil_me': Anggaran Jabatan <= RM 10,000,000 & Kategori Detail is M&E (2 Peringkat: P1=B1, P2=B2-B8)
	 * - 'kerja_kecil_other': Anggaran Jabatan <= RM 10,000,000 & Kategori Detail is not M&E (2 Peringkat: P1=B1, P2=B2-B6)
	 * - 'sebut_harga_kerja': Kaedah Perolehan is Sebut Harga & Kategori is Kerja
	 * - 'non_kerja': Not a Kerja tender
	 */
	public function getKerjaClassification(): string
	{
		$isKerja = (int) ($this->kategori_perolehan_id ?? 0) === 3
			|| strtolower(trim($this->kategoriPerolehan->name ?? '')) === 'kerja';

		if (!$isKerja) {
			return 'non_kerja';
		}

		if ($this->isSebutHargaKaedah()) {
			return 'sebut_harga_kerja';
		}

		$anggaranJabatan = (float) ($this->anggaran_jabatan ?? $this->harga_indikatif ?? $this->price ?? 0);

		if ($anggaranJabatan > 10000000.00) {
			return 'kerja_besar';
		}

		$detailName = strtoupper(trim($this->kategoriPerolehanDetail->name ?? ''));
		$detailId = (int) ($this->kategori_perolehan_detail_id ?? 0);

		$isME = ($detailId === 15 || str_contains($detailName, 'M&E') || str_contains($detailName, 'MEKANIKAL') || str_contains($detailName, 'ELEKTRIKAL'));

		if ($isME) {
			return 'kerja_kecil_me';
		}

		return 'kerja_kecil_other';
	}

	public function isSebutHargaKerja(): bool
	{
		return $this->getKerjaClassification() === 'sebut_harga_kerja';
	}

	public function isKerjaBesar(): bool
	{
		return $this->getKerjaClassification() === 'kerja_besar';
	}

	public function isKerjaKecilMe(): bool
	{
		return $this->getKerjaClassification() === 'kerja_kecil_me';
	}

	public function isKerjaKecilOther(): bool
	{
		return $this->getKerjaClassification() === 'kerja_kecil_other';
	}

	public function isKerjaKecil(): bool
	{
		return in_array($this->getKerjaClassification(), ['kerja_kecil_me', 'kerja_kecil_other'], true);
	}

	/**
	 * Boot Method
	 */

	public static function boot()
	{
		parent::boot();

		self::created(function ($tender) {
			TenderHistory::log($tender->id, 'create');
			try {
				cache()->tags('Tender')->flush();
			} catch (\BadMethodCallException $e) {
				cache()->flush();
			}
		});

		self::updated(function ($tender) {
			// Log tender update (backup in case updateTender is not called)
			// Only log if updateTender wasn't called (we can't easily detect this, so we'll rely on updateTender's audit flag)
			try {
				cache()->tags('Tender')->flush();
			} catch (\BadMethodCallException $e) {
				cache()->flush();
			}
		});

		self::deleted(function () {
			try {
				cache()->tags('Tender')->flush();
			} catch (\BadMethodCallException $e) {
				cache()->flush();
			}
		});

		static::saving(function ($model) {
			$model->preSave();
			if ($model->tenderer?->is_gateway_locked) {
				$model->only_advertise = $model->tenderer->is_gateway_locked;
			}
		});

		static::saved(function ($model) {
			$model->postSave();
		});
		static::deleted(function ($model) {
			$model->preSave();
			$model->postDelete();
		});
	}
}
