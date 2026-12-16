<?php

namespace App\Http\Controllers;

use App\Gateway;
use App\Mail\ConfirmRegistration;
use App\Models\Ref\RefState;
use App\Models\Ref\RefOrganizationType;
use App\Role;
use App\Traits\Helper;
use App\Transaction;
use App\User;
use App\Vendor;
use Carbon\Carbon;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Mail;


class RegistrationController extends Controller
{
    use Helper;
    public function register()
    {
        return view('registration.register');
    }

    public function storeRegister(Request $request)
    {
        $email = trim((string) $request->email);
        $companyNo = trim((string) $request->company_no);

        $validator = Validator::make($request->all(), User::$_rules['changePassword']);

        if ($validator->fails()) {
            $error_msg = trans('auth.alerts.wrong_password_reset');

            return redirect('register')->withErrors($validator)->withInput()->with('error', $error_msg);
        }

        $validation = Validator::make(['email' => $email], [
            'email' => 'required|email',
        ]);

        if ($validation->fails()) {
            return redirect('register')->withErrors($validation)->withInput()->with('error', $validation->errors()->first('email'));
        }

        $existingUser = User::query()
            ->where('email', $email)
            ->orWhere('username', $email)
            ->first();
        $canResume = $this->unfinishedCompanyRegistration($existingUser);

        if (! $canResume) {
            $unique = Validator::make(['email' => $email], [
                'email' => 'unique:users,email',
            ]);

            if ($unique->fails()) {
                return redirect('register')
                    ->withErrors($unique)
                    ->withInput()
                    ->with('error', trans('auth.alerts.duplicated_credentials'));
            }
        }

        $exceptVendorId = ($canResume && $existingUser->vendor_id) ? (int) $existingUser->vendor_id : null;

        if ($this->companyRegistrationTaken($companyNo, $exceptVendorId)) {
            return redirect('register')->withInput()->with('error', 'No Syarikat "' . $companyNo . '" telah didaftarkan.');
        }

        try {
            $user = DB::transaction(function () use ($request, $existingUser, $canResume, $email, $companyNo) {
                $user = $canResume ? $existingUser : new User;
                $user->name = $request->name;
                $user->email = $email;
                $user->username = $email;
                $user->password = Hash::make($request->password);
                $user->password_changed_at = now();
                $user->confirmation_code = md5(uniqid((string) mt_rand(), true));
                $user->confirmed = 0;
                User::$rules = [];
                $user->save();

                $vendor = $user->vendor ?: new Vendor;
                $vendor->registration = $companyNo;
                $vendor->name = $request->company_name;
                $vendor->organization_unit_id = config('app.global_cart_ou');
                $vendor->officer_name = $request->name;
                $vendor->officer_email = $email;
                $vendor->officer_designation = $vendor->officer_designation ?: '';
                $vendor->officer_tel = $vendor->officer_tel ?: '';
                $vendor->save();

                $user->vendor()->associate($vendor);
                $user->save();

                $role = Role::where('name', 'Vendor')->first();
                if (! $role) {
                    throw new \RuntimeException('Peranan Vendor tidak dijumpai.');
                }
                $user->roles()->sync([$role->id]);

                return $user;
            });
        } catch (\Throwable $e) {
            Log::error('Company registration failed', [
                'email' => $email,
                'company_no' => $companyNo,
                'error' => $e->getMessage(),
            ]);

            return redirect('register')
                ->withInput($request->except('password'))
                ->with('error', 'Pendaftaran tidak berjaya. Sila cuba sekali lagi. Jika masalah berterusan, hubungi pentadbir sistem.');
        }

        $notice = $this->sendRegistrationConfirmation($user);

        return redirect('/')->with('notice', $notice);
    }

    public function company()
    {
        $user = auth()->user();
        if (!$user || !$user->vendor) {
            return $this->_access_denied();
        }

        $vendor = $user->vendor;
        if ($vendor->completed && is_null($vendor->approval_1_id)) {
            return redirect('dashboard')->with('notice', 'Maklumat syarikat anda dalam proses pengesahan.');
        }

        if (!is_null($vendor->approval_1_id) && !$vendor->registration_paid) {
            return redirect('register/payment');
        }

        if (!is_null($vendor->approval_1_id) && $vendor->registration_paid) {
            return redirect('dashboard')->with('error', 'Proses pendaftaran vendor telah selesai.');
        }

        $RefOrganizationType = RefOrganizationType::all();

        $validateFiles = true;
        $country_states = RefState::where('display_status', 1)->get();
        $disable_create_flaq = 3; // Allow editing Alamat, Daerah, Negeri Field for first time registration

        return view('registration.company', compact('vendor', 'validateFiles', 'country_states', 'disable_create_flaq', 'RefOrganizationType'));
    }

    public function storeCompany(Request $request)
    {


        $validator = Validator::make($request->all(), [
            'ssm_expiry'      => Vendor::ssmExpiryValidationRules(
                $request->input('organization_type') ?: auth()->user()?->vendor?->organization_type
            ),
            'mof'             => ['nullable', 'mimes:pdf', 'max:20480'],
            'cidb'            => ['nullable', 'mimes:pdf', 'max:20480'],
            'ssm'             => ['nullable', 'mimes:pdf', 'max:20480'],
            'mof_bumiputera'  => ['nullable', 'mimes:pdf', 'max:20480'],
            'cidb_bumiputera' => ['nullable', 'mimes:pdf', 'max:20480'],
        ]);

        if ($validator->fails())
            return redirect()->back()
                ->withErrors($validator, 'pdf_upload')
                ->with('danger', 'Sila semak Tarikh Tamat Sijil SSM dan fail yang dimuat naik.');

        $user = auth()->user();
        if (!$user || !$user->vendor) {
            return $this->_access_denied();
        }

        $vendor = $user->vendor;

        if ($vendor->completed && is_null($vendor->approval_1_id)) {
            return redirect('dashboard')->with('notice', 'Maklumat syarikat anda dalam proses pengesahan.');
        }

        if (!is_null($vendor->approval_1_id) && !$vendor->registration_paid) {
            return redirect('payment_registration');
        }

        if (!is_null($vendor->approval_1_id) && $vendor->registration_paid) {
            return redirect('dashboard')->with('error', 'Proses pendaftaran vendor telah selesai.');
        }

        Vendor::setRules('update');
        $data = $request->all();
        $data['paidup_capital'] = str_replace(',', '', $data['paidup_capital']);
        $data['authorized_capital'] = str_replace(',', '', $data['authorized_capital']);

        $validate_mof = Validator::make($data, Vendor::$_rules['mof']);
        $validate_cidb = Validator::make($data, Vendor::$_rules['cidb']);

        if ($validate_mof->fails() && $validate_cidb->fails()) {
            return redirect()->back()->withInput()->with('danger', 'Sila pastikan anda telah mengisi salah satu maklumat MOF atau CIDB dengan lengkap.');
        }

        if (!$vendor->canUpdate()) {
            return $this->_access_denied();
        }

        $mofCodes = $request->input('mof_codes', []);
        $mofDetailsComplete = $request->filled('mof_start_date')
            && $request->filled('mof_end_date')
            && $request->filled('mof_ref_no')
            && !empty($mofCodes);
        $cidbDetailsComplete = $request->filled('cidb_start_date')
            && $request->filled('cidb_end_date')
            && $request->filled('cidb_ref_no');

        if ($mofDetailsComplete && !$request->hasFile('mof') && !$vendor->hasFile('mof')) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['mof' => 'Sijil MOF perlu dimuat naik untuk tujuan pengesahan.'])
                ->with('danger', 'Sila muat naik Sijil MOF yang diperlukan.');
        }

        if ($cidbDetailsComplete && !$request->hasFile('cidb') && !$vendor->hasFile('cidb')) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['cidb' => 'Sijil CIDB perlu dimuat naik untuk tujuan pengesahan.'])
                ->with('danger', 'Sila muat naik Sijil CIDB yang diperlukan.');
        }

        if (!$vendor->completed) {
            $vendor->completed = true;
        }

        $vendor->rejection_reason = '';

        $data['submission_date'] = date('Y-m-d');

        $data['ssm_expiry'] = Vendor::normalizeSsmExpiry($data['ssm_expiry'] ?? null);

        if (!$vendor->update($data)) {
            return $this->_validation_error($vendor);
        }

        return redirect('vendor')->with('success', 'Maklumat syarikat anda telah dikemaskini. Anda akan dimaklumkan sekiranya pendaftaran anda diluluskan atau ditolak.');
    }

    public function payment()
    {
        $user = auth()->user();
        if (!$user || !$user->vendor) {
            return $this->_access_denied();
        }

        $vendor = $user->vendor;
        if ($vendor->completed && is_null($vendor->approval_1_id)) {
            return redirect('register/company');
        }

        if (!is_null($vendor->approval_1_id) && $vendor->registration_paid) {
            return redirect('dashboard')->with('error', 'Proses pendaftaran vendor telah selesai.');
        }

        $fpx = Gateway::whereType('fpx')->whereDefault(1)->whereActive(1)->first();
        $ebpg = config('services.ebpg.enabled') ? Gateway::whereType('ebpg')->whereDefault(1)->whereActive(1)->first() : null;

        return view('registration.payment', compact('fpx', 'ebpg'));
    }

    public function storePayment(Request $request)
    {
        $user   = auth()->user();
        $vendor = $user->vendor;

        // DEV BYPASS: Skip payment gateway by creating a successful subscription.
        // NOTE: Vendor::$registration_paid and $expiry_date are computed accessors
        // backed by the subscriptions table (registration_paid = subscriptions > 0),
        // so updating those columns directly is a no-op. We must create a real
        // subscription — mirroring the live gateway callback — for the account to
        // count as paid and pass the registration gate.
        if ($request->method === 'bypass' && config('app.env') !== 'production') {
            if ($vendor->subscriptions()->count() === 0) {
                $cached_data = [
                    'start_date' => date('Y-m-d'),
                    'end_date'   => date('Y-m-d', strtotime('+1 year')),
                ];

                $transaction = $vendor->transactions()->save(new Transaction([
                    'type'                 => 'subscription',
                    'method'               => 'bypass',
                    'status'               => 'success',
                    'user_id'              => $user->id,
                    'organization_unit_id' => config('app.global_cart_ou'),
                    'amount'               => 0,
                    'ip'                   => request()->ip(),
                    'cached_data'          => serialize($cached_data),
                ]));

                $transaction->generateSubscription();
            }

            return redirect('dashboard')->with('success', 'Pembayaran berjaya (dev bypass). Akaun anda kini aktif.');
        }

        $validMethods = ['fpx-1', 'fpx-2'];
        if (config('services.ebpg.enabled')) $validMethods[] = 'ebpg';
        if (!in_array($request->method, $validMethods)) {
            return redirect()->back()->with('error', 'Sila pilih saluran pembayaran yang sah.');
        }

        $cached_data = [
            'start_date' => date('Y-m-d'),
            'end_date'   => date('Y-m-d', strtotime('+1 year'))
        ];

        $method = $request->method;
        if (in_array($request->method, ['fpx-1', 'fpx-2'])) {
            $method = 'fpx';
        }

        $gateway = Gateway::whereType($method)->whereDefault(1)->whereActive(1)->first();
        if (! $gateway || ! $gateway->isReady()) {
            return redirect()->back()->with('error', 'Pembayaran dalam talian belum tersedia buat masa ini. Sila cuba lagi kemudian.');
        }
        $transaction = $vendor->transactions()->save(new Transaction([
            'type' => 'subscription',
            'method' => $method,
            'status' => 'pending',
            'user_id' => $user->id,
            'organization_unit_id' => isset($gateway) ? $gateway->organization_unit_id : Config::get('app.global_cart_ou'),
            'amount' => config('app.vendor_registration_fee', 0.10),
            'ip' => request()->ip(),
            'gateway_id' => isset($gateway) ? $gateway->id : null,
            'cached_data' => serialize($cached_data)
        ]));

        session()->put('txn_id', $transaction->id);
        session()->put('txn_type', 'registration');
        if (in_array($request->method, ['fpx-1', 'fpx-2'])) {
            session()->put('fpx_type', $request->method);
        }
        if ($method == 'fpx' && $gateway->version == '7.0') {
            $redirect = redirect('payment/' . $method . '/bank-list');
        } else {
            $redirect = redirect('payment/' . $method . '/connect');
        }
        return $redirect;
    }

    public function callbackPayment($transaction_id)
    {

        // $transaction = Transaction::findOrFail(Session::get('txn_id', $request->transaction_id));
        $transaction = Transaction::findOrFail($transaction_id);
        $vendor = $transaction->vendor;
        $subscription = $transaction->subscription;

        if ($transaction->user_id != auth()->user()->id) {
            return $this->_access_denied();
        }

        session()->forget('txn_id');
        session()->forget('txn_type');
        return view('registration.callback_payment', compact('transaction', 'subscription', 'vendor'));
    }

    protected function upenRegistered($query)
    {

        $status = false;
        $not_registered = 'Syarikat belum berdaftar dengan sistem pkk';
        $params = [
            'nombor_pendaftaran' => $query,
            'pilihan' => 1,
            'submit' => 'Cari'
        ];
        $url = 'https://smk.selangor.gov.my/kk/';

        try {
            $client = new Client();
            $crawler = $client->request('POST', $url, $params);
        } catch (Exception $e) {
            session()->flash(
                'error',
                'Haraf maaf. Pendaftaran tidak dapat dilakukan buat masa ini disebabkan kegagalan pengesahan data dari sistem Unit Perancangan Ekonomi Negeri Selangor.'
            );
            return $status;
        }

        try {
            $response = trim($crawler->filter('.hasil .hurufbesar')->first()->text());
            $response = trim($response);
        } catch (Exception $e) {
            session()->flash(
                'error',
                'Haraf maaf. Pendaftaran tidak dapat dilakukan buat masa ini disebabkan kegagalan pengesahan data dari sistem Unit Perancangan Ekonomi Negeri Selangor.'
            );
            return $status;
        }

        if ($response == $not_registered) {
            session()->flash(
                'error',
                'Haraf Maaf! Syarikat anda belum berdaftar dengan Unit Perancang Ekonomi Negeri Selangor (UPEN).<br>Sila buat pendaftaran di Seksyen Pihak Berkuasa Tempatan, Tingkat 4, Bangunan SSAAS terlebih dahulu. <a href="http://www.selangor.gov.my/index.php/pages/view/119" target="_blank" title="Muat Turun Borang">Maklumat Lanjut</a>.'
            );
        } else {
            $status = true;
        }

        return $status;
    }

    public function registerUser()
    {
        return view('registration.register-user');
    }

    public function storeRegisterUser(Request $request)
    {

        $validation = Validator::make($request->all(), [
            'email' => 'required|email|unique:users,email',
        ]);

        if ($validation->fails()) {
            $error_msg = trans('auth.alerts.duplicated_credentials');
            return redirect('register-user')->withErrors($validation)->withInput()->with('error', $error_msg);
        } else {

            $user                        = new User;
            $user->name                  = $request->name;
            $user->email                 = $request->email;
            $user->username              = $request->email;
            $user->password              = Hash::make($request->password);
            $user->password_changed_at   = now(); // chosen by the user themselves
            $user->organization_unit_id  = $request->organization_unit_id;
            $user->role_applied          = $request->role_applied;
            $user->approved              = null;

            User::setRules('storeUser');
            if ($user->save()) {
                $notice = 'Akaun anda telah didaftarkan. Sila semak email untuk pengesahan akaun.';
                return redirect('/')->with('notice', $notice);
            } else {
                $error = $user->errors()->all(':message')[0];
            }

            return redirect('register-user')->withInput($request->except('password'))->with('error', $error);
        }
    }

    /**
     * A failed first attempt used to keep the user row after the company row
     * failed, so the next submit only saw "email already used". That unfinished
     * account can be submitted again. A confirmed account cannot.
     */
    private function unfinishedCompanyRegistration(?User $user): bool
    {
        if (! $user || (int) $user->confirmed === 1) {
            return false;
        }

        $vendor = $user->vendor;
        if (! $vendor) {
            return true;
        }

        return ! $vendor->completed
            && $vendor->approval_1_id === null
            && ! $vendor->registration_paid;
    }

    private function companyRegistrationTaken(string $companyNo, ?int $exceptVendorId = null): bool
    {
        $normalized = Vendor::query()->whereRaw(
            "(UPPER(REGEXP_REPLACE(registration , '[^[:alnum:]]+', ''))) = ?",
            [$this->removeCharacter($companyNo)]
        );
        $exact = Vendor::query()->where('registration', $companyNo);

        if ($exceptVendorId) {
            $normalized->where('id', '!=', $exceptVendorId);
            $exact->where('id', '!=', $exceptVendorId);
        }

        return $normalized->exists() || $exact->exists();
    }

    private function sendRegistrationConfirmation(User $user): string
    {
        $to = trim((string) $user->email);
        $subject = 'Sahkan Alamat Emel - Sistem Tender Online Selangor';

        try {
            $sendStatus = $this->sendMail('html', $to, $subject, '', 'auth.emails.confirm', [
                'emailUser' => $user,
                'user_name' => $user->name,
                'confirmation_code' => $user->confirmation_code,
            ]);
        } catch (\Throwable $e) {
            $sendStatus = $e->getMessage();
        }

        if ($sendStatus === 'Email send to queue' || $sendStatus === 'Email sent via Laravel mailer') {
            return 'Akaun anda telah didaftarkan. Sila semak email untuk pengesahan akaun.';
        }

        Log::error('Registration confirmation email failed', [
            'user_id' => $user->id,
            'email' => $to,
            'reason' => $sendStatus,
        ]);

        return 'Akaun anda telah didaftarkan tetapi emel pengesahan gagal dihantar. Sila hubungi pentadbir sistem.';
    }
}
