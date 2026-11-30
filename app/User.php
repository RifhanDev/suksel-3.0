<?php

namespace App;

use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
// use Zizaco\Entrust\Traits\EntrustUserTrait;
use Spatie\Permission\Traits\HasRoles;
use \Venturecraft\Revisionable\RevisionableTrait;
use App\Traits\EntrustCompatTrait;

use App\Role;
use Carbon\Carbon;

class User extends Authenticatable
{
	use Notifiable, HasRoles, EntrustCompatTrait;
	use RevisionableTrait;

	/**
	 * $show_authorize_flag
	 * 0 => all
	 * 1 => show mine only
	 * 2 => if i'm a head of ou, show all under my ou
	 * 3 => if i'm a head of ou, show all under my ou and other entries under his ou's children
	 */
	public static $show_authorize_flag = 0;

	/**
	 * $update_authorize_flag
	 * 0 => all
	 * 1 => show mine only
	 * 2 => if i'm a head of ou, show all under my ou
	 * 3 => if i'm a head of ou, show all under my ou and other entries under his ou's children
	 */
	public static $update_authorize_flag = 0;

	/**
	 * $delete_authorize_flag
	 * 0 => all
	 * 1 => show mine only
	 * 2 => if i'm a head of ou, show all under my ou
	 * 3 => if i'm a head of ou, show all under my ou and other entries under his ou's children
	 */
	public static $delete_authorize_flag = 0;

	protected $table = 'users';

	protected $fillable = [
		'username', // used in usercontroller@create
		'email',
		'ic_number',
		'jawatan',
		'gred',
		'tel',
		'department',
		'password',
		'password_changed_at',
		'confirmation_code',
		'confirmed',
		'vendor_id',
		'organization_unit_id',
		'name',
		'approved',
		'role_applied',
		'approver_id',
		'remark'
	];

	/**
	 * Validation Rules
	 */
	public static $_rules = [
		'store' => [
			'name'      => 'required',
			'email'     => 'required|email|unique:users,email',
			'ic_number' => 'nullable|digits:12',
			'password'  => [
				'required',
				'min:8',
				'confirmed',
				'regex:/^(?=.*[!@#$%^&*(),.?\":{}|<>_])(?=.*\d)(?=.*[A-Z])(?=.*[a-z]).{8,}$/'
				// 'regex:/^(? =.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[$@$!%*?&])[A-Za-z\d$@$!%*?&]{1,}$/u'
			],
			'password_confirmation' => 'required',
		],
		'update' => [
			'email' => 'required|email|unique:users,email',
			'ic_number' => 'nullable|digits:12',
		],
		'setPassword' => [
			'password'  => [
				'required',
				'min:8',
				'confirmed',
				'regex:/^(?=.*[!@#$%^&*(),.?\":{}|<>_])(?=.*\d)(?=.*[A-Z])(?=.*[a-z]).{8,}$/'
			],
			'password_confirmation' => 'required',
		],
		'setConfirmation' => [
			'confirmed' => 'numeric|min:0|max:1',
		],
		'changePassword' => [
			'password' => [
				'required',
				'min:8',
				'confirmed',
				'regex:/^(?=.*[!@#$%^&*(),.?\":{}|<>_])(?=.*\d)(?=.*[A-Z])(?=.*[a-z]).{8,}$/'
			],
			'password_confirmation' => 'required',
		],
		'emailResetPassword' => [
			'token' => 'required',
			'password' => [
				'required',
				'min:8',
				'confirmed',
				'regex:/^(?=.*[!@#$%^&*(),.?\":{}|<>_])(?=.*\d)(?=.*[A-Z])(?=.*[a-z]).{8,}$/'
			],
			'required|min:8|confirmed|alpha_num',
			'password_confirmation' => 'required',
		],
		'storeUser' => [
			'name' => 'required',
			'email' => 'required|email|unique:users,email',
			'password' => [
				'required',
				'min:8',
				'confirmed',
				'regex:/^(?=.*[!@#$%^&*(),.?\":{}|<>_])(?=.*\d)(?=.*[A-Z])(?=.*[a-z]).{8,}$/'
			],
			'password_confirmation' => 'required',
			'organization_unit_id' => 'required'
		],
		'storeUserInvite' => [
			'name' => 'required',
			'email' => 'required|email|unique:users,email',
			'organization_unit_id' => 'required'
		],
		'storeApproval' => [
			'email'    => 'required|email|unique:users,email',
			'approved' => 'required|boolean',
		],
	];

	public static $rules = [];

	public static function setRules($name)
	{
		self::$rules = self::$_rules[$name];
	}

	/**
	 * The attributes excluded from the model's JSON form.
	 *
	 * @var array
	 */
	protected $hidden = array('password', 'remember_token');

	protected $dates = ['password_changed_at'];
	/**
	 * Override Spatie's roles relationship to use legacy role_user table
	 * instead of model_has_roles table
	 */
	public function roles()
	{
		return $this->belongsToMany(
			\App\Role::class,
			'role_user',
			'user_id',
			'role_id'
		);
	}

	public function organizationunit()
	{
		return $this->belongsTo('App\OrganizationUnit', 'organization_unit_id');
	}

	public function twoFactorAuth()
	{
		return $this->hasOne('App\TwoFactorAuth', 'user_id');
	}

	public function recoveryCodes()
	{
		return $this->hasMany('App\TwoFactorRecoveryCode', 'user_id');
	}

	/**
	 * True when any of this user's roles has been flagged as requiring 2FA
	 * on the admin management page.
	 */
	public function requiresTwoFactor(): bool
	{
		$requiredRoleIds = \App\TwoFactorRoleSetting::requiredRoleIds();

		if (empty($requiredRoleIds)) {
			return false;
		}

		return $this->roles()->whereIn('roles.id', $requiredRoleIds)->exists();
	}

	/**
	 * Enrolled AND confirmed — a pending, never-confirmed secret does not count.
	 */
	public function hasTwoFactorEnabled(): bool
	{
		$twoFactor = $this->twoFactorAuth;

		return $twoFactor && $twoFactor->isConfirmed();
	}

	public function getAuthorizedUserids($authorization_flag)
	{
		if ($authorization_flag === 0) {
			return [];
		}

		if ($authorization_flag === 1) {
			return [$this->id];
		}

		$key = implode('.', ['User', 'getAuthorizedUserids', $this->id, $authorization_flag]);
		$user = $this;
		return Cache::tags(['User', 'OrganizationUnit'])->rememberForever(
			$key,
			function () use ($authorization_flag, $user) {
				$result = [$user->id];
				if ($user->organizationunit->user_id === $user->id) {
					if ($authorization_flag == 2) {
						$result = $user->organizationunit->users->lists('id');
					}
					if ($authorization_flag == 3) {
						$result = App\User::whereIn(
							'organization_unit_id',
							$user->organizationunit->descendantsAndSelf()->get()->lists('id')
						)->pluck('id');
					}
				}
				return $result;
			}
		);
	}

	public function isAuthorized($authorization_flag, $user_id)
	{
		if ($authorization_flag == 0) {
			return true;
		}
		$users = getAuthorizedUserids($authorization_flag);
		return in_array($user_id, $users);
	}

	public function getHiddenEmailAttribute()
	{
		$emails = explode('@', $this->email);
		$domain = $emails[1];
		$name = substr($emails[0], 0, 1) . str_repeat('*', strlen($emails[0]) - 1) . substr($emails[0], -1);
		return sprintf('%s@%s', $name, $domain);
	}

	/**
	 * Scope
	 */

	public function scopeActive($query)
	{
		return $query->where('confirmed', 1);
	}

	public function scopeNotActive($query)
	{
		return $query->where(function ($subquery) {
			$subquery->where('confirmed', 0)
				->orWhereNull('approved');
		});
	}

	public function scopePendingApproval($query)
	{
		// Agency users only (not vendors):
		// 1) New registration — confirmed, waiting agency approve (approved IS NULL)
		// 2) Legacy / ARR — active but ARR empty or 0 (STOS 3.0 ARR not cleared yet)
		return $query
			->whereNull('vendor_id')
			->whereNotNull('organization_unit_id')
			->where('confirmed', 1)
			->where(function ($q) {
				$q->whereNull('approved')
					->orWhere(function ($arrPending) {
						$arrPending->where(function ($arr) {
							$arr->whereNull('arr')->orWhere('arr', 0);
						});
					});
			});
	}

	/** Months after arr_sent_at before periodic account review email and deactivation. */
	public const ARR_REVIEW_INTERVAL_MONTHS = 6;

	/** Months a password stays valid before the user must change it. */
	public const PASSWORD_VALID_MONTHS = 6;

	/** No date means an admin set the password (or the user never did); either way the user must set their own. */
	public function mustChangePassword(): bool
	{
		return is_null($this->password_changed_at)
			|| Carbon::parse($this->password_changed_at)->lte(now()->subMonths(self::PASSWORD_VALID_MONTHS));
	}

	public function scopePendingReview($query)
	{
		return $query->whereNotNull('arr')->where('arr', 0);
	}

	public function scopeReviewed($query)
	{
		return $query->where('arr', 1);
	}

	/**
	 * ACL
	 *
	 * Agency Admin may manage users in the same agency (list/create/edit/
	 * activity/password/activate-deactivate/approve). Login-as stays Admin-only.
	 */

	public static function canList()
	{
		return auth()->check()
			&& auth()->user()->ability(['Admin', 'Agency Admin'], ['User:list']);
	}

	public static function canCreate()
	{
		return auth()->check()
			&& auth()->user()->ability(['Admin', 'Agency Admin'], ['User:create']);
	}

	public function canShow()
	{
		return $this->authCanManageUser(['Admin', 'Agency Admin'], ['User:show']);
	}

	public function canUpdate()
	{
		return $this->authCanManageUser(['Admin', 'Agency Admin'], ['User:edit']);
	}

	public function canApprove()
	{
		return auth()->check()
			&& auth()->user()->ability(['Admin', 'Agency Admin'], ['User:approve']);
	}

	public function isPendingAgencyApproval(): bool
	{
		if (! is_null($this->vendor_id) || is_null($this->organization_unit_id)) {
			return false;
		}

		if ((int) $this->confirmed !== 1) {
			return false;
		}

		// New application (after email verify + password set).
		if (is_null($this->approved) && ! is_null($this->password_changed_at)) {
			return true;
		}

		// Legacy / ARR clearance — active but ARR empty or pending (0).
		if ($this->needsArrClearance()) {
			return true;
		}

		return false;
	}

	/**
	 * Active agency user whose ARR is not cleared (null = legacy 2.0, 0 = pending review).
	 */
	public function needsArrClearance(): bool
	{
		if (! is_null($this->vendor_id) || is_null($this->organization_unit_id)) {
			return false;
		}

		if ((int) $this->confirmed !== 1) {
			return false;
		}

		return $this->arr === null || (int) $this->arr === 0;
	}

	public function canBeApprovedByAuthUser(): bool
	{
		if (! auth()->check() || ! auth()->user()->canApprove()) {
			return false;
		}

		if (! $this->isPendingAgencyApproval()) {
			return false;
		}

		if (auth()->user()->hasRole('Admin')) {
			return true;
		}

		return (int) auth()->user()->organization_unit_id === (int) $this->organization_unit_id;
	}

	public function canDelete()
	{
		return false;
	}

	public function canSetPassword()
	{
		return $this->authCanManageUser(['Admin', 'Agency Admin'], ['User:set_password']);
	}

	public function canSetConfirmation()
	{
		return $this->authCanManageUser(['Admin', 'Agency Admin'], ['User:set_confirmation']);
	}

	public function canLogin()
	{
		return auth()->check()
			&& auth()->user()->ability(['Admin'], ['User:login']);
	}

	/**
	 * Admin: any user. Agency Admin: same organization_unit only.
	 * Vendor accounts belong to no organization unit, so the unit check is
	 * skipped for them (same behaviour as 2.0: role/permission only).
	 *
	 * @param  array<int, string>  $roles
	 * @param  array<int, string>  $permissions
	 */
	protected function authCanManageUser(array $roles, array $permissions): bool
	{
		if (! auth()->check() || ! auth()->user()->ability($roles, $permissions)) {
			return false;
		}

		if (auth()->user()->hasRole('Admin')) {
			return true;
		}

		if (! empty($this->vendor_id) || $this->hasRole('Vendor')) {
			return true;
		}

		return (int) auth()->user()->organization_unit_id === (int) $this->organization_unit_id;
	}

	public function vendor()
	{
		return $this->belongsTo('App\Vendor');
	}

	public function agency()
	{
		return $this->belongsTo('App\OrganizationUnit', 'organization_unit_id');
	}

	public function histories()
	{
		return $this->hasMany('App\UserHistory');
	}

	/**
	 * Other Functions
	 */

	public function status()
	{
		$statuses = [
			0 => 'Tidak Aktif',
			1 => 'Aktif'
		];
		return $statuses[$this->confirmed];
	}

	public function isEmailBlacklist()
	{
		$host = explode('@', trim($this->email));
		return count($host) == 2 && in_array($host[1], config('app.email_blacklists'));
	}

	public static function pendingReviewCount()
	{
		return self::pendingReview()
			->count();
	}

	public static function reviewedCount()
	{
		return self::reviewed()
			->count();
	}

	public static function pendingApprovalCount()
	{
		$query = self::pendingApproval();
		$auth = auth()->user();
		if ($auth && $auth->hasRole('Agency Admin') && ! $auth->hasRole('Admin')) {
			$query->where('organization_unit_id', $auth->organization_unit_id);
		}

		return $query->count();
	}

	public static function activeCount()
	{
		$query = self::where('approved', 1)
			->where('confirmed', 1)
			->whereNull('vendor_id');
		if (auth()->user()->hasRole('Agency Admin')) {
			$query->where('organization_unit_id', auth()->user()->organization_unit_id);
		}
		return $query->count();
	}

	public static function inactiveCount()
	{
		$query = self::where('approved', 1)
			->where('confirmed', 0)
			->whereNull('vendor_id');
		if (auth()->user()->hasRole('Agency Admin')) {
			$query->where('organization_unit_id', auth()->user()->organization_unit_id);
		}
		return $query->count();
	}

	public function updateUniques()
	{
		return true;
	}

	/**
	 * Decorators
	 */

	/**
	 * Boot
	 */

	public static function boot()
	{

		parent::boot();

		static::saving(function ($model) {
			$model->preSave();
		});

		static::saved(function ($model) {
			$model->postSave();
		});

		static::deleted(function ($model) {
			$model->preSave();
			$model->postDelete();
			$model->roles()->detach();
			UserHistory::log($model->id, 'delete', auth()->check() ? auth()->user()->id : null);
		});

		static::created(function ($model) {
			UserHistory::log($model->id, 'create', auth()->check() ? auth()->user()->id : null);
		});
	}
}
