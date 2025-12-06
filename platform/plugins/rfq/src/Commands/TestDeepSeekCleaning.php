<?php

namespace Botble\Rfq\Commands;

use Botble\Rfq\Services\SmartRfqImporter;
use Illuminate\Console\Command;

class TestDeepSeekCleaning extends Command
{
    protected $signature = 'rfq:test-ai {--detailed : Show detailed reasoning output}';
    protected $description = 'Test DeepSeek R1T2 Chimera for RFQ data cleaning';

    public function handle(SmartRfqImporter $importer): int
    {
        $this->info("🧪 Testing DeepSeek R1T2 Chimera for RFQ Data Cleaning\n");
        
        $testData = [
            [
                'row_number' => 1,
                'data' => [
                    'item_name' => 'Lpatop HP  Pavilon 15"',
                    'quantity' => '50pcs',
                    'estimated_price' => '$1,200.00 USD',
                    'description' => 'Office laptop with warranty'
                ],
                'errors' => ['quantity must be numeric', 'price must be numeric']
            ],
            [
                'row_number' => 2,
                'data' => [
                    'item_name' => 'Offce Chair  ergnonomic',
                    'quantity' => '100 pieces',
                    'estimated_price' => 'BDT 15,000',
                    'unit' => ''
                ],
                'errors' => ['quantity must be numeric', 'price must be numeric']
            ],
            [
                'row_number' => 3,
                'data' => [
                    'item_name' => '',
                    'quantity' => '20',
                    'description' => 'Dell Monitor 27 inch 4K with USB-C'
                ],
                'errors' => ['item_name is required']
            ],
            [
                'row_number' => 4,
                'data' => [
                    'item_name' => 'Wireless Mose',
                    'quantity' => '200pcs',
                    'estimated_price' => '৳2,500',
                    'description' => 'Logitech wireless mouse'
                ],
                'errors' => ['quantity must be numeric']
            ],
        ];

        try {
            $this->info("⏱️  Processing with DeepSeek R1T2 Chimera...\n");
            $start = microtime(true);
            
            $results = $importer->aiFixRows($testData);
            
            $duration = round(microtime(true) - $start, 2);
            $this->info("✅ Completed in {$duration} seconds\n");
            $this->line(str_repeat('=', 70));
            
            if (empty($results)) {
                $this->warn("No results returned from AI");
                return self::FAILURE;
            }
            
            foreach ($results as $result) {
                $icon = ($result['fixed'] ?? false) ? '✅' : '❌';
                $confIcon = [
                    'high' => '🟢',
                    'medium' => '🟡',
                    'low' => '🟠'
                ][$result['confidence'] ?? 'low'] ?? '⚪';
                
                $this->line("\n{$icon} Row {$result['row_number']} - {$confIcon} " . ($result['confidence'] ?? 'unknown') . " confidence");
                $this->line(str_repeat('-', 70));
                
                if ($result['fixed'] ?? false) {
                    $this->info("  Item: " . ($result['item_name'] ?? 'N/A'));
                    $this->info("  Quantity: " . ($result['quantity'] ?? 'N/A') . " " . ($result['unit'] ?? 'pcs'));
                    $this->info("  Price: " . ($result['estimated_price'] ?? 'N/A'));
                    
                    if ($this->option('detailed')) {
                        $this->line("  Reasoning: " . ($result['reasoning'] ?? 'N/A'));
                    }
                    $this->comment("  Changes: " . ($result['changes_made'] ?? 'N/A'));
                } else {
                    $this->error("  Could not fix: " . ($result['reasoning'] ?? 'Unknown reason'));
                }
            }
            
            $this->line("\n" . str_repeat('=', 70));
            
            $fixed = collect($results)->where('fixed', true)->count();
            $total = count($results);
            $successRate = $total > 0 ? round(($fixed / $total) * 100, 1) : 0;
            
            $this->info("\n📊 Summary:");
            $this->line("  Total Rows: {$total}");
            $this->line("  Fixed: {$fixed}");
            $this->line("  Failed: " . ($total - $fixed));
            $this->line("  Success Rate: {$successRate}%");
            
            return self::SUCCESS;
            
        } catch (\Exception $e) {
            $this->error("\n❌ Error: " . $e->getMessage());
            
            if ($this->option('detailed')) {
                $this->line($e->getTraceAsString());
            }
            
            return self::FAILURE;
        }
    }
}
