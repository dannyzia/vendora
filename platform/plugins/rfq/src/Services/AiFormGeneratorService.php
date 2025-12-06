<?php

namespace Botble\Rfq\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

class AiFormGeneratorService
{
    protected string $provider;
    protected ?string $geminiApiKey;
    protected ?string $openRouterApiKey;

    public function __construct()
    {
        $config = config('plugins.rfq.general.ai');
        $this->provider = $config['provider'] ?? 'gemini';
        $this->geminiApiKey = $config['gemini_api_key'];
        $this->openRouterApiKey = $config['openrouter_api_key'];
    }

    /**
     * Parse an XLS/CSV file and extract data
     */
    public function parseSpreadsheet(string $filePath): array
    {
        try {
            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();
            $data = [];
            
            $headers = [];
            $rowIndex = 0;
            
            foreach ($worksheet->getRowIterator() as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(false);
                
                $rowData = [];
                foreach ($cellIterator as $cell) {
                    $rowData[] = $cell->getValue();
                }
                
                if ($rowIndex === 0) {
                    $headers = $rowData;
                } else {
                    if (!empty(array_filter($rowData))) {
                        $data[] = array_combine($headers, $rowData);
                    }
                }
                
                $rowIndex++;
            }
            
            return [
                'headers' => $headers,
                'data' => $data,
                'row_count' => count($data),
            ];
        } catch (\Exception $e) {
            Log::error('Spreadsheet parsing error: ' . $e->getMessage());
            throw new \Exception('Failed to parse spreadsheet: ' . $e->getMessage());
        }
    }

    /**
     * Generate an RFQ form structure using AI based on parsed spreadsheet data
     */
    public function generateFormFromData(array $parsedData, ?string $categoryName = null): array
    {
        $prompt = $this->buildPrompt($parsedData, $categoryName);
        
        try {
            if ($this->provider === 'gemini' && $this->geminiApiKey) {
                return $this->callGemini($prompt);
            } elseif ($this->openRouterApiKey) {
                return $this->callOpenRouter($prompt);
            }
            
            // Fallback to basic form generation
            return $this->generateBasicForm($parsedData);
        } catch (\Exception $e) {
            Log::error('AI form generation error: ' . $e->getMessage());
            return $this->generateBasicForm($parsedData);
        }
    }

    protected function buildPrompt(array $parsedData, ?string $categoryName): string
    {
        $headers = implode(', ', $parsedData['headers'] ?? []);
        $sampleData = json_encode(array_slice($parsedData['data'] ?? [], 0, 3), JSON_PRETTY_PRINT);
        
        return <<<PROMPT
You are an expert in B2B procurement and Request for Quote (RFQ) systems. 
Analyze the following spreadsheet data and generate a structured RFQ form.

Category: {$categoryName}
Spreadsheet Headers: {$headers}
Sample Data (first 3 rows):
{$sampleData}

Generate a JSON response with the following structure:
{
    "title_suggestion": "Suggested RFQ title based on the data",
    "description_suggestion": "A brief description of what is being requested",
    "detected_products": [
        {
            "name": "Product name",
            "quantity": 0,
            "unit": "pieces/kg/meters/etc",
            "specifications": {}
        }
    ],
    "form_fields": [
        {
            "name": "field_name",
            "label": "Human readable label",
            "type": "text|number|select|textarea|date",
            "required": true|false,
            "options": ["for select type"],
            "placeholder": "Placeholder text",
            "validation": "any validation rules"
        }
    ],
    "suggested_specifications": [
        "List of important specifications vendors should provide"
    ],
    "category_suggestion": "Suggested product category if not provided"
}

Important:
1. Identify product-related columns (name, SKU, quantity, size, color, etc.)
2. Create appropriate form fields for procurement (delivery date, payment terms, etc.)
3. Suggest specifications that would be important for vendors to quote on
4. Keep the form user-friendly but comprehensive

Return ONLY valid JSON, no markdown or explanation.
PROMPT;
    }

    protected function callGemini(string $prompt): array
    {
        $model = config('plugins.rfq.general.ai.gemini_model', 'gemini-pro');
        
        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post("https://generativelanguage.googleapis.com/v1/models/{$model}:generateContent?key={$this->geminiApiKey}", [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.3,
                'maxOutputTokens' => 2048,
            ]
        ]);

        if (!$response->successful()) {
            throw new \Exception('Gemini API error: ' . $response->body());
        }

        $result = $response->json();
        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        // Clean up the response (remove markdown code blocks if present)
        $text = preg_replace('/```json\s*|\s*```/', '', $text);
        
        return json_decode($text, true) ?? [];
    }

    protected function callOpenRouter(string $prompt): array
    {
        $model = config('plugins.rfq.general.ai.openrouter_model', 'google/gemini-pro');
        
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->openRouterApiKey,
            'Content-Type' => 'application/json',
            'HTTP-Referer' => config('app.url'),
        ])->post('https://openrouter.ai/api/v1/chat/completions', [
            'model' => $model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => 0.3,
            'max_tokens' => 2048,
        ]);

        if (!$response->successful()) {
            throw new \Exception('OpenRouter API error: ' . $response->body());
        }

        $result = $response->json();
        $text = $result['choices'][0]['message']['content'] ?? '';
        
        // Clean up the response
        $text = preg_replace('/```json\s*|\s*```/', '', $text);
        
        return json_decode($text, true) ?? [];
    }

    /**
     * Fallback basic form generation without AI
     */
    protected function generateBasicForm(array $parsedData): array
    {
        $headers = $parsedData['headers'] ?? [];
        $formFields = [];
        
        foreach ($headers as $header) {
            $fieldName = strtolower(str_replace(' ', '_', trim($header)));
            $fieldType = $this->guessFieldType($header);
            
            $formFields[] = [
                'name' => $fieldName,
                'label' => ucfirst($header),
                'type' => $fieldType,
                'required' => in_array(strtolower($header), ['name', 'product', 'quantity', 'item']),
                'placeholder' => 'Enter ' . strtolower($header),
            ];
        }
        
        // Add standard procurement fields
        $formFields = array_merge($formFields, [
            [
                'name' => 'delivery_date',
                'label' => 'Required Delivery Date',
                'type' => 'date',
                'required' => false,
            ],
            [
                'name' => 'payment_terms',
                'label' => 'Payment Terms',
                'type' => 'select',
                'required' => false,
                'options' => ['Advance', 'COD', 'Net 30', 'Net 60', 'LC'],
            ],
            [
                'name' => 'additional_notes',
                'label' => 'Additional Notes',
                'type' => 'textarea',
                'required' => false,
            ],
        ]);
        
        return [
            'title_suggestion' => 'Request for Quote - ' . ($parsedData['data'][0]['name'] ?? 'Products'),
            'description_suggestion' => 'Quote request for ' . count($parsedData['data']) . ' items',
            'detected_products' => array_map(function ($row) {
                return [
                    'name' => $row['name'] ?? $row['product'] ?? $row['item'] ?? 'Unknown',
                    'quantity' => $row['quantity'] ?? $row['qty'] ?? 1,
                    'unit' => $row['unit'] ?? 'pieces',
                ];
            }, array_slice($parsedData['data'], 0, 10)),
            'form_fields' => $formFields,
            'suggested_specifications' => [
                'Quality standards',
                'Warranty period',
                'Delivery timeline',
                'Packaging requirements',
            ],
        ];
    }

    protected function guessFieldType(string $header): string
    {
        $header = strtolower($header);
        
        if (str_contains($header, 'date') || str_contains($header, 'delivery')) {
            return 'date';
        }
        if (str_contains($header, 'quantity') || str_contains($header, 'qty') || str_contains($header, 'price') || str_contains($header, 'amount')) {
            return 'number';
        }
        if (str_contains($header, 'description') || str_contains($header, 'note') || str_contains($header, 'specification')) {
            return 'textarea';
        }
        
        return 'text';
    }

    /**
     * Generate quote comparison analysis using AI
     */
    public function generateQuoteComparison(array $quotes): array
    {
        if (count($quotes) < 2) {
            return ['error' => 'Need at least 2 quotes to compare'];
        }

        $prompt = $this->buildComparisonPrompt($quotes);
        
        try {
            if ($this->provider === 'gemini' && $this->geminiApiKey) {
                return $this->callGemini($prompt);
            } elseif ($this->openRouterApiKey) {
                return $this->callOpenRouter($prompt);
            }
            
            return $this->generateBasicComparison($quotes);
        } catch (\Exception $e) {
            Log::error('AI comparison error: ' . $e->getMessage());
            return $this->generateBasicComparison($quotes);
        }
    }

    protected function buildComparisonPrompt(array $quotes): string
    {
        $quotesJson = json_encode($quotes, JSON_PRETTY_PRINT);
        
        return <<<PROMPT
Analyze these vendor quotes for an RFQ and provide a comparison:

{$quotesJson}

Generate a JSON response with:
{
    "summary": "Brief overall comparison summary",
    "best_price": {
        "vendor_id": 0,
        "reason": "Why this is the best price"
    },
    "best_value": {
        "vendor_id": 0,
        "reason": "Why this offers best value (considering price, lead time, quality)"
    },
    "comparison_table": [
        {
            "factor": "Price/Lead Time/Quality/etc",
            "winner": "vendor_id",
            "notes": "Explanation"
        }
    ],
    "recommendations": [
        "Recommendation 1",
        "Recommendation 2"
    ],
    "risks": [
        "Any risks to consider"
    ]
}

Return ONLY valid JSON.
PROMPT;
    }

    protected function generateBasicComparison(array $quotes): array
    {
        usort($quotes, fn($a, $b) => $a['total_price'] <=> $b['total_price']);
        
        $lowest = $quotes[0];
        $highest = $quotes[count($quotes) - 1];
        
        return [
            'summary' => sprintf(
                'Received %d quotes. Prices range from %s to %s BDT.',
                count($quotes),
                number_format($lowest['total_price'], 2),
                number_format($highest['total_price'], 2)
            ),
            'best_price' => [
                'vendor_id' => $lowest['store_id'],
                'reason' => 'Lowest total price',
            ],
            'best_value' => [
                'vendor_id' => $lowest['store_id'],
                'reason' => 'Best price among submitted quotes',
            ],
            'comparison_table' => array_map(fn($q) => [
                'vendor_id' => $q['store_id'],
                'price' => $q['total_price'],
                'lead_time' => $q['lead_time_days'] ?? 'Not specified',
            ], $quotes),
            'recommendations' => [
                'Review vendor ratings and past performance',
                'Consider lead time alongside price',
                'Negotiate with top 2-3 vendors',
            ],
        ];
    }
}
