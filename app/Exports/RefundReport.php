<?php

namespace App\Exports;

use App\Services\RefundReportQuery;
use App\Traits\Helper;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RefundReport extends DefaultValueBinder implements
    FromCollection,
    WithMapping,
    WithHeadings,
    WithTitle,
    WithColumnFormatting,
    WithCustomValueBinder,
    WithStrictNullComparison,
    WithStyles
{
    use Helper;

    private int $rowNumber = 0;

    public function __construct(private readonly array $filters)
    {
    }

    public function collection(): Collection
    {
        $rows = RefundReportQuery::rows($this->filters)
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id')
            ->get();

        $references = RefundReportQuery::tenderReferencesFor(
            $rows->pluck('refund_transaction_id')->filter()->unique()->values()->all()
        );

        $rows->each(function ($row) use ($references) {
            $transactionReferences = $references[$row->refund_transaction_id] ?? null;
            $row->official_tender_references = $transactionReferences->official_tender_references ?? null;
            $row->purchase_references = $transactionReferences->purchase_references ?? null;
        });

        return $rows;
    }

    public function headings(): array
    {
        return [
            'Bil.',
            'No. Rujukan Pemulangan Bayaran',
            'Tarikh Permohonan',
            'Nama Syarikat / Pemohon',
            'No. Rujukan Tender / Sebut Harga',
            'No. Rujukan Pembelian',
            'No. Transaksi',
            'No. Resit Bayaran Asal',
            'Amaun Bayaran Asal (RM)',
            'Amaun Pemulangan Bayaran Dimohon (RM)',
            'Status Permohonan',
            'Tarikh Keputusan',
            'Catatan',
        ];
    }

    public function map($row): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            $row->refund_reference ? $this->refundNumGenerator($row->refund_reference) : null,
            $this->excelDate($row->application_date),
            $this->companyAndApplicant($row),
            $row->official_tender_references,
            $row->purchase_references,
            $row->transaction_number,
            $this->receiptNumber($row),
            $row->original_amount === null ? null : (float) $row->original_amount,
            $row->refund_amount === null ? null : (float) $row->refund_amount,
            RefundReportQuery::statusLabel((int) $row->status),
            (int) $row->status === 0 ? null : $this->excelDate($row->decision_date),
            RefundReportQuery::remarkText($row),
        ];
    }

    public function title(): string
    {
        return 'Pemulangan Bayaran';
    }

    public function columnFormats(): array
    {
        return [
            'C' => 'dd/mm/yyyy',
            'I' => '#,##0.00',
            'J' => '#,##0.00',
            'L' => 'dd/mm/yyyy',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $highestRow = max(2, $sheet->getHighestRow());
        $sheet->setAutoFilter('A1:M' . $sheet->getHighestRow());
        $sheet->getStyle('A1:M1')->getFont()->setBold(true);
        $sheet->getColumnDimension('D')->setWidth(38);
        $sheet->getColumnDimension('E')->setWidth(34);
        $sheet->getColumnDimension('F')->setWidth(28);
        $sheet->getColumnDimension('M')->setWidth(55);
        $sheet->getStyle('D2:D' . $highestRow)->getAlignment()->setWrapText(true);
        $sheet->getStyle('E2:F' . $highestRow)->getAlignment()->setWrapText(true);
        $sheet->getStyle('M2:M' . $highestRow)->getAlignment()->setWrapText(true);

        return [];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    private function excelDate(?string $value): ?float
    {
        return $value ? Date::dateTimeToExcel(Carbon::parse($value)) : null;
    }

    private function companyAndApplicant(object $row): string
    {
        $company = $row->company_name ?: '—';
        $applicant = trim((string) ($row->applicant_name ?? ''));

        return $applicant !== '' && $applicant !== $company
            ? $company . "\nPemohon: " . $applicant
            : $company;
    }

    private function receiptNumber(object $row): ?string
    {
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
    }
}
