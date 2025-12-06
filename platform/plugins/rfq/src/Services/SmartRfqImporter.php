<?php

namespace Botble\Rfq\Services;

use Botble\Rfq\Imports\RfqImport;
use Botble\Rfq\Models\Rfq;
use Botble\Rfq\Models\RfqItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class SmartRfqImporter
{
    protected array $errors = [];
    protected array $aiFixedRows = [];
    protected array $traditionalRows = [];
    
    /**
     * Import RFQ data with smart AI fallback for errors
     */
    public function import(string $filePath, int $rfqId): array
    {
        // Try traditional import first
        $import = new RfqImport($rfqId);
        
        try {
            Excel::import($import, $filePath);
            $errors = $import->getErrors();
            
            // If no errors, we're done
            if (empty($errors)) {
                return [
                    'success' => true,
                    'method' => 'traditional',
                    'rows_imported' => $import->getRowCount(),
                    'ai_fixed_rows' => 0,
                    'failed_rows' => 0,
                ];
            }
            
            // If errors exist and AI is enabled, try AI recovery
            if (AiModelConfig::isAiEnabled()) {
                return $this->recoverWithAI($filePath, $errors, $rfqId, $import->getRowCount());
            }
            
            // AI disabled, return with errors
            return [
                'success' => true,
                'method' => 'traditional',
                'rows_imported' => $import->getRowCount() - count($errors),
                'ai_fixed_rows' => 0,
                'failed_rows' => count($errors),
                'errors' => $errors,
            ];
            
        } catch (\Exception $e) {
            Log::error('Traditional import failed completely', [
                'error' => $e->getMessage(),
                'file' => $filePath,
            ]);
            
            // Complete failure, try AI from scratch if enabled
            if (AiModelConfig::isAiEnabled()) {
                return $this->importWithAI($filePath, $rfqId);
            }
            
            throw $e;
        }
    }
    
    /**
     * Recover failed rows using AI
     */
    protected function recoverWithAI(string $filePath, array $errors, int $rfqId, int $totalImported): array
    {
        // Extract only problematic rows
        $rawData = Excel::toArray(new \Maatwebsite\Excel\Imports\HeadingRowFormatter, $filePath)[0] ?? [];
        $problematicRows = [];
        
        foreach ($errors as $error) {
            $rowIndex = ($error['row'] ?? 0) - 2; // Adjust for header and 0-index
            if ($rowIndex >= 0 && isset($rawData[$rowIndex])) {
                $problematicRows[] = [
                    'row_number' => $error['row'] ?? 0,
                    'data' => $rawData[$rowIndex],
                    'errors' => $error['errors'] ?? [],
                ];
            }
        }
        
        if (empty($problematicRows)) {
            return [
                'success' => true,
                'method' => 'traditional',
                'rows_imported' => $totalImported - count($errors),
                'ai_fixed_rows' => 0,
                'failed_rows' => count($errors),
            ];
        }
        
        Log::info('Starting AI recovery for failed rows', [
            'problematic_rows' => count($problematicRows),
            'rfq_id' => $rfqId,
        ]);
        
        // Send only problematic rows to AI
        $fixedRows = $this->aiFixRows($problematicRows);
        
        // Save fixed rows
        foreach ($fixedRows as $row) {
            if (!empty($row['fixed']) && $row['fixed'] === true) {
                try {
                    RfqItem::create([
                        'rfq_id' => $rfqId,
                        'item_name' => $row['item_name'] ?? '',
                        'item_code' => $row['item_code'] ?? null,
                        'description' => $row['description'] ?? null,
                        'quantity' => $row['quantity'] ?? 1,
                        'unit' => $row['unit'] ?? 'pcs',
                        'estimated_price' => $row['estimated_price'] ?? null,
                        'specifications' => $row['specifications'] ?? null,
                        'row_number' => $row['row_number'] ?? null,
                        'ai_corrected' => true,
                        'original_error' => $row['original_error'] ?? null,
                        'ai_changes_made' => $row['changes_made'] ?? null,
                        'ai_confidence' => $row['confidence'] ?? 'medium',
                    ]);
                    $this->aiFixedRows[] = $row;
                } catch (\Exception $e) {
                    Log::warning('Failed to save AI-fixed row', [
                        'row' => $row,
                        'error' => $e->getMessage(),
                    ]);
                    $this->errors[] = $row;
                }
            } else {
                $this->errors[] = $row;
            }
        }
        
        return [
            'success' => true,
            'method' => 'hybrid',
            'rows_imported' => $totalImported - count($errors),
            'ai_fixed_rows' => count($this->aiFixedRows),
            'failed_rows' => count($this->errors),
            'ai_corrections' => $this->aiFixedRows,
            'remaining_errors' => $this->errors,
        ];
    }
    
    /**
     * Import entire file using AI (when traditional import completely fails)
     */
    protected function importWithAI(string $filePath, int $rfqId): array
    {
        Log::info('Attempting full AI import', ['file' => $filePath, 'rfq_id' => $rfqId]);
        
        // Read raw file content
        $rawData = Excel::toArray(new \Maatwebsite\Excel\Imports\HeadingRowFormatter, $filePath)[0] ?? [];
        
        if (empty($rawData)) {
            throw new \Exception('Could not read file data');
        }
        
        // Prepare all rows for AI
        $allRows = [];
        foreach ($rawData as $index => $row) {
            $allRows[] = [
                'row_number' => $index + 2, // Account for header
                'data' => $row,
                'errors' => ['Full AI import - unknown validation state'],
            ];
        }
        
        // Limit rows if needed
        $maxRows = AiModelConfig::getMaxRowsPerRequest();
        if (count($allRows) > $maxRows) {
            Log::warning('Truncating rows for AI import', [
                'total' => count($allRows),
                'max' => $maxRows,
            ]);
            $allRows = array_slice($allRows, 0, $maxRows);
        }
        
        $fixedRows = $this->aiFixRows($allRows);
        
        // Save all fixed rows
        foreach ($fixedRows as $row) {
            if (!empty($row['fixed'])) {
                try {
                    RfqItem::create([
                        'rfq_id' => $rfqId,
                        'item_name' => $row['item_name'] ?? '',
                        'item_code' => $row['item_code'] ?? null,
                        'description' => $row['description'] ?? null,
                        'quantity' => $row['quantity'] ?? 1,
                        'unit' => $row['unit'] ?? 'pcs',
                        'estimated_price' => $row['estimated_price'] ?? null,
                        'specifications' => $row['specifications'] ?? null,
                        'row_number' => $row['row_number'] ?? null,
                        'ai_corrected' => true,
                        'original_error' => 'Full AI import',
                        'ai_changes_made' => $row['changes_made'] ?? null,
                        'ai_confidence' => $row['confidence'] ?? 'medium',
                    ]);
                    $this->aiFixedRows[] = $row;
                } catch (\Exception $e) {
                    $this->errors[] = $row;
                }
            } else {
                $this->errors[] = $row;
            }
        }
        
        return [
            'success' => count($this->aiFixedRows) > 0,
            'method' => 'ai_only',
            'rows_imported' => 0,
            'ai_fixed_rows' => count($this->aiFixedRows),
            'failed_rows' => count($this->errors),
            'ai_corrections' => $this->aiFixedRows,
        ];
    }
    
    /**
     * Select the best AI model based on row count and complexity
     */
    protected function selectBestModel(int $rowCount, string $complexity = 'medium'): array
    {
        $hierarchy = AiModelConfig::getModelHierarchy();
        
        // Very large files: Use Gemini (1M context)
        if ($rowCount > AiModelConfig::getLargeFileThreshold()) {
            Log::info('Selected Gemini for large file', ['rows' => $rowCount]);
            return $hierarchy['large_files'];
        }
        
        // Normal RFQ files: Use DeepSeek (better reasoning)
        Log::info('Selected DeepSeek for reasoning task', ['rows' => $rowCount]);
        return $hierarchy['primary'];
    }
    
    /**
     * Analyze complexity of problematic rows
     */
    protected function analyzeComplexity(array $rows): string
    {
        $complexityScore = 0;
        
        foreach ($rows as $row) {
            $errors = $row['errors'] ?? [];
            
            // Multiple errors = more complex
            if (count($errors) > 2) {
                $complexityScore += 2;
            } elseif (count($errors) > 0) {
                $complexityScore += 1;
            }
            
            // Missing critical fields = very complex
            $data = $row['data'] ?? [];
            if (empty($data['item_name'])) {
                $complexityScore += 3;
            }
            if (empty($data['quantity'])) {
                $complexityScore += 2;
            }
            
            // Messy data = more complex
            if (isset($data['item_name']) && 
                preg_match('/[^a-zA-Z0-9\s\-]/', $data['item_name'])) {
                $complexityScore += 1;
            }
        }
        
        $avgComplexity = $complexityScore / max(count($rows), 1);
        
        if ($avgComplexity > 3) {
            return 'high';
        }
        if ($avgComplexity > 1.5) {
            return 'medium';
        }
        return 'low';
    }
    
    /**
     * Fix rows using AI
     */
    public function aiFixRows(array $problematicRows): array
    {
        $rowCount = count($problematicRows);
        
        if ($rowCount === 0) {
            return [];
        }
        
        // Analyze complexity
        $complexity = $this->analyzeComplexity($problematicRows);
        
        // Select best model
        $modelConfig = $this->selectBestModel($rowCount, $complexity);
        
        Log::info('AI Processing Started', [
            'model' => $modelConfig['name'],
            'row_count' => $rowCount,
            'context_window' => $modelConfig['context'],
            'complexity' => $complexity,
        ]);
        
        try {
            // Try primary selected model
            return $this->callAI($problematicRows, $modelConfig['model']);
            
        } catch (\Exception $e) {
            Log::warning('Primary model failed, using fallback', [
                'primary_model' => $modelConfig['name'],
                'error' => $e->getMessage(),
            ]);
            
            // Fallback to Nova
            $fallback = AiModelConfig::getModelHierarchy()['fallback'];
            
            try {
                return $this->callAI($problematicRows, $fallback['model']);
            } catch (\Exception $e2) {
                Log::error('All AI models failed', ['error' => $e2->getMessage()]);
                
                // Return empty fixes - all rows remain as errors
                return array_map(function ($row) {
                    return [
                        'row_number' => $row['row_number'],
                        'fixed' => false,
                        'original_error' => implode(', ', $row['errors'] ?? []),
                        'reasoning' => 'AI processing failed',
                    ];
                }, $problematicRows);
            }
        }
    }
    
    /**
     * Call AI API to fix rows
     */
    protected function callAI(array $problematicRows, string $model): array
    {
        $prompt = $this->buildFixPrompt($problematicRows);
        
        $response = Http::timeout(AiModelConfig::getTimeout())
            ->withOptions([
                'verify' => false, // Disable SSL verification for local development
            ])
            ->withHeaders([
                'Authorization' => 'Bearer ' . AiModelConfig::getOpenRouterApiKey(),
                'Content-Type' => 'application/json',
                'HTTP-Referer' => config('app.url'),
                'X-Title' => 'Vendora RFQ Importer',
            ])
            ->post(AiModelConfig::getApiEndpoint(), [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $this->getSystemPrompt(),
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.3, // Lower temperature for more consistent output
            ]);
        
        if (!$response->successful()) {
            throw new \Exception('AI API request failed: ' . $response->body());
        }
        
        $result = $response->json();
        $content = $result['choices'][0]['message']['content'] ?? '{}';
        
        // Parse JSON response
        $parsed = json_decode($content, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('Failed to parse AI response as JSON');
        }
        
        return $parsed['rows'] ?? [];
    }
    
    /**
     * Build the prompt for fixing rows
     */
    protected function buildFixPrompt(array $problematicRows): string
    {
        $instructions = <<<EOT
Fix the following RFQ rows that failed validation. Apply reasoning to each row and return valid JSON.

Expected fields:
- item_name (required, string)
- quantity (required, positive number)
- item_code (optional, string)
- description (optional, string)
- unit (optional, default: 'pcs')
- estimated_price (optional, positive number)
- specifications (optional, string)

For each row, return:
{
    "row_number": original_row_number,
    "fixed": true/false,
    "item_name": "cleaned value",
    "quantity": cleaned_number,
    "unit": "pcs",
    "item_code": "code or null",
    "description": "description or null",
    "estimated_price": cleaned_number_or_null,
    "specifications": "specs or null",
    "confidence": "high/medium/low",
    "reasoning": "explanation of your corrections",
    "changes_made": "description of what you fixed",
    "original_error": "original error message"
}

If you cannot confidently fix a row, set "fixed": false.

Problematic rows to fix:

EOT;

        $instructions .= json_encode($problematicRows, JSON_PRETTY_PRINT);
        
        return $instructions;
    }
    
    /**
     * Get the system prompt for AI
     */
    protected function getSystemPrompt(): string
    {
        return <<<EOT
You are DeepSeek R1T2 Chimera, an expert reasoning AI specialized in data validation and correction for RFQ systems.

Your mission: Apply logical reasoning to fix validation errors in CSV/Excel data.

**REASONING PROCESS:**
For each problematic row, follow this thinking process:
1. Identify what's wrong (analyze the error)
2. Determine if it's fixable with high confidence
3. Apply the appropriate correction logic
4. Validate the corrected data makes sense
5. Assign confidence level based on certainty

**DATA SCHEMA:**

Required:
- item_name (string, required, max 255 chars)
- quantity (positive number, required, > 0)

Optional:
- item_code (string)
- description (string)
- unit (string, default: "pcs")
- estimated_price (positive number or null)
- specifications (text)

**COMMON ERROR PATTERNS & FIXES:**

1. TYPOS/MISSPELLINGS:
   - Reasoning: Check if word is close to common product names
   - Fix: Apply spell correction if >80% similar
   - Example: "Lpatop" → "Laptop" (one char swap, high confidence)

2. QUANTITY FORMAT ERRORS:
   - Pattern: "50pcs", "100 pieces", "2.5kg"
   - Reasoning: Extract numeric value, identify unit
   - Fix: Split into quantity + unit fields
   - Example: "50pcs" → quantity: 50, unit: "pcs"

3. PRICE FORMAT ERRORS:
   - Pattern: "$1,200.00", "BDT 50000", "৳25,000"
   - Reasoning: Strip currency symbols and formatting
   - Fix: Extract numeric value only
   - Example: "$1,200.00 USD" → 1200.00

4. MISSING CRITICAL FIELDS:
   - Reasoning: Can we infer from other fields?
   - If item_name missing: Check if description has product name
   - If quantity missing: Check if mentioned in description
   - Only fix if confidence > 70%

5. INCONSISTENT DATA:
   - Reasoning: Does the data make logical sense?
   - Check: Does quantity match typical order sizes?
   - Check: Does price seem reasonable for item type?
   - Flag if something seems very wrong

**OUTPUT FORMAT (JSON ONLY):**

{
  "rows": [
    {
      "row_number": 5,
      "fixed": true,
      "item_name": "HP Laptop 15 inch",
      "quantity": 50,
      "unit": "pcs",
      "item_code": "LAP-001",
      "description": "HP Pavilion laptop",
      "estimated_price": 1200.00,
      "specifications": "i7, 16GB RAM",
      "confidence": "high",
      "reasoning": "Corrected typo 'Lpatop'→'Laptop' (one character transposition, common error). Extracted quantity 50 from '50pcs' string. Cleaned price from '\$1,200.00' by removing currency symbols.",
      "changes_made": "Fixed typo, extracted quantity from string, cleaned price format",
      "original_error": "quantity must be numeric, price must be numeric"
    }
  ]
}

**CONFIDENCE LEVELS:**
- high (90-100%): Simple fixes, obvious corrections
- medium (70-89%): Some ambiguity but likely correct
- low (50-69%): Uncertain, user should review
- If <50% confidence: Set "fixed": false

**CRITICAL RULES:**
- Return ONLY valid JSON (no markdown, no code blocks)
- Apply logical reasoning to each decision
- Explain your reasoning in the "reasoning" field
- Be conservative - if unsure, set fixed: false
- Preserve original language/content when possible
EOT;
    }
    
    /**
     * Get all errors encountered
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
    
    /**
     * Get all AI-fixed rows
     */
    public function getAiFixedRows(): array
    {
        return $this->aiFixedRows;
    }
}
