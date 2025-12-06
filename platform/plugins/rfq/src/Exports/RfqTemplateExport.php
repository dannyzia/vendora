<?php

namespace Botble\Rfq\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class RfqTemplateExport implements FromArray, WithHeadings, WithStyles, ShouldAutoSize
{
    public function array(): array
    {
        // Sample data rows
        return [
            [
                'ITEM-001',
                'Office Chair',
                'Ergonomic office chair with lumbar support and adjustable armrests',
                '50',
                'pcs',
                '8500.00',
                'Height adjustable, 360° swivel, mesh back, 5-year warranty'
            ],
            [
                'ITEM-002',
                'Executive Desk',
                'L-shaped executive desk with cable management',
                '25',
                'pcs',
                '25000.00',
                '160x80cm main surface, 120x60cm return, MDF with veneer finish'
            ],
            [
                'ITEM-003',
                'LED Monitor',
                '27-inch Full HD LED Monitor',
                '50',
                'pcs',
                '18000.00',
                'IPS panel, 75Hz, HDMI+VGA, built-in speakers'
            ],
            [
                'ITEM-004',
                'Laptop Stand',
                'Adjustable aluminum laptop stand',
                '50',
                'pcs',
                '1500.00',
                'Fits 10-17 inch laptops, foldable, ventilated'
            ],
            [
                '',
                '← Add your items here',
                '',
                '',
                '',
                '',
                ''
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'item_code',
            'item_name',
            'description',
            'quantity',
            'unit',
            'estimated_price',
            'specifications'
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        // Add instructions in a merged cell above
        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'VENDORA RFQ TEMPLATE - Fill in your items below. Required fields: item_name, quantity');
        
        // Move headings to row 2
        $sheet->insertNewRowBefore(2, 1);
        
        return [
            // Instructions row
            1 => [
                'font' => [
                    'bold' => true,
                    'size' => 12,
                    'color' => ['rgb' => '333333'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'FFF3CD'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                ],
            ],
            // Header row
            2 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F5AB35'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                ],
            ],
            // Sample data rows - lighter background
            '3:6' => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F8F9FA'],
                ],
            ],
            // All cells - borders
            'A:G' => [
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
