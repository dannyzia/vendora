<?php

namespace Botble\Rfq\Exports;

use Botble\Rfq\Models\Rfq;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Illuminate\Support\Collection;

class RfqQuotesComparisonExport implements WithMultipleSheets
{
    protected Rfq $rfq;

    public function __construct(Rfq $rfq)
    {
        $this->rfq = $rfq;
    }

    public function sheets(): array
    {
        $sheets = [];
        
        // First sheet: RFQ Summary
        $sheets[] = new RfqSummarySheet($this->rfq);
        
        // Second sheet: Quotes Comparison
        $sheets[] = new QuotesComparisonSheet($this->rfq);
        
        // Third sheet: Items Detail
        $sheets[] = new RfqItemsSheet($this->rfq);
        
        return $sheets;
    }
}

/**
 * RFQ Summary Sheet
 */
class RfqSummarySheet implements FromCollection, WithHeadings, WithTitle, WithStyles, ShouldAutoSize
{
    protected Rfq $rfq;

    public function __construct(Rfq $rfq)
    {
        $this->rfq = $rfq;
    }

    public function collection(): Collection
    {
        return collect([
            ['RFQ Number', $this->rfq->reference_number],
            ['Title', $this->rfq->title],
            ['Company', $this->rfq->company_name ?? '-'],
            ['Contact Person', $this->rfq->contact_person ?? '-'],
            ['Contact Email', $this->rfq->contact_email ?? '-'],
            ['Contact Phone', $this->rfq->contact_phone ?? '-'],
            ['Category', $this->rfq->category?->name ?? '-'],
            ['Total Items', $this->rfq->items->count()],
            ['Total Quantity', $this->rfq->items->sum('quantity')],
            ['Target Budget', $this->rfq->target_price ? '৳' . number_format($this->rfq->target_price, 2) : '-'],
            ['Status', strtoupper($this->rfq->status->value ?? $this->rfq->status)],
            ['Quotes Received', $this->rfq->quotes->count()],
            ['Created', $this->rfq->created_at->format('M d, Y H:i')],
            ['Deadline', $this->rfq->required_by?->format('M d, Y') ?? 'No deadline'],
            ['Expires', $this->rfq->expires_at?->format('M d, Y H:i') ?? '-'],
        ]);
    }

    public function headings(): array
    {
        return ['Field', 'Value'];
    }

    public function title(): string
    {
        return 'RFQ Summary';
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E8E8E8'],
                ],
            ],
            'A' => ['font' => ['bold' => true]],
        ];
    }
}

/**
 * Quotes Comparison Sheet
 */
class QuotesComparisonSheet implements FromCollection, WithHeadings, WithTitle, WithStyles, ShouldAutoSize
{
    protected Rfq $rfq;

    public function __construct(Rfq $rfq)
    {
        $this->rfq = $rfq;
    }

    public function collection(): Collection
    {
        return $this->rfq->quotes()
            ->with('store')
            ->orderBy('total_price')
            ->get()
            ->map(function ($quote) {
                return [
                    $quote->store?->name ?? 'Unknown',
                    $quote->store?->customer?->email ?? '-',
                    number_format($quote->unit_price, 2),
                    number_format($quote->total_price, 2),
                    $quote->shipping_cost ? number_format($quote->shipping_cost, 2) : 'Free',
                    $quote->total_price + ($quote->shipping_cost ?? 0),
                    $quote->lead_time_days ? $quote->lead_time_days . ' days' : '-',
                    $quote->quantity_available ?? '-',
                    $quote->valid_until?->format('M d, Y') ?? '-',
                    strtoupper($quote->status),
                    $quote->notes ?? '-',
                ];
            });
    }

    public function headings(): array
    {
        return [
            'Vendor',
            'Email',
            'Unit Price (৳)',
            'Total Price (৳)',
            'Shipping (৳)',
            'Grand Total (৳)',
            'Lead Time',
            'Qty Available',
            'Valid Until',
            'Status',
            'Notes',
        ];
    }

    public function title(): string
    {
        return 'Quotes Comparison';
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '5FAD56'],
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            // Highlight lowest price row (row 2 after header)
            2 => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E8F5E9'],
                ],
            ],
        ];
    }
}

/**
 * RFQ Items Sheet
 */
class RfqItemsSheet implements FromCollection, WithHeadings, WithTitle, WithStyles, ShouldAutoSize
{
    protected Rfq $rfq;

    public function __construct(Rfq $rfq)
    {
        $this->rfq = $rfq;
    }

    public function collection(): Collection
    {
        return $this->rfq->items()
            ->orderBy('row_number')
            ->get()
            ->map(function ($item) {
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
                ];
            });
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
            'Est. Price (৳)',
            'Specifications',
            'Status',
        ];
    }

    public function title(): string
    {
        return 'RFQ Items';
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4A90A4'],
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
        ];
    }
}
