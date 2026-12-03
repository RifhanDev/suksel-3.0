<?php

namespace App\Http\Controllers;

use App\Exports\RefundReport;
use App\Services\RefundReportQuery;
use App\Traits\Helper;
use Barryvdh\Snappy\Facades\SnappyPdf as Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;
use Yajra\DataTables\Facades\DataTables;

class ReportRefundController extends Controller
{
    use Helper;

    public function index(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);
        $summary = RefundReportQuery::summary($filters);
        $statusOptions = RefundReportQuery::STATUSES;

        return view('reports.refund.index', compact('filters', 'summary', 'statusOptions'));
    }

    public function data(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);
        $query = RefundReportQuery::query($filters);

        return DataTables::query($query)
            ->editColumn('refund_reference', function ($row) {
                return $row->refund_reference ? $this->refundNumGenerator($row->refund_reference) : '—';
            })
            ->editColumn('application_date', function ($row) {
                return $row->application_date ? Carbon::parse($row->application_date)->format('d/m/Y') : '—';
            })
            ->editColumn('status', function ($row) {
                $status = (int) $row->status;
                $badgeClass = match ($status) {
                    0 => 'refund-status-review',
                    1 => 'refund-status-approved',
                    2 => 'refund-status-rejected',
                    3 => 'refund-status-proof',
                    4 => 'refund-status-proof-rejected',
                    default => 'refund-status-unknown',
                };

                return '<span class="badge rounded-pill refund-status-badge ' . $badgeClass . '">'
                    . e(RefundReportQuery::statusLabel($status))
                    . '</span>';
            })
            ->editColumn('decision_date', function ($row) {
                if ((int) $row->status === 0 || empty($row->decision_date)) {
                    return '—';
                }

                return Carbon::parse($row->decision_date)->format('d/m/Y');
            })
            ->addColumn('company_applicant', function ($row) {
                $company = $row->company_name ?: '—';
                $applicant = $row->applicant_name ?: null;
                if ($applicant === $company) {
                    $applicant = null;
                }

                return '<strong>' . e($company) . '</strong>'
                    . ($applicant ? '<br><span class="text-muted small">Pemohon: ' . e($applicant) . '</span>' : '');
            })
            ->addColumn('receipt_number', function ($row) {
                $date = $row->transaction_date
                    ? Carbon::parse($row->transaction_date)->format('d-m-Y')
                    : null;
                $receipt = $date && $row->transaction_number
                    ? $this->receiptNumGenerator($row->transaction_number, $date)
                    : 'old';

                if ($receipt !== 'old') {
                    return $receipt;
                }

                return ($row->transaction_vendor_id ?: '—') . '-' . ($row->gateway_reference ?: '—');
            })
            ->addColumn('remarks', function ($row) {
                $remarks = RefundReportQuery::remarkText($row);

                return $remarks !== '' ? nl2br(e($remarks)) : '—';
            })
            ->rawColumns(['company_applicant', 'status', 'remarks'])
            ->toJson();
    }

    public function excel(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);

        return Excel::download(new RefundReport($filters), 'Laporan-Pemulangan-Bayaran-SUK-Selangor.xlsx');
    }

    public function pdf(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);
        $rows = RefundReportQuery::query($filters)->get();
        $summary = RefundReportQuery::summary($filters);
        $rows->transform(function ($row) {
            $row->refund_reference_display = $row->refund_reference
                ? $this->refundNumGenerator($row->refund_reference)
                : '—';
            $row->application_date_display = $row->application_date
                ? Carbon::parse($row->application_date)->format('d/m/Y')
                : '—';
            $row->company_applicant = ($row->company_name ?: '—')
                . (empty($row->applicant_name) || $row->applicant_name === $row->company_name
                    ? ''
                    : "\nPemohon: " . $row->applicant_name);
            $row->status_label = RefundReportQuery::statusLabel((int) $row->status);
            $row->decision_date_display = (int) $row->status === 0 || empty($row->decision_date)
                ? '—'
                : Carbon::parse($row->decision_date)->format('d/m/Y');
            $row->remarks_text = RefundReportQuery::remarkText($row) ?: '—';

            $date = $row->transaction_date
                ? Carbon::parse($row->transaction_date)->format('d-m-Y')
                : null;
            $receipt = $date && $row->transaction_number
                ? $this->receiptNumGenerator($row->transaction_number, $date)
                : 'old';
            $row->receipt_number = $receipt !== 'old'
                ? $receipt
                : (($row->transaction_vendor_id ?: '—') . '-' . ($row->gateway_reference ?: '—'));

            return $row;
        });

        try {
            return Pdf::loadView('reports.refund.pdf', [
                'filters' => $filters,
                'rows' => $rows,
                'summary' => $summary,
                'generatedAt' => now(),
            ])
                ->setPaper('a4', 'landscape')
                ->download('Laporan-Pemulangan-Bayaran-SUK-Selangor.pdf');
        } catch (Throwable $exception) {
            Log::error('PDF laporan pemulangan bayaran gagal dijana.', [
                'exception_class' => get_class($exception),
                'exception_code' => $exception->getCode(),
            ]);

            return redirect()->route('reports.refund.index', $filters)
                ->with('report_refund_error', 'PDF gagal dijana. Sila cuba lagi.');
        }
    }

    private function validatedFilters(Request $request): array
    {
        return Validator::make($request->only('date_from', 'date_to', 'status'), [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:0,1,2,3,4'],
        ], [
            'date_to.after_or_equal' => 'Tarikh Akhir mestilah sama atau selepas Tarikh Mula.',
        ])->validate();
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->check() && auth()->user()->hasRole('Admin'), 403);
    }
}
