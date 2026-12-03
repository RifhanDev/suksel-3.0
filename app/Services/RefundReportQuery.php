<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RefundReportQuery
{
    public const AGENCY_ID = 22;

    public const STATUSES = [
        0 => 'Dalam Semakan BPM',
        1 => 'Lulus (BPM)',
        2 => 'Ditolak (BPM)',
        3 => 'Terima Bukti (BKP)',
        4 => 'Bukti Ditolak (BKP)',
    ];

    public static function query(array $filters = [], bool $withReportColumns = true): Builder
    {
        $query = DB::table('refunds as r')
            ->join('transactions as tx', 'tx.id', '=', 'r.transaction_id')
            ->where('tx.organization_unit_id', self::AGENCY_ID);

        if (! empty($filters['date_from'])) {
            $query->where('r.created_at', '>=', $filters['date_from'] . ' 00:00:00');
        }

        if (! empty($filters['date_to'])) {
            $exclusiveEnd = CarbonImmutable::createFromFormat('Y-m-d', $filters['date_to'], config('app.timezone'))
                ->addDay()
                ->startOfDay();
            $query->where('r.created_at', '<', $exclusiveEnd->format('Y-m-d H:i:s'));
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('r.status', (int) $filters['status']);
        }

        if (! $withReportColumns) {
            return $query;
        }

        $matchingTransactionIds = self::query($filters, false)
            ->whereNotNull('r.transaction_id')
            ->select('r.transaction_id')
            ->distinct();

        $tenderReferences = DB::table('tender_vendors as tv')
            ->join('tenders as t', 't.id', '=', 'tv.tender_id')
            ->whereIn('tv.transaction_id', $matchingTransactionIds)
            ->select('tv.transaction_id')
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(CONCAT_WS(' / ', NULLIF(t.ref_number, ''), NULLIF(t.no_tender, '')), '') SEPARATOR '; ') AS official_tender_references")
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(tv.ref_number, '') SEPARATOR '; ') AS purchase_references")
            ->groupBy('tv.transaction_id');

        return $query
            ->leftJoin('vendors as refund_vendor', 'refund_vendor.id', '=', 'r.vendor_id')
            ->leftJoin('vendors as transaction_vendor', 'transaction_vendor.id', '=', 'tx.vendor_id')
            ->leftJoin('organization_units as ou', 'ou.id', '=', 'tx.organization_unit_id')
            ->leftJoinSub($tenderReferences, 'tender_refs', function ($join) {
                $join->on('tender_refs.transaction_id', '=', 'tx.id');
            })
            ->select([
                'r.id',
                'r.number as refund_reference',
                'r.created_at as application_date',
                'r.name as applicant_name',
                DB::raw('COALESCE(refund_vendor.name, transaction_vendor.name) as company_name'),
                'tender_refs.official_tender_references',
                'tender_refs.purchase_references',
                'tx.number as transaction_number',
                'tx.gateway_reference',
                'tx.vendor_id as transaction_vendor_id',
                'tx.created_at as transaction_date',
                'tx.amount as original_amount',
                'r.amount as refund_amount',
                'r.status',
                'r.updated_at as decision_date',
                'r.remark',
                'r.rejection_reason',
                'r.rejection_template_id',
                'ou.name as agency_name',
            ])
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id');
    }

    public static function count(array $filters = []): int
    {
        return self::query($filters, false)->count('r.id');
    }

    public static function rows(array $filters = []): Builder
    {
        return self::query($filters, false)
            ->leftJoin('vendors as refund_vendor', 'refund_vendor.id', '=', 'r.vendor_id')
            ->leftJoin('vendors as transaction_vendor', 'transaction_vendor.id', '=', 'tx.vendor_id')
            ->select([
                'r.id',
                'r.transaction_id as refund_transaction_id',
                'r.number as refund_reference',
                'r.created_at as application_date',
                'r.name as applicant_name',
                DB::raw('COALESCE(refund_vendor.name, transaction_vendor.name) as company_name'),
                'tx.number as transaction_number',
                'tx.gateway_reference',
                'tx.vendor_id as transaction_vendor_id',
                'tx.created_at as transaction_date',
                'tx.amount as original_amount',
                'r.amount as refund_amount',
                'r.status',
                'r.updated_at as decision_date',
                'r.remark',
                'r.rejection_reason',
                'r.rejection_template_id',
            ]);
    }

    public static function tenderReferencesFor(array $transactionIds): array
    {
        if ($transactionIds === []) {
            return [];
        }

        return DB::table('tender_vendors as tv')
            ->join('tenders as t', 't.id', '=', 'tv.tender_id')
            ->whereIn('tv.transaction_id', $transactionIds)
            ->select('tv.transaction_id')
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(CONCAT_WS(' / ', NULLIF(t.ref_number, ''), NULLIF(t.no_tender, '')), '') SEPARATOR '; ') AS official_tender_references")
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(tv.ref_number, '') SEPARATOR '; ') AS purchase_references")
            ->groupBy('tv.transaction_id')
            ->get()
            ->keyBy('transaction_id')
            ->all();
    }

    public static function summary(array $filters = []): object
    {
        $summary = self::query($filters, false)
            ->selectRaw('COUNT(r.id) AS total')
            ->selectRaw('SUM(CASE WHEN r.status = 0 THEN 1 ELSE 0 END) AS in_review')
            ->selectRaw('SUM(CASE WHEN r.status IN (1, 3, 4) THEN 1 ELSE 0 END) AS approved')
            ->selectRaw('SUM(CASE WHEN r.status = 2 THEN 1 ELSE 0 END) AS rejected')
            ->selectRaw('COALESCE(SUM(r.amount), 0) AS requested_amount')
            ->selectRaw('COALESCE(SUM(CASE WHEN r.status IN (1, 3, 4) THEN r.amount ELSE 0 END), 0) AS approved_amount')
            ->first();

        return $summary ?? (object) [
            'total' => 0,
            'in_review' => 0,
            'approved' => 0,
            'rejected' => 0,
            'requested_amount' => 0,
            'approved_amount' => 0,
        ];
    }

    public static function statusLabel(?int $status): string
    {
        return self::STATUSES[$status] ?? 'Tidak diketahui';
    }

    public static function remarkText(object $row): string
    {
        $parts = [];

        if (! empty($row->remark)) {
            $parts[] = 'Catatan pemohon: ' . $row->remark;
        }

        if (! empty($row->rejection_reason)) {
            $parts[] = 'Alasan keputusan: ' . $row->rejection_reason;
        }

        $templateIds = json_decode((string) ($row->rejection_template_id ?? ''), true);
        if (! is_array($templateIds)) {
            $templateIds = [];
        }

        if ($templateIds !== []) {
            static $templates = null;
            $templates ??= DB::table('reject_templates')
                ->pluck('content', 'id')
                ->all();

            foreach ($templateIds as $templateId) {
                $content = $templates[$templateId] ?? null;
                if ($content) {
                    $parts[] = 'Templat keputusan: ' . $content;
                }
            }
        }

        return implode("\n", array_unique($parts));
    }
}
