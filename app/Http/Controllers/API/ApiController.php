<?php

namespace App\Http\Controllers\API;

use App\Tender;
use App\Vendor;
use App\OrganizationUnit;
use App\Models\ApiContractVendorDetail;
use App\Models\ApiDetailVendor;
use App\Models\ApiTransactionContract;
use App\Models\PetenderPerformance;
use App\Models\Tender as EvaluationTender;
use App\Models\TenderVendor as EvaluationTenderVendor;
use App\Traits\Helper;
use App\Traits\ApiHelper;
use App\Support\ApiCredentialContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;

class ApiController extends Controller
{
    use ApiHelper, Helper;

    public function vendorApi(Request $request)
    {
        $message = null;
        $data = [];
        $registration = $request->registration;

        $validator = Validator::make(['registration' => $registration], [
            'registration' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->messages(), 422);
        }

        $this->recordApiRequestForCredential($request, 'vendor', ['registration' => $registration]);
        // Tiada tapisan agensi: vendors.organization_unit_id ialah OU pendaftaran
        // (global_cart_ou), bukan agensi pemanggil. Agensi perlu semak mana-mana
        // syarikat berdaftar mengikut no. pendaftaran, seperti dalam 2.0.
        $vendor = Vendor::where('registration', $registration)
            ->with(['user', 'uploads', 'vendorCodes'])
            ->first();

        if (!$this->isExists($vendor)) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => $data,
            ]);
        }

        $data[] = [
            'company_information' => [
                'email' => $vendor->user->email,
                'registration_no' => $vendor->registration,
                'name' => $vendor->name,
                'address' => $vendor->address,
                'district' => Vendor::$districts[$vendor->district_id],
                'tel' => $vendor->tel,
                'fax' => $vendor->fax,
                'code_cert' => $vendor->token,
            ],
            'mof' => [
                'reference' => $vendor->mof_ref_no,
                'active_start' => Carbon::parse($vendor->mof_start_date)->format('d-m-Y'),
                'active_end' => Carbon::parse($vendor->mof_end_date)->format('d-m-Y'),
                'bumi' => $vendor->mof_bumi,
                'mof_code' => $vendor->mofCodes->map->only(['code']),
            ],
            'shareholder' => [
                'holder' => $vendor->shareholders,
                'summary' => [
                    'bumi' => $vendor->bumi_percentage . '%',
                    'nonbumi' => $vendor->nonbumi_percentage . '%',
                    'foreigner' => $vendor->foreigner_percentage . '%',
                    'total' => sprintf('%.2f', $vendor->bumi_percentage + $vendor->nonbumi_percentage + $vendor->foreigner_percentage) . '%',
                ],
            ],
            'director' => $vendor->directors,
            'project' => $vendor->projects,
            'file' => $vendor->uploads->map->only(['name', 'type', 'size', 'created_at', 'url']),
        ];

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
        ]);
    }

    public function tenderApi(Request $request)
    {
        $message = null;
        $data = [];
        $ref_number = $request->ref_number;

        $validator = Validator::make(['ref_number' => $ref_number], [
            'ref_number' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->messages(), 422);
        }

        $this->recordApiRequestForCredential($request, 'tender', ['ref_number' => $ref_number]);
        $credential = $request->attributes->get('api_credential');
        $tender = Tender::where('ref_number', $ref_number)
            ->where('organization_unit_id', $credential->organizationUnitId)
            ->first();

        if (!$this->isExists($tender)) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => $data,
            ]);
        }

        $participants = $tender->participants()->has('vendor')->with('vendor')->get();
            $histories = $tender->histories()->orderBy('created_at', 'desc')->get();
            $news = $tender->news()->wherePublish(1)->orderBy('published_at', 'asc')->get();

            $cidb_grade = [];
            $history_arr = [];
            $news_arr = [];
            $participant_arr = [];

            foreach ($participants as $participant) {
                $participant_arr[] = [
                    'name' => $participant->vendor->name,
                    'purchase' => $participant->participate,
                    'ref_number' => $participant->ref_number
                ];
            }

            foreach ($news as $post) {
                $news_arr[] = [
                    'published_at' => $post->publish_at,
                    'title' => $post->title
                ];
            }

            foreach ($histories as $history) {
                $history_arr[] = [
                    'action' => $history->action,
                    'changed_date' => $history->changed_date,
                    'by' => $history->user->name
                ];
            }

            foreach ($tender->cidb_grades as $grade) {
                $cidb_grade[] = [
                    'code' => $grade->code->code,
                    'name' => $grade->code->name,
                    'type' => $grade->code->type
                ];
            }

            $data[] = [
                'information' => [
                    'owner' => $tender->tenderer->name,
                    'ref_number' => $tender->ref_number,
                    'start_ad' => $tender->advertise_start_date,
                    'end_ad' => $tender->advertise_stop_date,
                    'start_doc' => $tender->document_start_date,
                    'end_doc' => $tender->document_stopdate,
                    'submission_datetime' => $tender->submission_datetime,
                    'submission_at' => $tender->submission_location_address,
                    'price' => $tender->price,
                ],
                'rule' => $tender->tender_rules,
                'code' => [
                    'mof_code' => $tender->mof_codes,
                    'cidb_grade' => $cidb_grade,
                    'cidb_code' => $tender->cidb_codes->map->only(['join_rule', 'code']),
                    'mof_cidb_rule' => $tender->mof_cidb_rule
                ],
                'file' => $tender->tender_files->map->only(['name', 'type', 'size', 'created_at', 'url']),
                'history' => $history_arr,
                'news' => $news_arr,
                'participant' => $participant_arr
            ];

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
        ]);
    }

    public function transactionApi(Request $request)
    {
        $message = null;
        $data = [];
        $tender_ref_number = $request->tender_ref_number;

        $validator = Validator::make(['tender_ref_number' => $tender_ref_number], [
            'tender_ref_number' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->messages(), 422);
        }

        $this->recordApiRequestForCredential($request, 'transaction', ['tender_ref_number' => $tender_ref_number]);
        $credential = $request->attributes->get('api_credential');
        $tender = Tender::where('ref_number', $tender_ref_number)
            ->where('organization_unit_id', $credential->organizationUnitId)
            ->first();

        if (!$this->isExists($tender)) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => $data,
            ]);
        }

        $participants = $tender->participants;
        $transaction_arr = [];

        foreach ($participants as $participant) {
            $receipt = $this->receiptNumGenerator($participant->transaction->number, date('d-m-Y', strtotime($participant->transaction->created_at)));
            $transaction_arr[] = [
                'transaction_time' => $participant->transaction->created_at,
                'vendor' => $participant->vendor->name,
                'transaction_number' => $participant->transaction->number,
                'gateway_reference' => $participant->transaction->gateway_reference,
                'receipt_number' => ($receipt != 'old') ? $receipt : $participant->transaction->vendor_id . '-' . $participant->transaction->gateway_reference,
                'type' => $participant->transaction->type,
                'method' => $participant->transaction->method,
                'amount' => $participant->transaction->amount,
                'status' => $participant->transaction->status,
            ];
        }

        $data[] = [
            'information' => [
                'ref_number' => $tender->ref_number,
            ],
            'transaction' => $transaction_arr,
        ];

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'data' => $data,
        ]);
    }

    // function API tender agency
    public function tenderAgency(Request $request)
    {
        $credential = $request->attributes->get('api_credential');
        if ($credential instanceof ApiCredentialContext && $credential->mechanism === 'sanctum') {
            $validator = Validator::make($request->all(), [
                'ref_number' => ['required', 'string', 'max:255'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'failed',
                    'message' => 'Validation error.',
                    'errors' => $validator->messages(),
                    'data' => [],
                ], 422);
            }

            $refNumber = trim((string) $request->input('ref_number'));
            $this->recordApiRequestForCredential($request, 'tender agency', [
                'ref_number' => $refNumber,
            ]);
            $agencyName = OrganizationUnit::query()
                ->whereKey($credential->organizationUnitId)
                ->value('name');

            $tender = $agencyName
                ? ApiContractVendorDetail::query()
                    ->where('ref_number', $refNumber)
                    ->where('agency_name', $agencyName)
                    ->first()
                : null;

            if (! $tender) {
                return response()->json([
                    'status' => 'failed',
                    'message' => 'data not found',
                    'data' => [],
                ]);
            }

            return response()->json([
                'status' => 'success',
                'message' => null,
                'data' => [
                    'details' => [
                        'contract_name' => $tender->contract_name,
                        'ref_number' => $tender->ref_number,
                        'contract_type' => $tender->contract_type,
                        'agency_name' => $tender->agency_name,
                        'advertise_start_date' => $tender->advertise_start_date,
                        'advertise_stop_date' => $tender->advertise_stop_date,
                        'document_start_date' => $tender->document_start_date,
                        'document_stop_date' => $tender->document_stop_date,
                        'submission_datetime' => $tender->submission_datetime,
                        'price' => $tender->price,
                        'tender_rules' => $tender->tender_rules,
                    ],
                ],
            ]);
        }

        $message = null;
        $data = [];
        $status = null;
        $response = [];
        $token = $request->input('token') ?: $request->bearerToken();
        $ref_number = $request->ref_number;

        $rules = array(
            "token" => "required",
            "ref_number" => "required"
        );

        $validator = Validator::make([
            "token" => $token,
            "ref_number" => $ref_number
        ], $rules);

        if ($validator->fails()) {
            return response()->json($validator->messages());
        }

        if (!$this->tokenValidator($token)) {
            $status = 'failed';
            $message = 'token is not valid';
        } else {
            $this->recordApiRequest($token, "tender agency", ['ref_number' => $ref_number]);
            $tender = ApiContractVendorDetail::where('ref_number', $ref_number)->where('token', $token)->first();

            if (!$this->isExists($tender)) {
                $status = 'failed';
                $message = 'data not found';

                $response = [
                    'status' => $status,
                    'message' => $message,
                    'data' => $data
                ];

                return response()->json($response);
            }

            $data['details'] = [
                'contract_name' => $tender->contract_name,
                'ref_number' => $tender->ref_number,
                'contract_type' => $tender->contract_type,
                'agency_name' => $tender->agency_name,
                'advertise_start_date' => $tender->advertise_start_date,
                'advertise_stop_date' => $tender->advertise_stop_date,
                'document_start_date' => $tender->document_start_date,
                'document_stop_date' => $tender->document_stop_date,
                'submission_datetime' => $tender->submission_datetime,
                'price' => $tender->price,
                'tender_rules' => $tender->tender_rules
            ];

            $status = 'success';
        }

        $response = [
            'status' => $status,
            'message' => $message,
            'data' => $data
        ];

        return response()->json($response);
    }

    // function API details vendor
    public function detailVendor(Request $request)
    {
        $credential = $request->attributes->get('api_credential');
        if ($credential instanceof ApiCredentialContext && $credential->mechanism === 'sanctum') {
            $validator = Validator::make($request->all(), [
                'registration' => ['required', 'string', 'max:128'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'failed',
                    'message' => 'Validation error.',
                    'errors' => $validator->messages(),
                    'data' => [],
                ], 422);
            }

            $registration = trim((string) $request->input('registration'));
            $this->recordApiRequestForCredential($request, 'detail vendor', [
                'registration' => $registration,
            ]);
            // Same as /vendor: vendors.organization_unit_id is the registration OU,
            // not the calling agency. Filter by registration only.
            $vendor = Vendor::query()
                ->where('registration', $registration)
                ->with(['user', 'uploads', 'vendorCodes'])
                ->first();

            if (! $this->isExists($vendor)) {
                return response()->json([
                    'status' => 'failed',
                    'message' => 'data not found',
                    'data' => [],
                ]);
            }

            return response()->json([
                'status' => 'success',
                'message' => null,
                'data' => [[
                    'company_information' => [
                        'email' => $vendor->user->email,
                        'registration_no' => $vendor->registration,
                        'name' => $vendor->name,
                        'address' => $vendor->address,
                        'district' => Vendor::$districts[$vendor->district_id] ?? '',
                        'tel' => $vendor->tel,
                        'fax' => $vendor->fax,
                        'code_cert' => $vendor->token,
                    ],
                    'mof' => [
                        'reference' => $vendor->mof_ref_no,
                        'active_start' => Carbon::parse($vendor->mof_start_date)->format('d-m-Y'),
                        'active_end' => Carbon::parse($vendor->mof_end_date)->format('d-m-Y'),
                        'bumi' => $vendor->mof_bumi,
                        'mof_code' => $vendor->mofCodes->map->only(['code']),
                    ],
                    'shareholder' => [
                        'holder' => $vendor->shareholders,
                        'summary' => [
                            'bumi' => $vendor->bumi_percentage . '%',
                            'nonbumi' => $vendor->nonbumi_percentage . '%',
                            'foreigner' => $vendor->foreigner_percentage . '%',
                            'total' => sprintf(
                                '%.2f',
                                $vendor->bumi_percentage
                                    + $vendor->nonbumi_percentage
                                    + $vendor->foreigner_percentage
                            ) . '%',
                        ],
                    ],
                    'director' => $vendor->directors,
                    'project' => $vendor->projects,
                    'file' => $vendor->uploads->map->only(['name', 'type', 'size', 'created_at', 'url']),
                ]],
            ]);
        }

        /* $message = null;
        $data = [];
        $status = null;
        $response = [];
        $token = $request->token;
        $registration = $request->registration;

        $rules = array(
            "token" => "required",
            "registration" => "required"
        );

        $validator = Validator::make([
            "token" => $token,
            "registration" => $registration
        ], $rules);

        if ($validator->fails()) {
            return response()->json($validator->messages());
        }

        if (!$this->tokenValidator($token)) {
            $status = 'failed';
            $message = 'token is not valid';
        } else {
            $this->recordApiRequest($token, "detail vendor", ['registration' => $registration]);
            $org_vendor = ApiDetailVendor::when(true, function ($query) use ($registration) {
                $query->where('SSM', $registration);   //SSM2 trimed, SSM original format
            })->where('token', $token)->first();

            if (!$this->isExists($org_vendor)) {

                $status = 'failed';
                $message = 'data not found';

                $response = [
                    'status' => $status,
                    'message' => $message,
                    'data' => $data
                ];

                return response()->json($response);
            }

            $vendor = Vendor::where('id', $org_vendor->vendor_id)->with(['user', 'uploads', 'vendorCodes'])->first();

            if (!$this->isExists($vendor)) {

                $status = 'failed';
                $message = 'data not found';

                $response = [
                    'status' => $status,
                    'message' => $message,
                    'data' => $data
                ];

                return response()->json($response);
            }

            $status = 'success';

            $data[] = [
                'company_information' => [
                    'email' => $vendor->user->email,
                    'registration_no' => $vendor->registration,
                    'name' => $vendor->name,
                    'address' => $vendor->address,
                    'district' => Vendor::$districts[$vendor->district_id] ?? "",
                    'tel' => $vendor->tel,
                    'fax' => $vendor->fax,
                    'code_cert' => $vendor->token
                ],
                'mof' => [
                    'reference' => $vendor->mof_ref_no,
                    'active_start' => Carbon::parse($vendor->mof_start_date)->format('d-m-Y'),
                    'active_end' => Carbon::parse($vendor->mof_end_date)->format('d-m-Y'),
                    'bumi' => $vendor->mof_bumi,
                    'mof_code' => $vendor->mofCodes->map->only(['code'])
                ],
                'shareholder' => [
                    'holder' => $vendor->shareholders,
                    'summary' => [
                        'bumi' => $vendor->bumi_percentage . '%',
                        'nonbumi' => $vendor->nonbumi_percentage . '%',
                        'foreigner' => $vendor->foreigner_percentage . '%',
                        'total' => sprintf('%.2f', $vendor->bumi_percentage + $vendor->nonbumi_percentage + $vendor->foreigner_percentage) . '%'
                    ]
                ],
                'director' => $vendor->directors,
                'project' => $vendor->projects,
                'file' => $vendor->uploads->map->only(['name', 'type', 'size', 'created_at', 'url'])

            ];
        }

        $response = [
            'status' => $status,
            'message' => $message,
            'data' => $data
        ];

        return response()->json($response); */

        $message = null;
        $data = [];
        $status = null;
        $response = [];
        $token = $request->input('token') ?: $request->bearerToken();
        $registration = $request->registration;

        $rules = array(
            "token" => "required",
            "registration" => "required"
        );

        $validator = Validator::make([
            "token" => $token,
            "registration" => $registration
        ], $rules);

        if ($validator->fails()) {
            return response()->json($validator->messages());
        }

        if (!$this->tokenValidator($token)) {
            $status = 'failed';
            $message = 'token is not valid';
        } else {
            $this->recordApiRequest($token, "detail vendor", ['registration' => $registration]);
            $vendor = Vendor::where('registration', $registration)->with(['user', 'uploads', 'vendorCodes'])->first();

            if (!$this->isExists($vendor)) {

                $status = 'failed';
                $message = 'data not found';

                $response = [
                    'status' => $status,
                    'message' => $message,
                    'data' => $data
                ];

                return response()->json($response);
            }

            $status = 'success';

            $data[] = [
                'company_information' => [
                    'email' => $vendor->user->email,
                    'registration_no' => $vendor->registration,
                    'name' => $vendor->name,
                    'address' => $vendor->address,
                    'district' => Vendor::$districts[$vendor->district_id] ?? "",
                    'tel' => $vendor->tel,
                    'fax' => $vendor->fax,
                    'code_cert' => $vendor->token
                ],
                'mof' => [
                    'reference' => $vendor->mof_ref_no,
                    'active_start' => Carbon::parse($vendor->mof_start_date)->format('d-m-Y'),
                    'active_end' => Carbon::parse($vendor->mof_end_date)->format('d-m-Y'),
                    'bumi' => $vendor->mof_bumi,
                    'mof_code' => $vendor->mofCodes->map->only(['code'])
                ],
                'shareholder' => [
                    'holder' => $vendor->shareholders,
                    'summary' => [
                        'bumi' => $vendor->bumi_percentage . '%',
                        'nonbumi' => $vendor->nonbumi_percentage . '%',
                        'foreigner' => $vendor->foreigner_percentage . '%',
                        'total' => sprintf('%.2f', $vendor->bumi_percentage + $vendor->nonbumi_percentage + $vendor->foreigner_percentage) . '%'
                    ]
                ],
                'director' => $vendor->directors,
                'project' => $vendor->projects,
                'file' => $vendor->uploads->map->only(['name', 'type', 'size', 'created_at', 'url'])

            ];
        }

        $response = [
            'status' => $status,
            'message' => $message,
            'data' => $data
        ];

        return response()->json($response);
    }

    /**
     * Retrieve appraised performance records for the winning vendor(s) of an
     * agency-owned tender. A tender reference is required to keep the result
     * bounded and to preserve the application's agency isolation rule.
     */
    public function prestasi(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ref_number' => ['required', 'string', 'max:255'],
            'registration' => ['nullable', 'string', 'max:128'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'failed',
                'message' => 'Validation error.',
                'errors' => $validator->messages(),
                'data' => [],
            ], 422);
        }

        $credential = $request->attributes->get('api_credential');
        if (! $credential instanceof ApiCredentialContext) {
            return response()->json([
                'status' => 'failed',
                'message' => 'A valid API credential is required.',
                'data' => [],
            ], 401);
        }

        $refNumber = trim($request->string('ref_number')->toString());
        $registration = trim((string) $request->input('registration', ''));
        $this->recordApiRequestForCredential($request, 'prestasi', [
            'ref_number' => $refNumber,
            'registration' => $registration,
        ]);

        $tender = EvaluationTender::query()
            ->where('ref_number', $refNumber)
            ->where('organization_unit_id', $credential->organizationUnitId)
            ->first(['id', 'ref_number', 'name', 'organization_unit_id']);

        if (! $tender) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => [],
            ], 404);
        }

        $winningVendorIds = EvaluationTenderVendor::query()
            ->select('vendor_id')
            ->where('tender_id', $tender->id)
            ->where('winner', 1);

        $performances = PetenderPerformance::query()
            ->with([
                'vendor:id,registration,name',
                'performanceCriteria',
            ])
            ->where('tender_id', $tender->id)
            ->whereIn('vendor_id', $winningVendorIds)
            ->when($registration !== '', function ($query) use ($registration) {
                $query->whereHas('vendor', function ($vendorQuery) use ($registration) {
                    $vendorQuery->where('registration', $registration);
                });
            })
            ->orderBy('id')
            ->get([
                'id', 'type', 'quantity', 'cost', 'acquisition_date',
                'opinion', 'overall_review', 'total_score', 'tender_id', 'vendor_id',
            ]);

        $prestasi = $performances->map(function (PetenderPerformance $performance) {
            $criteria = $performance->performanceCriteria;

            return [
                'vendor' => [
                    'registration_no' => $performance->vendor?->registration,
                    'name' => $performance->vendor?->name,
                ],
                'type' => $performance->type,
                'quantity' => $performance->quantity,
                'cost' => $performance->cost,
                'acquisition_date' => $performance->acquisition_date,
                'total_score' => $performance->total_score,
                'opinion' => $performance->opinion,
                'overall_review' => $performance->overall_review,
                'criteria' => $criteria && $criteria->exists ? [
                    'scale_1' => $criteria->scale_1,
                    'scale_2' => $criteria->scale_2,
                    'scale_3' => $criteria->scale_3,
                    'scale_4' => $criteria->scale_4,
                    'scale_5' => $criteria->scale_5,
                    'scale_6' => $criteria->scale_6,
                    'review_1' => $criteria->review_1,
                    'review_2' => $criteria->review_2,
                    'review_3' => $criteria->review_3,
                    'review_4' => $criteria->review_4,
                    'review_5' => $criteria->review_5,
                    'review_6' => $criteria->review_6,
                ] : null,
            ];
        })->values()->all();

        return response()->json([
            'status' => 'success',
            'message' => empty($prestasi) ? 'No performance records found.' : null,
            'data' => [[
                'information' => [
                    'ref_number' => $tender->ref_number,
                    'tender_name' => $tender->name,
                ],
                'prestasi' => $prestasi,
            ]],
        ]);
    }

    /** Retrieve the officially published winner for an agency-owned tender. */
    public function tenderWinner(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ref_number' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'failed',
                'message' => 'Validation error.',
                'errors' => $validator->messages(),
                'data' => [],
            ], 422);
        }

        $credential = $request->attributes->get('api_credential');
        if (! $credential instanceof ApiCredentialContext) {
            return response()->json([
                'status' => 'failed',
                'message' => 'A valid API credential is required.',
                'data' => [],
            ], 401);
        }

        $refNumber = trim($request->string('ref_number')->toString());
        $this->recordApiRequestForCredential($request, 'tender_winner', [
            'ref_number' => $refNumber,
        ]);

        $tender = EvaluationTender::query()
            ->publishedWinner()
            ->where('ref_number', $refNumber)
            ->where('organization_unit_id', $credential->organizationUnitId)
            ->first(['id', 'ref_number', 'name', 'organization_unit_id']);

        if (! $tender) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => [],
            ], 404);
        }

        $winner = $tender->participants()
            ->where('winner', 1)
            ->with('vendor:id,registration,name')
            ->orderBy('id')
            ->first();

        if (! $winner || ! $winner->vendor) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => [],
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => null,
            'data' => [[
                'information' => [
                    'ref_number' => $tender->ref_number,
                    'tender_name' => $tender->name,
                ],
                'winner' => [
                    'registration_no' => $winner->vendor->registration,
                    'company_name' => $winner->vendor->name,
                    'project_timeline' => $winner->project_timeline,
                    'price' => $winner->price,
                ],
            ]],
        ]);
    }

    // function API transaksi contract
    public function transactionContract(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ref_number' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'failed',
                'message' => 'Validation error.',
                'errors' => $validator->messages(),
                'data' => [],
            ], 422);
        }

        $credential = $request->attributes->get('api_credential');
        if (! $credential instanceof ApiCredentialContext) {
            return response()->json([
                'status' => 'failed',
                'message' => 'A valid API credential is required.',
                'data' => [],
            ], 401);
        }

        $refNumber = trim((string) $request->input('ref_number'));
        $this->recordApiRequestForCredential($request, 'transaction contract', [
            'ref_number' => $refNumber,
        ]);

        $contractTransactions = ApiTransactionContract::query()
            ->where('ref_number', $refNumber);

        if ($credential->mechanism === 'legacy') {
            // Keep existing per-token contract access for legacy API clients.
            $legacyToken = $request->bearerToken() ?: $request->input('token');
            $contractTransactions->where('token', $legacyToken);
        } else {
            // Sanctum clients are limited to contract records for their agency.
            $contractTransactions->whereHas('tender', function ($query) use ($credential) {
                $query->where('organization_unit_id', $credential->organizationUnitId);
            });
        }

        $vendor = $contractTransactions->get();

        if ($vendor->isEmpty()) {
            return response()->json([
                'status' => 'failed',
                'message' => 'data not found',
                'data' => [],
            ]);
        }

        $data = [];
        foreach ($vendor as $item) {
            $tran = $item->transaction;
            $receipt = $this->receiptNumGenerator(
                $tran->number,
                date('d-m-Y', strtotime($tran->created_at))
            );

            $data[] = [
                'ssm' => $item->SSM,
                'company_name' => $item->nama_syarikat,
                'number' => $item->number,
                'type' => $item->type,
                'receipt_number' => $receipt != 'old'
                    ? $receipt
                    : $item->vendor_id . '-' . $item->gateway_reference,
                'method' => $item->method,
                'amount' => $item->amount,
                'status' => $item->status,
                'gateway_reference' => $item->gateway_reference,
                'created_at' => $item->created_at,
                'winner' => $item->winner == 1,
            ];
        }

        return response()->json([
            'status' => 'success',
            'message' => null,
            'data' => $data,
        ]);
    }
}
