<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StudentInvoiceReconciliationExport implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        private string $mode, // 'reconciliation' or 'register'
        private Collection $rows,
        private array $meta = [],
    ) {}

    public function collection(): Collection
    {
        if ($this->mode === 'reconciliation') {
            return $this->rows->map(function (array $row) {
                $invoiceNums = collect($row['invoices'] ?? [])->pluck('number')->implode(', ');
                return [
                    strtoupper(str_replace('_', ' ', (string) ($row['status'] ?? ''))),
                    $row['display_name'] ?? '',
                    $row['student_id'] ?: '',
                    $row['student_number'] ?: '',
                    $row['erp_category'] ?? '',
                    $row['sheet_category'] ?? '',
                    (int) ($row['invoice_count'] ?? 0),
                    $invoiceNums,
                    round((float) ($row['erp_invoiced'] ?? 0), 2),
                    round((float) ($row['sheet_expected'] ?? 0), 2),
                    round((float) ($row['variance'] ?? 0), 2),
                    $row['diagnosis'] ?? '',
                    '', // Verified By / Staff Notes
                ];
            });
        }

        return $this->rows->values()->map(function (array $row, int $idx) {
            $invoiceNums = collect($row['invoices'] ?? [])->pluck('number')->implode(', ');
            return [
                $idx + 1,
                $row['display_name'] ?? '',
                $row['student_id'] ?: '',
                $row['admission_number'] ?: ($row['registration_number'] ?: ''),
                trim(($row['grade'] ?? '') . ' ' . ($row['class_name'] ?? '')),
                $row['residency'] ?? '',
                (int) ($row['invoice_count'] ?? 0),
                $invoiceNums,
                round((float) ($row['total_invoiced'] ?? 0), 2),
                round((float) ($row['total_paid'] ?? 0), 2),
                round((float) ($row['total_balance'] ?? 0), 2),
                '', // Verified By / Staff Notes
            ];
        });
    }

    public function headings(): array
    {
        if ($this->mode === 'reconciliation') {
            return [
                'Status',
                'Student Name (A-Z)',
                'ERP ID',
                'Student #',
                'ERP Category',
                'Sheet Category',
                'ERP Invoice Count',
                'Invoice Numbers',
                'ERP Invoiced ($)',
                'Sheet Expected ($)',
                'Variance (ERP - Sheet) ($)',
                'Diagnosis / Suggested Fix',
                'Verified By / Staff Notes',
            ];
        }

        return [
            '#',
            'Student Name (A-Z)',
            'ERP ID',
            'Admission / Reg #',
            'Class',
            'Category',
            'Invoices Raised',
            'Invoice Numbers',
            'Total Invoiced ($)',
            'Total Paid ($)',
            'Balance ($)',
            'Verified By / Staff Notes',
        ];
    }

    public function title(): string
    {
        return $this->mode === 'reconciliation' ? 'Fee Reconciliation' : 'Invoice Register A-Z';
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
