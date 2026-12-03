<?php

namespace Tests\Unit;

use App\Exports\FpxTransactionReport;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class FpxTransactionReportTest extends TestCase
{
    public function test_export_uses_the_sample_column_order_and_worksheet_names(): void
    {
        $headings = [
            'id', 'number', 'type', 'method', 'amount', 'claimed', 'gateway_message',
            'gateway_response', 'gateway_reference', 'gateway_auth', 'response_code',
            'response_message', 'ip', 'status', 'fpx_job_status', 'cached_data',
            'organization_unit_id', 'vendor_id', 'user_id', 'gateway_id',
            'receipt_generated_at', 'created_at', 'updated_at',
        ];

        $this->assertSame($headings, (new FpxTransactionReport('b2b', 2026, 11))->headings());
        $this->assertSame('B2B', (new FpxTransactionReport('b2b', 2026, 11))->title());
        $this->assertSame('B2C', (new FpxTransactionReport('b2c', 2026, 11))->title());
        $this->assertSame(['E' => '#,##0.00'], (new FpxTransactionReport('b2c', 2026, 11))->columnFormats());
        $this->assertSame(500, (new FpxTransactionReport('b2c', 2026, 11))->chunkSize());
    }

    public function test_b2b_query_uses_fixed_agency_token_and_half_open_month_range(): void
    {
        $query = (new FpxTransactionReport('b2b', 2026, 11))->query();

        $this->assertSame([
            22,
            'fpx',
            'success',
            '%fpx_msgToken: 02%',
            '2026-11-01 00:00:00',
            '2026-12-01 00:00:00',
        ], $query->getBindings());
        $this->assertStringNotContainsString('`gateway_id` = ?', $query->toSql());
    }

    public function test_b2c_query_handles_the_december_year_boundary(): void
    {
        $query = (new FpxTransactionReport('b2c', 2025, 12))->query();
        $bindings = $query->getBindings();

        $this->assertSame('%fpx_msgToken: 01%', $bindings[3]);
        $this->assertSame('2025-12-01 00:00:00', $bindings[4]);
        $this->assertSame('2026-01-01 00:00:00', $bindings[5]);
    }

    public function test_export_preserves_text_as_literal_and_keeps_amount_numeric(): void
    {
        $export = new FpxTransactionReport('b2b', 2026, 11);
        $row = (object) array_fill_keys($export->headings(), null);
        $row->id = '000123';
        $row->amount = '25.10';
        $row->gateway_response = '=1+1';

        $mapped = $export->map($row);
        $this->assertSame('000123', $mapped[0]);
        $this->assertSame(25.1, $mapped[4]);
        $this->assertSame('=1+1', $mapped[7]);

        $sheet = (new Spreadsheet())->getActiveSheet();
        $cell = $sheet->getCell('A1');
        $this->assertTrue($export->bindValue($cell, '=1+1'));
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        $this->assertSame('=1+1', $cell->getValue());
    }
}
