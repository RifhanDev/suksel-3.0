<?php

namespace App\Exports;

use App\Services\FpxTransactionReportQuery;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FpxTransactionReport extends DefaultValueBinder implements
    FromQuery,
    WithMapping,
    WithHeadings,
    WithTitle,
    WithColumnFormatting,
    WithCustomChunkSize,
    WithCustomValueBinder,
    WithStrictNullComparison,
    WithStyles
{
    private const COLUMNS = [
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
    ];

    public function __construct(
        private readonly string $type,
        private readonly int $year,
        private readonly int $month,
    ) {
    }

    public function query(): Builder
    {
        return FpxTransactionReportQuery::query($this->type, $this->year, $this->month);
    }

    public function headings(): array
    {
        return self::COLUMNS;
    }

    public function map($row): array
    {
        return array_map(function (string $column) use ($row) {
            $value = $row->{$column};

            if ($column === 'amount') {
                return $value === null ? null : (float) $value;
            }

            return $value === null ? null : (string) $value;
        }, self::COLUMNS);
    }

    public function title(): string
    {
        return FpxTransactionReportQuery::REPORTS[$this->type]['title'];
    }

    public function columnFormats(): array
    {
        return ['E' => '#,##0.00'];
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->setAutoFilter('A1:W' . $sheet->getHighestRow());

        return [1 => ['font' => ['bold' => true]]];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
