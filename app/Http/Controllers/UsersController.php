<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Datatables;
use Illuminate\Support\Facades\Validator;
use Hash;
use Mail;
use App\Role;
use App\User;
use App\UserHistory;
use App\Mail\ConfirmRegistration;
use App\Mail\UserAccountInvite;
use App\Mail\UserApplicationApproved;
use App\Support\AuthSessionMarker;
use App\Support\UserRegistrationNotifier;
use Carbon\Carbon;
use Crypt;
use App\Traits\Helper;
use Illuminate\Support\Facades\Log;

class UsersController extends Controller
{
	use Helper;
	public $set_password_message            = 'Kata Laluan disimpan.';
	public $set_confirmation_message        = 'Pengguna diaktifkan.';
	public $change_password_invalid_message = 'Kata Lalauan lama tidak sah.';
	public $change_password_message         = 'Kata Lalauan berjaya ditukar.';
	public $activation_message              = 'Pengguna telah diaktifkan.';
	public $deactivation_message            = 'Pengguna telah dinyahaktifkan.';

	/**
	 * Display a listing of users
	 *
	 * @return Response
	 */
	public function index(Request $request)
	{
		if (!User::canList()) {
			return $this->_access_denied();
		}
		if ($request->ajax()) {
			$auth = auth()->user();
			$isAdmin = $auth->hasRole('Admin');
			// Resolve once — ability()/hasRole() per row was a major cost on large pages.
			$canShowUsers = $auth->ability(['Admin', 'Agency Admin'], ['User:show']);
			$canLoginAs = $auth->ability(['Admin'], ['User:login']);
			$authOuId = (int) $auth->organization_unit_id;

			// Staff users only: no vendor_id, and either no roles or at least one non-Vendor role.
			$users = User::query()
				->with([
					'roles:id,name',
					'agency:id,name',
				])
				->whereNull('users.vendor_id')
				->where(function ($query) {
					$query->whereDoesntHave('roles')
						->orWhereHas('roles', function ($q) {
							$q->where('name', '!=', 'Vendor');
						});
				});

			if (! $isAdmin) {
				$users->where('users.organization_unit_id', $authOuId);
			}

			$users->select([
				'users.id',
				'users.name',
				'users.email',
				'users.organization_unit_id',
				'users.vendor_id',
				'users.confirmed',
				'users.arr',
			]);

			return Datatables::of($users)
				->editColumn('name', function ($user) {
					return e($user->name);
				})
				->editColumn('email', function ($user) {
					return e($user->email);
				})
				->addColumn('roles_column', function ($user) {
					$names = $user->roles->pluck('name')->all();
					if ($names === []) {
						return '<span class="text-muted">—</span>';
					}

					return '<ul class="mb-0 ps-3">' . implode('', array_map(static function ($name) {
						return '<li>' . e($name) . '</li>';
					}, $names)) . '</ul>';
				})
				->filterColumn('roles_column', function ($query, $keyword) {
					$query->whereHas('roles', function ($q) use ($keyword) {
						$q->where('name', 'like', '%' . $keyword . '%');
					});
				})
				->editColumn('organization_unit_id', function ($user) {
					return $user->agency ? e($user->agency->name) : '';
				})
				->filterColumn('organization_unit_id', function ($query, $keyword) {
					$query->whereHas('agency', function ($q) use ($keyword) {
						$q->where('name', 'like', '%' . $keyword . '%');
					});
				})
				->editColumn('confirmed', function ($user) {
					return $user->status();
				})
				->editColumn('arr', function ($user) {
					if ((int) $user->arr === 1) {
						return 'Telah Disemak';
					}
					if ((int) $user->arr === 0 && $user->arr !== null) {
						return 'Belum Disemak';
					}

					return 'Tiada';
				})
				->addColumn('actions', function ($data) use ($isAdmin, $canShowUsers, $canLoginAs, $authOuId) {
					$canManage = $canShowUsers && (
						$isAdmin
						|| (! empty($data->vendor_id))
						|| ((int) $data->organization_unit_id === $authOuId)
					);

					$actions = [];
					if ($canManage) {
						$actions[] = link_to_route('users.edit', 'Kemaskini', $data->id, ['class' => 'btn btn-sm btn-warning rounded-8 px-3']);
						$actions[] = link_to_route('users.histories', 'Aktiviti Pengguna', $data->id, ['class' => 'btn btn-sm btn-info text-white rounded-8 px-3']);
					}
					if ($canLoginAs) {
						$actions[] = link_to_route('users.login', 'Login Sebagai', $data->id, ['class' => 'btn btn-sm btn-danger rounded-8 px-3']);
					}

					return '<div class="d-flex flex-wrap justify-content-center gap-2 mx-auto" style="width: 280px;">' . implode('', $actions) . '</div>';
				})
				->removeColumn('id')
				->removeColumn('vendor_id')
				->rawColumns(['roles_column', 'organization_unit_id', 'actions'])
				->make(true);
		}

		$stats = $this->usersIndexStats();

		return view('users.index', $stats);
	}

	/**
	 * Dashboard counters for /users (scoped for Agency Admin).
	 *
	 * @return array{pendingApprovalCount:int,activeCount:int,inactiveCount:int,pendingReviewCount:int,reviewedCount:int}
	 */
	protected function usersIndexStats(): array
	{
		$auth = auth()->user();
		$ouId = (int) $auth->organization_unit_id;
		$agencyScoped = $auth->hasRole('Agency Admin') && ! $auth->hasRole('Admin');

		$base = User::query()->whereNull('vendor_id');
		if ($agencyScoped) {
			$base->where('organization_unit_id', $ouId);
		}

		return [
			'pendingApprovalCount' => User::pendingApprovalCount(),
			'activeCount' => (clone $base)->where('approved', 1)->where('confirmed', 1)->count(),
			'inactiveCount' => (clone $base)->where('approved', 1)->where('confirmed', 0)->count(),
			'pendingReviewCount' => User::pendingReview()->count(),
			'reviewedCount' => User::reviewed()->count(),
		];
	}

	/**
	 * Show the form for creating a new user
	 *
	 * @return Response
	 */
	public function create(Request $request)
	{
		if ($request->ajax()) {
			return $this->_ajax_denied();
		}
		if (!User::canCreate()) {
			return $this->_access_denied();
		}

		return view('users.create');
	}

	/**
	 * Store a newly created user in storage.
	 *
	 * @return Response
	 */
	public function store(Request $request)
	{

		$data = $request->all();
		if (!User::canCreate()) {
			return $this->_access_denied();
		}

		User::setRules('storeUserInvite');

		// Non-Admins never see the Agensi field, so take their own agency before
		// validating; otherwise 'organization_unit_id' => 'required' fails with an
		// error the form has nowhere to show, and the page just reloads.
		if (!auth()->user()->hasRole('Admin')) {
			$data['organization_unit_id'] = auth()->user()->organization_unit_id;
		}

		if (isset($data['ic_number'])) {
			$digits = preg_replace('/\D+/', '', (string) $data['ic_number']);
			$data['ic_number'] = $digits === '' ? null : substr($digits, 0, 12);
		}

		// Validate the request
		$validator = Validator::make($data, User::$rules);
		if ($validator->fails()) {
			return redirect()->back()->withErrors($validator)->withInput()
				->with('danger', $validator->errors()->first());
		}

		$data['name']      = $data['name'];
		$data['username']  = $data['email'];
		$data['confirmed'] = 0;
		$data['approved']  = null;
		$data['roles']     = isset($data['roles']) ? $data['roles'] : [];

		if (isset($data['organization_unit_id']) && empty($data['organization_unit_id'])) {
			$data['organization_unit_id'] = null;
		}
		if (isset($data['gred'])) {
			$data['gred'] = trim($data['gred']);
			if ($data['gred'] === '') {
				$data['gred'] = null;
			}
		}
		if (isset($data['jawatan'])) {
			$data['jawatan'] = trim($data['jawatan']);
			if ($data['jawatan'] === '') {
				$data['jawatan'] = null;
			}
		}

		$user = new User;
		$user->fill($data);
		// Jana kod pengesahan untuk emel pengesahan
		$user->confirmation_code = md5(uniqid(mt_rand(), true));

		$user->password = Hash::make(\Illuminate\Support\Str::random(32));
		$user->password_changed_at = null;

		if (!$user->save()) {
			return $this->_validation_error($user);
		}
		$user->roles()->sync($this->filterAssignableRoleIds($data['roles']));

		try {
			Mail::to($user)->send(new UserAccountInvite($user));
			UserHistory::log($user->id, 'invite-sent', auth()->id());
		} catch (\Exception $e) {
			\Log::error('Failed to send user invite email: ' . $e->getMessage());
			return redirect('users/' . $user->id . '/edit')->with(
				'error',
				'Pengguna disimpan tetapi emel jemputan gagal dihantar. Sila hantar semula emel pengesahan.'
			);
		}

		if ($request->ajax()) {
			return response()->json($user, 201);
		}

		// dd($user);

		return redirect('users')->with('success', $this->created_message);
	}

	/**
	 * Display the specified user.
	 *
	 * @param  int $id
	 * @return Response
	 */
	public function show($id)
	{
		$currentUser = User::findOrFail($id);
		if (!$currentUser->canShow()) {
			return $this->_access_denied();
		}
		if ($request->ajax()) {
			return $currentUser;
		}

		return view('users.show', compact('currentUser'));
	}

	/**
	 * Show the form for editing the specified user.
	 *
	 * @param  int $id
	 * @return Response
	 */
	public function edit(Request $request, $id)
	{
		$currentUser = User::find($id);
		if ($request->ajax()) {
			return $this->_ajax_denied();
		}
		if (!$currentUser->canUpdate()) {
			return $this->_access_denied();
		}

		return view('users.edit', compact('currentUser'));
	}

	/**
	 * Update the specified user in storage.
	 *
	 * @param  int $id
	 * @return Response
	 */
	public function update(Request $request, $id)
	{

		$email = User::where('id', '!=', $id)->where('email', $request->email)->first();

		if ($email) {
			return redirect('users')->with('error', $this->update_error_message);
		} else {

			$user = User::findOrFail($id);
			$data = $request->all();

			if (isset($data['ic_number'])) {
				$digits = preg_replace('/\D+/', '', (string) $data['ic_number']);
				$data['ic_number'] = $digits === '' ? null : substr($digits, 0, 12);
			}

			$validator = Validator::make($data, [
				'email' => 'required|email|unique:users,email,' . $id,
				'ic_number' => 'nullable|digits:12',
			], [
				'ic_number.digits' => 'Nombor Kad Pengenalan mestilah 12 digit.',
			]);
			if ($validator->fails()) {
				return redirect()->back()->withErrors($validator)->withInput();
			}

			if (!auth()->user()->hasRole('Admin')) {
				$data['organization_unit_id'] = auth()->user()->organization_unit_id;
			}
			if (isset($data['organization_unit_id']) && empty($data['organization_unit_id'])) {
				$data['organization_unit_id'] = null;
			}
			if (isset($data['gred'])) {
				$data['gred'] = trim($data['gred']);
				if ($data['gred'] === '') {
					$data['gred'] = null;
				}
			}
			if (isset($data['jawatan'])) {
				$data['jawatan'] = trim($data['jawatan']);
				if ($data['jawatan'] === '') {
					$data['jawatan'] = null;
				}
			}

			if (!$user->canUpdate()) {
				return $this->_access_denied();
			}
			$user->fill($data);
			$user->save();
			$data['roles'] = $this->filterAssignableRoleIds($data['roles'] ?? []);
			$user->roles()->sync($data['roles']);
			if ($request->ajax()) {
				return $user;
			}
			session()->forget('_old_input');
			UserHistory::log($user->id, 'edit');

			return redirect('users')->with('success', $this->updated_message);
		}
	}

	/**
	 * Remove the specified user from storage.
	 *
	 * @param  int $id
	 * @return Response
	 */
	public function destroy(Request $request, $id)
	{
		$user = User::findOrFail($id);

		if (!$user->canDelete()) {
			return $this->_access_denied();
		}
		if (!$user->delete()) {
			return $this->_delete_error();
		}
		if ($request->ajax()) {
			return response()->json($this->deleted_message);
		}

		return redirect('users')->with('success', $this->deleted_message);
	}

	public function getSetPassword(Request $request, $id)
	{
		$currentUser = User::findOrFail($id);
		if ($request->ajax()) {
			return $this->_ajax_denied();
		}
		if (!$currentUser->canSetPassword()) {
			return $this->_access_denied();
		}

		return view('users.set-password', compact('currentUser'));
	}

	public function putSetPassword(Request $request, $id)
	{
		$user = User::findOrFail($id);
		$data = $request->all();
		if (!$user->canSetPassword()) {
			return $this->_ajax_denied();
		}

		$validator = Validator::make($request->all(), User::$_rules['changePassword']);

		if ($validator->fails()) {
			$error_msg = trans('auth.alerts.wrong_password_reset');
			return redirect()->back()->withErrors($validator)->withInput()->with('danger', 'Pengesahan kata laluan gagal');
		} else {

			$user->password = Hash::make($request->password);
			// Set by an admin, so the user must replace it with their own at next login.
			$user->password_changed_at = null;
			$user->save();

			if ($user->hasRole('Vendor')) {
				$redirect = redirect('vendors/' . $user->vendor_id);
			} else {
				$redirect = redirect('users/' . $user->id . '/edit');
			}

			UserHistory::log($user->id, 'password-update', auth()->user()->id);

			return $redirect->with('success', $this->set_password_message);
		}
	}

	/**
	 * Send reset password email to user (for Admin/Agency Admin)
	 */
	public function sendResetPasswordEmail($id)
	{
		$user = User::findOrFail($id);

		// Check if current user has permission (Admin or Agency Admin)
		if (!auth()->user()->hasRole('Admin') && !auth()->user()->hasRole('Agency Admin')) {
			return $this->_access_denied();
		}

		// Agency Admin can only send to users in their organization
		if (auth()->user()->hasRole('Agency Admin') && !auth()->user()->hasRole('Admin')) {
			if ($user->organization_unit_id != auth()->user()->organization_unit_id) {
				return $this->_access_denied();
			}
		}

		try {
			Mail::to($user)->send(new \App\Mail\ForgotPassword($user));
			UserHistory::log($user->id, 'password-reset-sent', auth()->user()->id);

			if ($user->hasRole('Vendor')) {
				$redirect = redirect('vendors/' . $user->vendor_id);
			} else {
				$redirect = redirect('users/' . $user->id . '/edit');
			}

			return $redirect->with('success', 'Emel reset kata laluan telah dihantar kepada pengguna.');
		} catch (\Exception $e) {
			\Log::error('Failed to send password reset email: ' . $e->getMessage());
			return redirect()->back()->with('error', 'Gagal menghantar emel reset kata laluan. Sila cuba lagi.');
		}
	}

	public function putSetConfirmation(Request $request, $id = null)
	{
		$user = User::findOrFail($id);
		$data = $request->all();
		if (!$user->canSetConfirmation()) {
			return $this->_access_denied();
		}
		User::setRules('setConfirmation');
		if (!$user->update($data)) {
			return $this->_validation_error($user);
		}
		UserHistory::log($user->id, $user->confirmed ? 'activate' : 'deactivate', auth()->user()->id);
		if ($request->ajax()) {
			return response()->json($user->confirmed ? $this->activation_message : $this->deactivation_message);
		}
		$redirect = redirect('users/' . $user->id . '/edit');

		if ($user->confirmed) {
			return $redirect->with('success', $this->activation_message);
		} else {
			return $redirect->with('error', $this->deactivation_message);
		}
	}

	public function allEmails()
	{
		return User::whereNotNull('vendor_id')->pluck('email');
	}

	public function doLogin(Request $request, $id = null)
	{

		$third_party_id = auth()->user()->id;
		session()->put('original_user_id', $third_party_id);

		// dd(session('original_user_id'));
		if (isset($id)) {
			$user              = User::find($id);
			$not_found_message = 'Pengguna yang tidak wujud.';
		} else {
			$email = $request->email;
			if (!$email) {
				return redirect('users')->with('error', 'Sila masukkan alamat emel.');
			}
			$user              = User::where('email', $email)->first();
			$not_found_message = "Pengguna dengan alamat emel {$email} tidak dijumpai.";
		}

		if (!$user) {
			return redirect('users')->with('error', $not_found_message);
		}

		if ($user->email == auth()->user()->email) {
			return redirect('users')->with('error', "Anda sudah mendaftar masuk.");
		}

		auth()->login($user);
		AuthSessionMarker::mark();

		if ($user->hasRole('Vendor') && $user->vendor) {
			// $redirect = redirect('dashboard');

			if (!$user->vendor->completed)
				return redirect('register/company');
			elseif (!$user->vendor->registration_paid)
				return redirect('register/payment');
			else
				return redirect('dashboard');
		} elseif ($user->ability(['Admin', 'Registration Assessor', 'Admin UPEN'], [])) {
			$redirect = redirect('vendors');
		} else {
			$redirect = redirect('agency/' . $user->organization_unit_id);
		}

		UserHistory::log($user->id, 'sign-in', $third_party_id);

		return $redirect->with('notice', "Anda sudah mendaftar masuk sebagai {$user->email}.");
	}

	public function histories(Request $request, $id)
	{
		$view_user = User::findOrFail($id);

		if (! User::canList() || ! $view_user->canShow()) {
			return $this->_access_denied();
		}

		if ($request->ajax()) {

			$histories = UserHistory::with('third_party')
				->whereUserId($id)
				->where('created_at', '!=', '0000-00-00 00:00:00')
				->orderBy('created_at', 'desc');

			$histories = $histories->select([
				'user_histories.id',
				'user_histories.created_at',
				'user_histories.action',
				'user_histories.3p_id',
			]);

			return Datatables::of($histories)
				->editColumn('action', function ($history) {
					return UserHistory::$types[$history->action];
				})
				->editColumn('created_at', function ($history) {
					return \Carbon\Carbon::parse($history->created_at)->format('d/m/Y H:i:s');
				})
				->editColumn('3p_id', function ($history) {
					return $history->third_party ? $history->third_party->name : '<span class ="glyphicon glyphicon-remove"></span>';
				})
				->removeColumn('id')
				->rawColumns(['created_at', 'action', '3p_id'])
				->make();
		}

		return view('users.histories', compact('view_user'));
	}

	public function resendConfirmation($id)
	{
		$user = User::findOrFail($id);

		if ($user->hasRole('Vendor') && $user->confirmed) {
			return $this->_access_denied();
		}

		if (!$user->hasRole('Vendor') && !is_null($user->approved)) {
			return $this->_access_denied();
		}

		// yg ni mmg dh comment dri asal
		// Mail::send(config('confide::email_account_confirmation'), ['user' => $user],
		// function ($message) use ($user) {
		// 	$message->to(trim($user->email))
		// 	->subject(trans('auth.email.account_confirmation.subject'));
		// });

		if ($user->hasRole('Vendor')) {
			Mail::to($user)->send(new ConfirmRegistration($user));
		} else {
			Mail::to($user)->send(new UserAccountInvite($user));
		}

		if ($user->hasRole('Vendor')) {
			$redirect = redirect('vendors/' . $user->vendor_id);
		} else {
			$redirect = redirect('users/' . $user->id . '/edit');
		}

		UserHistory::log($user->id, 'resend-confirmation', auth()->user()->id);

		return $redirect->with('notice', "Emel pengesahan telah dihantar semula.");
	}

	public function pendingApproval(Request $request)
	{
		if (!auth()->user()->canApprove()) {
			return $this->_access_denied();
		}

		if ($request->ajax()) {
			$auth = auth()->user();
			$isAdmin = $auth->hasRole('Admin');

			$users = User::with(['agency:id,name'])->pendingApproval();

			if (! $isAdmin) {
				$users->where('users.organization_unit_id', $auth->organization_unit_id);
			}

			$users->select([
				'users.id',
				'users.name',
				'users.email',
				'users.organization_unit_id',
				'users.vendor_id',
				'users.confirmed',
				'users.approved',
				'users.arr',
				'users.password_changed_at',
			]);

			return Datatables::of($users)
				->editColumn('name', function ($user) {
					return e($user->name);
				})
				->editColumn('email', function ($user) {
					return e($user->email);
				})
				->editColumn('organization_unit_id', function ($user) {
					return $user->agency ? e($user->agency->name) : '';
				})
				->filterColumn('organization_unit_id', function ($query, $keyword) {
					$query->whereHas('agency', function ($q) use ($keyword) {
						$q->where('name', 'like', '%' . $keyword . '%');
					});
				})
				->editColumn('confirmed', function ($user) {
					$label = $user->status();
					if ($user->needsArrClearance() && ! is_null($user->approved)) {
						$label .= ' · ARR belum disahkan';
					} elseif (is_null($user->approved)) {
						$label .= ' · Menunggu kelulusan';
					}

					return e($label);
				})
				->addColumn('actions', function ($data) {
					if (! $data->canBeApprovedByAuthUser()) {
						return '';
					}

					return '<div class="d-flex gap-2 flex-wrap">'
						. link_to_route('users.approval', 'Sahkan', $data->id, ['class' => 'btn btn-sm btn-primary rounded-8 px-3'])
						. '</div>';
				})
				->removeColumn('id')
				->removeColumn('vendor_id')
				->removeColumn('approved')
				->removeColumn('arr')
				->removeColumn('password_changed_at')
				->rawColumns(['actions'])
				->make(true);
		}

		return view('users.pending-approval');
	}

	public function approval(Request $request, $id)
	{
		$currentUser = User::findOrFail($id);

		if ($request->ajax()) {
			return $this->_ajax_denied();
		}
		if (! $currentUser->canBeApprovedByAuthUser()) {
			return $this->_access_denied();
		}

		$predefinedRemarks = [];
		if (\Illuminate\Support\Facades\Schema::hasTable('predefined_remarks')) {
			$predefinedRemarks = \App\PredefinedRemark::query()
				->orderBy('id')
				->pluck('remark', 'remark')
				->toArray();
		}

		$arrClearanceOnly = ! is_null($currentUser->approved) && $currentUser->needsArrClearance();

		return view('users.approval', compact('currentUser', 'predefinedRemarks', 'arrClearanceOnly'));
	}

	public function storeApproval(Request $request, $id)
	{
		$user = User::findOrFail($id);
		$data = $request->all();

		if (! $user->canBeApprovedByAuthUser()) {
			return $this->_access_denied();
		}

		$arrClearanceOnly = ! is_null($user->approved) && $user->needsArrClearance();

		if (!auth()->user()->hasRole('Admin')) {
			$data['organization_unit_id'] = auth()->user()->organization_unit_id;
		}

		if (isset($data['organization_unit_id']) && empty($data['organization_unit_id'])) {
			$data['organization_unit_id'] = null;
		}

		$approved = (string) ($data['approved'] ?? '');
		$data['remark'] = $approved === '1'
			? ($data['remark_txt'] ?? '')
			: ($data['remark_dropdown'] ?? '');
		$data['approver_id'] = auth()->id();

		// Keep legacy approved=1 if this is ARR clearance reject (deactivate only).
		if ($arrClearanceOnly && $approved !== '1') {
			$data['approved'] = $user->approved;
		}

		User::setRules('storeApproval');
		$user->fill($data);

		if (!$user->updateUniques()) {
			return $this->_validation_error($user);
		}

		$data['roles'] = $this->filterAssignableRoleIds($data['roles'] ?? []);

		if ($request->ajax()) {
			return $user;
		}

		if ($approved === '1') {
			$this->applyAgencyUserApprovalActivation($user);
			$user->roles()->sync($data['roles']);
			if (! $arrClearanceOnly) {
				$this->sendApplicationApprovedEmail($user);
			}
			UserHistory::log($user->id, $arrClearanceOnly ? 'arr-clearance' : 'approval');
			$message = $arrClearanceOnly
				? 'ARR pengguna telah disahkan.'
				: $this->updated_message;
		} elseif ($arrClearanceOnly) {
			// Legacy account: reject = deactivate, never delete.
			$user->confirmed = 0;
			$user->remark = $data['remark'] !== '' ? $data['remark'] : $user->remark;
			$user->save();
			$user->roles()->sync($data['roles']);

			$to = trim($user->email);
			$subject = 'Status Permohonan Akaun Agensi';
			$this->sendMail('html', $to, $subject, '', 'users.emails.application-rejected', ['user' => $user]);

			UserHistory::log($user->id, 'arr-clearance-rejected');
			$message = 'Permohonan ARR ditolak. Akaun telah dinyahaktifkan (tidak dipadam).';
		} else {
			$user->save();
			$user->roles()->sync($data['roles']);

			$to = trim($user->email);
			$subject = 'Status Permohonan Akaun Agensi';
			$this->sendMail('html', $to, $subject, '', 'users.emails.application-rejected', ['user' => $user]);

			$user->delete();
			UserHistory::log($user->id, 'approval');
			$message = $this->updated_message;
		}

		session()->remove('_old_input');

		return redirect('users/pending-approval')->with('success', $message);
	}

	public function approveUser(Request $request, $id)
	{
		$user = User::findOrFail($id);

		if (! $user->canBeApprovedByAuthUser()) {
			return $this->_access_denied();
		}

		$user->approved = 1;
		$user->remark = trim((string) $request->input('remark', ''));
		if ($user->remark === '') {
			$user->remark = 'Diluluskan oleh '.auth()->user()->name;
		}

		$this->applyAgencyUserApprovalActivation($user);
		$this->sendApplicationApprovedEmail($user);

		UserHistory::log($user->id, 'approval', auth()->id());

		return redirect('users')->with('success', 'Pengguna telah disahkan dan akaun diaktifkan.');
	}

	protected function applyAgencyUserApprovalActivation(User $user): void
	{
		$user->approver_id = auth()->id();
		$user->arr_sent_at = Carbon::now();
		$user->arr = 1;
		$user->confirmed = 1;
		$user->save();
	}

	protected function sendApplicationApprovedEmail(User $user): void
	{
		try {
			Mail::to(trim($user->email))->send(new UserApplicationApproved($user));
		} catch (\Throwable $e) {
			Log::error('[UsersController] Failed to send application approved email.', [
				'user_id' => $user->id,
				'error' => $e->getMessage(),
			]);
		}
	}

	public function accountReview($id)
	{

		// echo 'id url - ' . $id . '<br>'	;
		// echo 'id url - ' . Crypt::decrypt($id) . '<br>'	;
		// //echo 'id auth - ' . auth()->id();
		// return;

		try {
			$user = User::find(Crypt::decrypt($id));
			if ($user) {
				$user->arr = 1;
				$user->confirmed = 1; // aktif semula selepas semakan ARR; jika melebihi 6 bulan tanpa semakan, akaun akan disekat
				$user->save();
				return redirect()->to('/')->with('success', 'Akaun telah disemak dan anda boleh log masuk semula pada sistem.');
			} else {
				return redirect()->to('/')->with('error', 'Akaun tidak padan untuk dikemaskini.');
			}
		} catch (exception $e) {
			return redirect()->to('/')->with('error', 'Akaun tidak padan untuk dikemaskini.');
		}

		// if ($id == auth()->id()) {
		// 	$user      = User::find(auth()->id());
		// 	$user->arr = 1;
		// 	$user->save();

		// 	return redirect()->to('/')->with('notice', 'Akaun telah berjaya dikemaskini.');
		// 	} else {
		// 		return redirect()->to('/')->with('error', 'Akaun tidak padan untuk dikemaskini.');
		// }
	}


	// public function __construct()
	// {
	//     parent::__construct();
	//     View::share('controller', 'UsersController');
	// }

	public function sendArr()
	{
		$today = Carbon::today();
		$arrMonths = User::ARR_REVIEW_INTERVAL_MONTHS;
		$users = User::active()
			->where(function ($query) use ($today, $arrMonths) {
				$query->whereNull('arr_sent_at')
					->orWhere('arr_sent_at', '<', $today->copy()->subMonths($arrMonths));
			})
			->whereNotNull('organization_unit_id')
			->whereNotIn('email', ['anonymous', 'tenderadmin@selangor.gov.my'])
			//->where('email', 'hafiz@selangor.gov.my') // nak test single email user terlibat
			->get();

		foreach ($users as $user) {
			// Mail::send('users.emails.account-review-request', ['emailUser' => $user], function ($message) use ($user) {
			//     $message->to($user->email);
			//     $message->subject('Permintaan Semakan Akaun Oleh Sistem Tender');
			// });

			$to			= trim($user->email);
			$subject 	= 'Permintaan Semakan Akaun Oleh Sistem Tender';
			$send_status = $this->sendMail("html", $to, $subject, "", "users.emails.account-review-request", ['emailUser' => $user]);

			$user->arr_sent_at = Carbon::now();
			$user->arr = 0;
			$user->confirmed = 0;
			$user->save();
		}

		echo '... Dah update SendARR selesai';
	}

	public function getUserByAgencies(Request $request)
	{
		$search = $request->search;
		$org_id = $request->id;

		if ($search == '') {
			$users = User::orderby('name', 'asc')->select('id', 'name')->where('organization_unit_id', $org_id)->get();
		} else {
			$users = User::orderby('name', 'asc')->select('id', 'name')->where('name', 'like', '%' . $search . '%')->where('organization_unit_id', $org_id)->get();
		}

		$response = array();
		$response[] = array(
			"id" => '',
			"text" => '-- Pilih Pegawai --'
		);
		foreach ($users as $user) {
			$response[] = array(
				"id" => $user->id,
				"text" => $user->name
			);
		}
		return response()->json($response);
	}

	public function getUserById(Request $request)
	{
		$id = $request->id;

		$users = User::orderby('name', 'asc')->select('tel', 'department', 'email')->where('id', $id)->get();

		$response = array();
		foreach ($users as $user) {
			$response[] = array(
				"tel" => $user->tel,
				"department" => $user->department,
				"email" => $user->email,
			);
		}
		return response()->json($response);
	}

	/**
	 * Agency Admin may only assign roles exposed by Role::availableRoles().
	 *
	 * @param  array<int, mixed>  $roleIds
	 * @return array<int, int>
	 */
	protected function filterAssignableRoleIds(array $roleIds): array
	{
		$roleIds = array_values(array_filter(array_map('intval', $roleIds)));

		if (auth()->user()->hasRole('Admin')) {
			return $roleIds;
		}

		$allowedIds = Role::availableRoles()->pluck('id')->map(fn ($id) => (int) $id)->all();

		return array_values(array_intersect($roleIds, $allowedIds));
	}
}
