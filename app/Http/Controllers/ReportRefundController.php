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
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ReportRefundController extends Controller
{
    use Helper;

    public function index(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);
        $statusOptions = RefundReportQuery::STATUSES;

        return view('reports.refund.index', compact('filters', 'statusOptions'));
    }

    public function data(Request $request)
    {
        $this->authorizeAdmin();

        $requestStartedAt = microtime(true);
        $filters = $this->validatedFilters($request);
        $countStartedAt = microtime(true);
        $hasFilters = count(array_filter($filters, fn ($value) => $value !== null && $value !== '')) > 0;
        $summaryStartedAt = microtime(true);
        $summary = RefundReportQuery::summary($filters);
        $summaryElapsedMs = (int) round((microtime(true) - $summaryStartedAt) * 1000);
        $recordsFiltered = (int) $summary->total;
        $recordsTotal = $hasFilters ? RefundReportQuery::count() : $recordsFiltered;
        $countElapsedMs = (int) round((microtime(true) - $countStartedAt) * 1000);

        $length = (int) $request->input('length', 25);
        if ($length < 1 || $length > 100) {
            $length = 25;
        }
        $start = max(0, (int) $request->input('start', 0));

        $orderColumns = [
            1 => 'r.number',
            2 => 'r.created_at',
            6 => 'tx.number',
            8 => 'tx.amount',
            9 => 'r.amount',
            10 => 'r.status',
            11 => 'r.updated_at',
        ];
        $orderIndex = (int) $request->input('order.0.column', 2);
        $orderColumn = $orderColumns[$orderIndex] ?? 'r.created_at';
        $orderDirection = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $rowsStartedAt = microtime(true);
        $rows = RefundReportQuery::rows($filters)
            ->orderBy($orderColumn, $orderDirection)
            ->orderByDesc('r.id')
            ->offset($start)
            ->limit($length)
            ->get();
        $rowsElapsedMs = (int) round((microtime(true) - $rowsStartedAt) * 1000);

        $referencesStartedAt = microtime(true);
        $referencesByTransaction = RefundReportQuery::tenderReferencesFor(
            $rows->pluck('refund_transaction_id')->filter()->unique()->values()->all()
        );
        $referencesElapsedMs = (int) round((microtime(true) - $referencesStartedAt) * 1000);

        $data = $rows->values()->map(function ($row, $index) use ($start, $referencesByTransaction) {
            $references = $referencesByTransaction[$row->refund_transaction_id] ?? null;
            $row->official_tender_references = $references->official_tender_references ?? null;
            $row->purchase_references = $references->purchase_references ?? null;

            $company = $row->company_name ?: '—';
            $applicant = $row->applicant_name ?: null;
            if ($applicant === $company) {
                $applicant = null;
            }

            $date = $row->transaction_date
                ? Carbon::parse($row->transaction_date)->format('d-m-Y')
                : null;
            $receipt = $date && $row->transaction_number
                ? $this->receiptNumGenerator($row->transaction_number, $date)
                : 'old';

            return [
                'row_number' => $start + $index + 1,
                'refund_reference' => $row->refund_reference ? $this->refundNumGenerator($row->refund_reference) : '—',
                'application_date' => $row->application_date ? Carbon::parse($row->application_date)->format('d/m/Y') : '—',
                'company_applicant' => '<strong>' . e($company) . '</strong>'
                    . ($applicant ? '<br><span class="text-muted small">Pemohon: ' . e($applicant) . '</span>' : ''),
                'official_tender_references' => $row->official_tender_references,
                'purchase_references' => $row->purchase_references,
                'transaction_number' => $row->transaction_number,
                'receipt_number' => $receipt !== 'old'
                    ? $receipt
                    : (($row->transaction_vendor_id ?: '—') . '-' . ($row->gateway_reference ?: '—')),
                'original_amount' => $row->original_amount,
                'refund_amount' => $row->refund_amount,
                'status' => $this->statusBadge((int) $row->status),
                'decision_date' => (int) $row->status === 0 || empty($row->decision_date)
                    ? '—'
                    : Carbon::parse($row->decision_date)->format('d/m/Y'),
                'remarks' => ($remarks = RefundReportQuery::remarkText($row)) !== '' ? nl2br(e($remarks)) : '—',
            ];
        });

        $totalElapsedMs = (int) round((microtime(true) - $requestStartedAt) * 1000);
        if ($totalElapsedMs >= 2000) {
            Log::warning('Refund report DataTables request was slow.', [
                'total_ms' => $totalElapsedMs,
                'count_ms' => $countElapsedMs,
                'rows_ms' => $rowsElapsedMs,
                'tender_references_ms' => $referencesElapsedMs,
                'records_filtered' => $recordsFiltered,
                'summary_ms' => $summaryElapsedMs,
                'page_length' => $length,
            ]);
        }

        return response()->json([
            'draw' => max(0, (int) $request->input('draw', 0)),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'summary' => [
                'total' => (int) $summary->total,
                'in_review' => (int) $summary->in_review,
                'approved' => (int) $summary->approved,
                'rejected' => (int) $summary->rejected,
                'requested_amount' => (float) $summary->requested_amount,
                'approved_amount' => (float) $summary->approved_amount,
            ],
            'data' => $data,
        ]);
    }

    public function excel(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);
        $startedAt = microtime(true);

        try {
            $response = Excel::download(new RefundReport($filters), 'Laporan-Pemulangan-Bayaran-SUK-Selangor.xlsx');
            $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);

            if ($elapsedMs >= 2000) {
                Log::warning('Laporan pemulangan bayaran Excel mengambil masa lama.', [
                    'total_ms' => $elapsedMs,
                ]);
            }

            return $response;
        } catch (Throwable $exception) {
            $reference = (string) Str::uuid();
            Log::error('Eksport Excel laporan pemulangan bayaran gagal.', [
                'reference' => $reference,
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'exception_class' => get_class($exception),
                'exception_code' => $exception->getCode(),
                'exception_message' => mb_substr($exception->getMessage(), 0, 1500),
            ]);

            return redirect()->route('reports.refund.index', $filters)
                ->with('report_refund_error', 'Eksport Excel gagal dijana. Rujukan: ' . $reference);
        }
    }

    public function pdf(Request $request)
    {
        $this->authorizeAdmin();

        $filters = $this->validatedFilters($request);
        $startedAt = microtime(true);
        $reference = (string) Str::uuid();
        $rowsQueryMs = null;
        $summaryMs = null;
        $rowCount = 0;

        try {
        $rowsStartedAt = microtime(true);
        $rows = RefundReportQuery::rows($filters)
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id')
            ->get();
        $rowsQueryMs = (int) round((microtime(true) - $rowsStartedAt) * 1000);
        $rowCount = $rows->count();

        $referencesStartedAt = microtime(true);
        $references = RefundReportQuery::tenderReferencesFor(
            $rows->pluck('refund_transaction_id')->filter()->unique()->values()->all()
        );
        $rows->each(function ($row) use ($references) {
            $transactionReferences = $references[$row->refund_transaction_id] ?? null;
            $row->official_tender_references = $transactionReferences->official_tender_references ?? null;
            $row->purchase_references = $transactionReferences->purchase_references ?? null;
        });
        $referencesMs = (int) round((microtime(true) - $referencesStartedAt) * 1000);

        $summaryStartedAt = microtime(true);
        $summary = RefundReportQuery::summary($filters);
        $summaryMs = (int) round((microtime(true) - $summaryStartedAt) * 1000);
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

            $pdfStartedAt = microtime(true);
            $response = Pdf::loadView('reports.refund.pdf', [
                'filters' => $filters,
                'rows' => $rows,
                'summary' => $summary,
                'generatedAt' => now(),
            ])
                ->setPaper('a4', 'landscape')
                ->download('Laporan-Pemulangan-Bayaran-SUK-Selangor.pdf');

            $elapsedMs = (int) round((microtime(true) - $startedAt) * 1000);
            if ($elapsedMs >= 2000) {
                Log::warning('Laporan pemulangan bayaran PDF mengambil masa lama.', [
                    'reference' => $reference,
                    'total_ms' => $elapsedMs,
                    'rows_query_ms' => $rowsQueryMs,
                    'tender_references_ms' => $referencesMs,
                    'summary_ms' => $summaryMs,
                    'pdf_render_ms' => (int) round((microtime(true) - $pdfStartedAt) * 1000),
                    'row_count' => $rowCount,
                ]);
            }

            return $response;
        } catch (Throwable $exception) {
            Log::error('PDF laporan pemulangan bayaran gagal dijana.', [
                'reference' => $reference,
                'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'rows_query_ms' => $rowsQueryMs,
                'tender_references_ms' => $referencesMs ?? null,
                'summary_ms' => $summaryMs,
                'row_count' => $rowCount,
                'exception_class' => get_class($exception),
                'exception_code' => $exception->getCode(),
                'exception_message' => mb_substr($exception->getMessage(), 0, 1500),
            ]);

            return redirect()->route('reports.refund.index', $filters)
                ->with('report_refund_error', 'PDF gagal dijana. Rujukan: ' . $reference);
        }
    }

    private function statusBadge(int $status): string
    {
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
