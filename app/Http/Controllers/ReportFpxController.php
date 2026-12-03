<?php

namespace App\Http\Controllers;

use App\Exports\FpxTransactionReport;
use App\Services\FpxTransactionReportQuery;
use App\Support\ReportAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ReportFpxController extends Controller
{
    private const PERMISSION = 'Report:view:fpx_b2b_b2c';

    private const MONTHS_MS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Mac',
        4 => 'April',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Julai',
        8 => 'Ogos',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Disember',
    ];

    public function index()
    {
        if (! $this->isAuthorized()) {
            return response()->view('reports.fpx.denied', [], 403);
        }

        $current = CarbonImmutable::now(config('app.timezone'));
        $years = array_reverse(range(2006, $current->year));
        $months = self::MONTHS_MS;
        $selections = session('report_fpx_selections', []);

        return view('reports.fpx.index', compact('current', 'years', 'months', 'selections'));
    }

    public function excel(Request $request, string $type)
    {
        if (! $this->isAuthorized()) {
            return response()->view('reports.fpx.denied', [], 403);
        }

        $currentYear = CarbonImmutable::now(config('app.timezone'))->year;
        $validator = Validator::make($request->only('month', 'year', 'download_token'), [
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2006,' . $currentYear],
            'download_token' => ['nullable', 'uuid'],
        ]);

        if ($validator->fails()) {
            return redirect()->route('reports.fpx.index')
                ->with('report_fpx_error', 'Sila pilih bulan dan tahun yang sah.')
                ->with('report_fpx_selections', $this->selectionFor($type, $request));
        }

        $month = (int) $validator->validated()['month'];
        $year = (int) $validator->validated()['year'];

        try {
            $query = FpxTransactionReportQuery::query($type, $year, $month);

            if (! $query->exists()) {
                return redirect()->route('reports.fpx.index')
                    ->with('report_fpx_empty', 'Tiada rekod transaksi bagi bulan dan tahun yang dipilih.')
                    ->with('report_fpx_selections', $this->selectionFor($type, $request));
            }

            $filename = sprintf(
                '%s_%04d%02d.xlsx',
                FpxTransactionReportQuery::REPORTS[$type]['filename_prefix'],
                $year,
                $month
            );

            // Keep this export's spreadsheet cells in its own file cache store
            // after a modest in-memory batch, without changing other exports.
            $previousExcelCacheConfig = config('excel.cache');
            config([
                'excel.cache.driver' => 'batch',
                'excel.cache.batch.memory_limit' => 10000,
                'excel.cache.illuminate.store' => 'fpx_excel',
                'excel.cache.default_ttl' => 3600,
            ]);
            try {
                $response = Excel::download(new FpxTransactionReport($type, $year, $month), $filename);
            } finally {
                Config::set('excel.cache', $previousExcelCacheConfig);
            }
            $token = $validator->validated()['download_token'] ?? null;

            if ($token !== null) {
                $cookieName = 'fpx_report_ready_' . str_replace('-', '', $token);
                $response->headers->setCookie(Cookie::make(
                    $cookieName,
                    $token,
                    2,
                    '/',
                    null,
                    $request->isSecure(),
                    false,
                    false,
                    'Lax'
                ));
            }

            return $response;
        } catch (Throwable $exception) {
            Log::error('FPX B2B/B2C report generation failed.', [
                'report_type' => $type,
                'month' => $month,
                'year' => $year,
                'exception_class' => get_class($exception),
                'exception_code' => $exception->getCode(),
            ]);

            return redirect()->route('reports.fpx.index')
                ->with('report_fpx_error', 'Laporan gagal dijana. Sila cuba lagi.')
                ->with('report_fpx_selections', $this->selectionFor($type, $request));
        }
    }

    public function check(Request $request, string $type)
    {
        if (! $this->isAuthorized()) {
            return response()->json([
                'message' => 'Anda tidak mempunyai kebenaran untuk mengakses laporan ini.',
            ], 403);
        }

        $currentYear = CarbonImmutable::now(config('app.timezone'))->year;
        $validator = Validator::make($request->only('month', 'year'), [
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2006,' . $currentYear],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Sila pilih bulan dan tahun yang sah.',
            ], 422);
        }

        $month = (int) $validator->validated()['month'];
        $year = (int) $validator->validated()['year'];

        try {
            $hasData = FpxTransactionReportQuery::query($type, $year, $month)->exists();

            return response()->json(['has_data' => $hasData]);
        } catch (Throwable $exception) {
            Log::error('FPX B2B/B2C report availability check failed.', [
                'report_type' => $type,
                'month' => $month,
                'year' => $year,
                'exception_class' => get_class($exception),
                'exception_code' => $exception->getCode(),
            ]);

            return response()->json([
                'message' => 'Laporan gagal dijana. Sila cuba lagi.',
            ], 500);
        }
    }

    private function selectionFor(string $type, Request $request): array
    {
        if (! in_array($type, ['b2b', 'b2c'], true)) {
            return [];
        }

        return [
            $type => [
                'month' => $request->input('month'),
                'year' => $request->input('year'),
            ],
        ];
    }

    private function isAuthorized(): bool
    {
        return ReportAccess::allows(auth()->user(), self::PERMISSION);
    }
}
