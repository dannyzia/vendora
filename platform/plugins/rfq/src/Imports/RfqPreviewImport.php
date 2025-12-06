<?php

namespace Botble\Rfq\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithLimit;

class RfqPreviewImport implements ToArray, WithHeadingRow, WithLimit
{
    protected array $data = [];
    protected array $headers = [];

    public function array(array $rows): array
    {
        $this->data = $rows;
        return $rows;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function limit(): int
    {
        return 100; // Preview first 100 rows
    }

    public function headingRow(): int
    {
        return 1;
    }

    /**
     * Validate the data structure
     */
    public function validateStructure(): array
    {
        $errors = [];
        $warnings = [];

        if (empty($this->data)) {
            $errors[] = 'No data found in the file';
            return ['errors' => $errors, 'warnings' => $warnings];
        }

        // Check for required columns
        $firstRow = $this->data[0] ?? [];
        $hasItemName = isset($firstRow['item_name']) || isset($firstRow['name']) || isset($firstRow['product_name']);
        $hasQuantity = isset($firstRow['quantity']) || isset($firstRow['qty']);

        if (!$hasItemName) {
            $errors[] = 'Missing required column: item_name (or name, product_name)';
        }

        if (!$hasQuantity) {
            $errors[] = 'Missing required column: quantity (or qty)';
        }

        // Check for empty rows
        $emptyRows = 0;
        foreach ($this->data as $index => $row) {
            if ($this->isEmptyRow($row)) {
                $emptyRows++;
            }
        }

        if ($emptyRows > 0) {
            $warnings[] = "{$emptyRows} empty rows will be skipped";
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Check if a row is empty
     */
    protected function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (!empty(trim((string) $value))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get column mapping suggestions
     */
    public function getColumnMapping(): array
    {
        $firstRow = $this->data[0] ?? [];
        $keys = array_keys($firstRow);

        $mapping = [
            'item_name' => null,
            'quantity' => null,
            'item_code' => null,
            'description' => null,
            'unit' => null,
            'estimated_price' => null,
            'specifications' => null,
        ];

        foreach ($keys as $key) {
            $normalizedKey = strtolower(str_replace([' ', '_', '-'], '', $key));
            
            // Try to auto-map columns
            if (in_array($normalizedKey, ['itemname', 'name', 'productname', 'product'])) {
                $mapping['item_name'] = $key;
            } elseif (in_array($normalizedKey, ['quantity', 'qty', 'amount'])) {
                $mapping['quantity'] = $key;
            } elseif (in_array($normalizedKey, ['itemcode', 'code', 'sku', 'productcode'])) {
                $mapping['item_code'] = $key;
            } elseif (in_array($normalizedKey, ['description', 'desc', 'details'])) {
                $mapping['description'] = $key;
            } elseif (in_array($normalizedKey, ['unit', 'uom', 'unitofmeasure'])) {
                $mapping['unit'] = $key;
            } elseif (in_array($normalizedKey, ['price', 'estimatedprice', 'unitprice', 'cost'])) {
                $mapping['estimated_price'] = $key;
            } elseif (in_array($normalizedKey, ['specifications', 'specs', 'spec', 'technical'])) {
                $mapping['specifications'] = $key;
            }
        }

        return $mapping;
    }

    /**
     * Get statistics about the data
     */
    public function getStatistics(): array
    {
        $totalRows = count($this->data);
        $validRows = 0;
        $emptyRows = 0;
        $totalQuantity = 0;
        $totalValue = 0;

        foreach ($this->data as $row) {
            if ($this->isEmptyRow($row)) {
                $emptyRows++;
                continue;
            }

            $validRows++;

            $qty = $this->extractNumber($row['quantity'] ?? $row['qty'] ?? 0);
            $price = $this->extractNumber($row['estimated_price'] ?? $row['price'] ?? 0);

            $totalQuantity += $qty;
            $totalValue += $qty * $price;
        }

        return [
            'total_rows' => $totalRows,
            'valid_rows' => $validRows,
            'empty_rows' => $emptyRows,
            'total_quantity' => $totalQuantity,
            'estimated_value' => $totalValue,
        ];
    }

    /**
     * Extract numeric value from a cell
     */
    protected function extractNumber($value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        $cleaned = preg_replace('/[^\d.]/', '', (string) $value);
        return is_numeric($cleaned) ? (float) $cleaned : 0;
    }
}
