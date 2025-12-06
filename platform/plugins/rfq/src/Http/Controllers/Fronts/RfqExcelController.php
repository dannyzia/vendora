<?php

namespace Botble\Rfq\Http\Controllers\Fronts;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Rfq\Enums\RfqStatusEnum;
use Botble\Rfq\Exports\RfqExport;
use Botble\Rfq\Exports\RfqQuotesComparisonExport;
use Botble\Rfq\Exports\RfqTemplateExport;
use Botble\Rfq\Imports\RfqImport;
use Botble\Rfq\Imports\RfqPreviewImport;
use Botble\Rfq\Models\Rfq;
use Botble\Rfq\Models\RfqItem;
use Botble\Rfq\Services\AiFormGeneratorService;
use Botble\Rfq\Services\SmartRfqImporter;
use Botble\SeoHelper\Facades\SeoHelper;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class RfqExcelController extends Controller
{
    public function __construct(
        protected AiFormGeneratorService $aiService,
        protected SmartRfqImporter $smartImporter
    ) {}

    /**
     * Download RFQ Excel template
     */
    public function downloadTemplate()
    {
        return Excel::download(new RfqTemplateExport, 'Vendora_RFQ_Template.xlsx');
    }

    /**
     * Show upload form
     */
    public function uploadForm()
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('Upload RFQ - Excel/CSV');

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQs'), route('public.rfq.index'))
            ->add(__('Upload RFQ'));

        $categories = ProductCategory::query()->where('status', 'published')->get();

        return Theme::scope('rfq.upload', compact('categories'))->render();
    }

    /**
     * Preview uploaded file
     */
    public function preview(Request $request, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv|max:10240',
            'company_name' => 'required|string|max:255',
            'title' => 'required|string|max:255',
            'category_id' => 'required|exists:ec_product_categories,id',
            'contact_person' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:100',
            'required_by' => 'nullable|date|after:today',
        ]);

        try {
            $file = $request->file('file');
            $filename = time() . '_' . $file->getClientOriginalName();
            $path = $file->storeAs('temp-rfq-uploads', $filename, 'local');

            // Preview import
            $import = new RfqPreviewImport();
            Excel::import($import, storage_path('app/' . $path));
            
            $rows = $import->getData();
            $validation = $import->validateStructure();
            $statistics = $import->getStatistics();
            $columnMapping = $import->getColumnMapping();

            // Store in session for confirmation
            session([
                'rfq_preview_data' => [
                    'company_name' => $request->company_name,
                    'title' => $request->title,
                    'category_id' => $request->category_id,
                    'contact_person' => $request->contact_person,
                    'contact_email' => $request->contact_email,
                    'contact_phone' => $request->contact_phone,
                    'required_by' => $request->required_by,
                    'description' => $request->description,
                    'target_price' => $request->target_price,
                    'delivery_location' => $request->delivery_location,
                    'file_path' => $path,
                    'original_filename' => $file->getClientOriginalName(),
                ]
            ]);

            // If there are validation errors, return them
            if (!empty($validation['errors'])) {
                Storage::disk('local')->delete($path);
                session()->forget('rfq_preview_data');
                
                return $response
                    ->setError()
                    ->setMessage('File validation failed: ' . implode(', ', $validation['errors']));
            }

            SeoHelper::setTitle('Preview RFQ Upload');

            $formData = $request->all();
            $category = ProductCategory::find($request->category_id);

            return Theme::scope('rfq.preview', compact(
                'rows', 
                'statistics', 
                'validation', 
                'columnMapping',
                'formData',
                'category'
            ))->render();

        } catch (\Exception $e) {
            return $response->setError()->setMessage('Error processing file: ' . $e->getMessage());
        }
    }

    /**
     * Confirm and store RFQ
     */
    public function store(Request $request, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $previewData = session('rfq_preview_data');
        if (!$previewData || !isset($previewData['file_path'])) {
            return redirect()->route('public.rfq.upload')
                ->with('error', 'Session expired. Please upload the file again.');
        }

        DB::beginTransaction();

        try {
            // Create RFQ
            $rfq = Rfq::create([
                'title' => $previewData['title'],
                'description' => $previewData['description'] ?? null,
                'customer_id' => $customer->id,
                'company_name' => $previewData['company_name'],
                'contact_person' => $previewData['contact_person'],
                'contact_email' => $previewData['contact_email'],
                'contact_phone' => $previewData['contact_phone'],
                'category_id' => $previewData['category_id'],
                'original_file' => $previewData['file_path'],
                'original_filename' => $previewData['original_filename'],
                'target_price' => $previewData['target_price'] ?? null,
                'delivery_location' => $previewData['delivery_location'] ?? null,
                'required_by' => $previewData['required_by'] ?? null,
                'status' => RfqStatusEnum::DRAFT,
            ]);

            // Use Smart Importer with AI fallback for error recovery
            $importResult = $this->smartImporter->import(
                storage_path('app/' . $previewData['file_path']),
                $rfq->id
            );

            // Move file to permanent storage
            $permanentPath = 'rfq-files/' . $rfq->reference_number . '_' . $previewData['original_filename'];
            Storage::disk('public')->put(
                $permanentPath,
                Storage::disk('local')->get($previewData['file_path'])
            );
            Storage::disk('local')->delete($previewData['file_path']);
            
            $rfq->update(['original_file' => $permanentPath]);

            // Try AI processing for form generation
            try {
                $parsedData = [];
                foreach ($rfq->items as $item) {
                    $parsedData[] = [
                        'item_code' => $item->item_code,
                        'item_name' => $item->item_name,
                        'description' => $item->description,
                        'quantity' => $item->quantity,
                        'unit' => $item->unit,
                        'estimated_price' => $item->estimated_price,
                        'specifications' => $item->specifications,
                    ];
                }
                
                $rfq->update(['parsed_data' => $parsedData]);

                $categoryName = $rfq->category?->name;
                if ($categoryName) {
                    $aiForm = $this->aiService->generateFormFromData($parsedData, $categoryName);
                    $rfq->update(['ai_generated_form' => $aiForm]);
                }
            } catch (\Exception $e) {
                \Log::warning('RFQ AI processing skipped: ' . $e->getMessage());
            }

            // Clear session
            session()->forget('rfq_preview_data');

            DB::commit();

            // Build success message based on import method
            $message = $this->buildImportMessage($importResult);

            // Store AI corrections for display
            if (!empty($importResult['ai_corrections'])) {
                session(['rfq_ai_corrections' => $importResult['ai_corrections']]);
            }
            if (!empty($importResult['remaining_errors'])) {
                session(['rfq_import_errors' => $importResult['remaining_errors']]);
            }

            return $response
                ->setNextUrl(route('public.rfq.show', $rfq->reference_number))
                ->setMessage($message);

        } catch (\Exception $e) {
            DB::rollBack();

            if (isset($previewData['file_path'])) {
                Storage::disk('local')->delete($previewData['file_path']);
            }
            session()->forget('rfq_preview_data');

            return $response->setError()->setMessage('Error saving RFQ: ' . $e->getMessage());
        }
    }

    /**
     * Build import message based on result
     */
    protected function buildImportMessage(array $result): string
    {
        $totalImported = ($result['rows_imported'] ?? 0) + ($result['ai_fixed_rows'] ?? 0);
        
        if ($result['method'] === 'traditional') {
            return "✅ RFQ created successfully! {$totalImported} items imported.";
        }
        
        if ($result['method'] === 'hybrid') {
            $msg = "✅ RFQ created successfully!\n";
            $msg .= "• {$result['rows_imported']} items imported normally\n";
            $msg .= "• {$result['ai_fixed_rows']} items fixed by AI\n";
            
            if (($result['failed_rows'] ?? 0) > 0) {
                $msg .= "• ⚠️ {$result['failed_rows']} items could not be imported";
            }
            
            return $msg;
        }
        
        if ($result['method'] === 'ai_only') {
            return "✅ RFQ imported with AI assistance. {$result['ai_fixed_rows']} items processed.";
        }
        
        return "✅ RFQ created successfully!";
    }

    /**
     * Export RFQ items to Excel
     */
    public function exportItems(string $referenceNumber)
    {
        $rfq = Rfq::where('reference_number', $referenceNumber)->firstOrFail();
        
        // Check access
        $customer = auth('customer')->user();
        if ($customer && $rfq->customer_id !== $customer->id) {
            // Vendor access check
            if (!$customer->is_vendor) {
                abort(403);
            }
        }

        return Excel::download(
            new RfqExport($rfq), 
            $rfq->reference_number . '_items.xlsx'
        );
    }

    /**
     * Export RFQ with quotes comparison
     */
    public function exportComparison(string $referenceNumber)
    {
        $rfq = Rfq::where('reference_number', $referenceNumber)
            ->with(['items', 'quotes.store', 'category'])
            ->firstOrFail();
        
        // Only owner can export comparison
        $customer = auth('customer')->user();
        if (!$customer || $rfq->customer_id !== $customer->id) {
            abort(403);
        }

        return Excel::download(
            new RfqQuotesComparisonExport($rfq), 
            $rfq->reference_number . '_comparison.xlsx'
        );
    }

    /**
     * Bulk approve items
     */
    public function bulkApprove(Request $request, string $referenceNumber, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $itemIds = $request->input('item_ids', []);
        if (empty($itemIds)) {
            return $response->setError()->setMessage('No items selected.');
        }

        RfqItem::whereIn('id', $itemIds)
            ->where('rfq_id', $rfq->id)
            ->update(['status' => RfqItem::STATUS_APPROVED]);

        return $response->setMessage(count($itemIds) . ' items approved successfully!');
    }

    /**
     * Bulk reject items
     */
    public function bulkReject(Request $request, string $referenceNumber, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $request->validate([
            'item_ids' => 'required|array',
            'rejection_reason' => 'required|string|max:500',
        ]);

        RfqItem::whereIn('id', $request->item_ids)
            ->where('rfq_id', $rfq->id)
            ->update([
                'status' => RfqItem::STATUS_REJECTED,
                'rejection_reason' => $request->rejection_reason,
            ]);

        return $response->setMessage(count($request->item_ids) . ' items rejected.');
    }

    /**
     * Update single item
     */
    public function updateItem(Request $request, int $itemId, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $item = RfqItem::with('rfq')->findOrFail($itemId);
        
        if ($item->rfq->customer_id !== $customer->id) {
            return $response->setError()->setMessage('Access denied.');
        }

        $request->validate([
            'item_name' => 'required|string|max:255',
            'quantity' => 'required|numeric|min:0.01',
            'unit' => 'nullable|string|max:50',
            'estimated_price' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'specifications' => 'nullable|string',
        ]);

        $item->update($request->only([
            'item_name', 'quantity', 'unit', 'estimated_price', 'description', 'specifications'
        ]));

        return $response->setMessage('Item updated successfully!');
    }

    /**
     * Delete single item
     */
    public function deleteItem(int $itemId, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (!$customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $item = RfqItem::with('rfq')->findOrFail($itemId);
        
        if ($item->rfq->customer_id !== $customer->id) {
            return $response->setError()->setMessage('Access denied.');
        }

        $item->delete();

        return $response->setMessage('Item deleted successfully!');
    }
}
