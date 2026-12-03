<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class FpxTransactionReportQuery
{
    public const ORGANIZATION_UNIT_ID = 22;

    public const REPORTS = [
        'b2b' => ['title' => 'B2B', 'token' => '02', 'filename_prefix' => 'report_b2b'],
        'b2c' => ['title' => 'B2C', 'token' => '01', 'filename_prefix' => 'report_b2c'],
    ];

    public static function query(string $type, int $year, int $month): Builder
    {
        if (! isset(self::REPORTS[$type])) {
            throw new InvalidArgumentException('Unsupported FPX report type.');
        }

        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, config('app.timezone'))
            ->startOfMonth();
        $nextMonth = $start->addMonth();
        $token = self::REPORTS[$type]['token'];

        return DB::table('transactions')
            ->select([
                'id',
                'number',
                'type',
                'method',
                'amount',
                'claimed',
                'gateway_message',
                'gateway_response',
                'gateway_reference',
                'gateway_auth',
                'response_code',
                'response_message',
                'ip',
                'status',
                'fpx_job_status',
                'cached_data',
                'organization_unit_id',
                'vendor_id',
                'user_id',
                'gateway_id',
                'receipt_generated_at',
                'created_at',
                'updated_at',
            ])
            ->where('organization_unit_id', self::ORGANIZATION_UNIT_ID)
            ->where('method', 'fpx')
            ->where('status', 'success')
            ->where('gateway_response', 'like', "%fpx_msgToken: {$token}%")
            ->where('created_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $nextMonth->format('Y-m-d H:i:s'))
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
