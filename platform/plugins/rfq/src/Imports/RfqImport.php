<?php

namespace Botble\Rfq\Imports;

use Botble\Rfq\Models\RfqItem;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Validators\Failure;
use Throwable;

class RfqImport implements 
    ToModel, 
    WithHeadingRow, 
    WithValidation, 
    SkipsOnError, 
    SkipsOnFailure,
    WithBatchInserts,
    WithChunkReading
{
    protected int $rfqId;
    protected array $errors = [];
    protected int $rowNumber = 1;
    protected int $importedCount = 0;

    public function __construct(int $rfqId)
    {
        $this->rfqId = $rfqId;
    }

    public function model(array $row): ?RfqItem
    {
        $this->rowNumber++;

        // Skip empty rows
        if (empty($row['item_name']) && empty($row['quantity'])) {
            return null;
        }

        $this->importedCount++;

        return new RfqItem([
            'rfq_id'           => $this->rfqId,
            'item_code'        => $row['item_code'] ?? null,
            'item_name'        => $row['item_name'],
            'description'      => $row['description'] ?? null,
            'quantity'         => $this->cleanNumber($row['quantity']),
            'unit'             => $row['unit'] ?? 'pcs',
            'estimated_price'  => $this->cleanNumber($row['estimated_price'] ?? null),
            'specifications'   => $row['specifications'] ?? null,
            'status'           => RfqItem::STATUS_PENDING,
            'row_number'       => $this->rowNumber,
        ]);
    }

    /**
     * Clean and parse numeric values
     */
    protected function cleanNumber($value): ?float
    {
        if (empty($value)) {
            return null;
        }

        // Remove currency symbols, commas, spaces
        $cleaned = preg_replace('/[^\d.]/', '', (string) $value);
        
        return is_numeric($cleaned) ? (float) $cleaned : null;
    }

    public function rules(): array
    {
        return [
            'item_name' => 'required|string|max:255',
            'quantity' => 'required|numeric|min:0.01',
            'unit' => 'nullable|string|max:50',
            'estimated_price' => 'nullable|numeric|min:0',
            'item_code' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:5000',
            'specifications' => 'nullable|string|max:5000',
        ];
    }

    public function customValidationMessages(): array
    {
        return [
            'item_name.required' => 'Item name is required',
            'item_name.max' => 'Item name cannot exceed 255 characters',
            'quantity.required' => 'Quantity is required',
            'quantity.numeric' => 'Quantity must be a number',
            'quantity.min' => 'Quantity must be greater than 0',
            'estimated_price.numeric' => 'Estimated price must be a number',
            'estimated_price.min' => 'Estimated price cannot be negative',
        ];
    }

    public function onError(Throwable $e): void
    {
        $this->errors[] = [
            'row' => $this->rowNumber,
            'error' => $e->getMessage(),
            'type' => 'exception'
        ];
    }

    public function onFailure(Failure ...$failures): void
    {
        foreach ($failures as $failure) {
            $this->errors[] = [
                'row' => $failure->row(),
                'attribute' => $failure->attribute(),
                'errors' => $failure->errors(),
                'values' => $failure->values(),
                'type' => 'validation'
            ];
        }
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getRowCount(): int
    {
        return $this->rowNumber - 1; // Subtract header row
    }

    public function batchSize(): int
    {
        return 500;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function headingRow(): int
    {
        return 1;
    }
}
