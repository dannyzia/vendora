<?php

namespace Botble\Rfq\Exports;

use Botble\Rfq\Models\Rfq;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class RfqExport implements FromCollection, WithHeadings, WithMapping, WithTitle, WithStyles, ShouldAutoSize
{
    protected Rfq $rfq;

    public function __construct(Rfq $rfq)
    {
        $this->rfq = $rfq;
    }

    public function collection()
    {
        return $this->rfq->items()->orderBy('row_number')->get();
    }

    public function headings(): array
    {
        return [
            'Row #',
            'Item Code',
            'Item Name',
            'Description',
            'Quantity',
            'Unit',
            'Estimated Price (৳)',
            'Specifications',
            'Status',
            'Rejection Reason',
            'AI Corrected',
        ];
    }

    public function map($item): array
    {
        return [
            $item->row_number,
            $item->item_code ?? '-',
            $item->item_name,
            $item->description ?? '-',
            number_format($item->quantity, 2),
            $item->unit,
            $item->estimated_price ? number_format($item->estimated_price, 2) : '-',
            $item->specifications ?? '-',
            strtoupper($item->status),
            $item->rejection_reason ?? '-',
            $item->ai_corrected ? 'Yes (' . ($item->ai_changes_made ?? 'auto-fix') . ')' : 'No',
        ];
    }

    public function title(): string
    {
        return $this->rfq->reference_number;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            // Header row styling
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4A90A4'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                ],
            ],
            // All cells
            'A:K' => [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'DDDDDD'],
                    ],
                ],
            ],
        ];
    }
}
