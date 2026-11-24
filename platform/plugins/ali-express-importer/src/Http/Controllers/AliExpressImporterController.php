<?php

namespace Botble\AliExpressImporter\Http\Controllers;

use Botble\AliExpressImporter\Http\Requests\ImportSingleProductRequest;
use Botble\AliExpressImporter\Importers\AliExpressProductImporter;
use Botble\AliExpressImporter\Models\AliExpressImportLog;
use Botble\AliExpressImporter\Services\AliExpressScraper;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Ecommerce\Models\ProductCategory;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AliExpressImporterController extends BaseController
{
    public function __construct(
        protected AliExpressScraper $scraper,
        protected AliExpressProductImporter $importer
    ) {}

    public function index()
    {
        $this->pageTitle(trans('plugins/ali-express-importer::ali-express-importer.name'));

        $categories = ProductCategory::query()
            ->where('status', 'published')
            ->orderBy('name')
            ->pluck('name', 'id');

        $recentImports = AliExpressImportLog::query()
            ->with('product')
            ->latest()
            ->limit(10)
            ->get();

        return view('plugins/ali-express-importer::index', compact('categories', 'recentImports'));
    }

    public function importSingle(ImportSingleProductRequest $request): BaseHttpResponse
    {
        try {
            $url = $request->input('url');
            $categoryId = $request->input('category_id');

            // Import the product
            $count = $this->importer->handle([
                [
                    'url' => $url,
                    'category_id' => $categoryId,
                ],
            ]);

            if ($count > 0) {
                return $this
                    ->httpResponse()
                    ->setMessage(trans('plugins/ali-express-importer::ali-express-importer.import_success'));
            }

            return $this
                ->httpResponse()
                ->setError()
                ->setMessage(trans('plugins/ali-express-importer::ali-express-importer.import_failed'));
        } catch (Exception $e) {
            Log::error('Import failed: '.$e->getMessage());

            return $this
                ->httpResponse()
                ->setError()
                ->setMessage($e->getMessage());
        }
    }

    public function importManual(Request $request): BaseHttpResponse
    {
        try {
            $title = $request->input('title');
            $price = $request->input('price');
            $categoryId = $request->input('category_id');
            $images = $request->input('images', []);

            if (empty($title) || empty($price) || empty($categoryId)) {
                return $this
                    ->httpResponse()
                    ->setError()
                    ->setMessage('Title, price, and category are required');
            }

            // Import the product directly
            $count = $this->importer->handleSimpleManualImport([
                'title' => $title,
                'price' => (float) $price,
                'sale_price' => $request->input('sale_price') ? (float) $request->input('sale_price') : null,
                'sku' => $request->input('sku'),
                'description' => $request->input('description', ''),
                'images' => is_array($images) ? $images : [],
                'category_id' => $categoryId,
            ]);

            if ($count > 0) {
                return $this
                    ->httpResponse()
                    ->setMessage('Product imported successfully!');
            }

            return $this
                ->httpResponse()
                ->setError()
                ->setMessage('Failed to import product');
        } catch (Exception $e) {
            Log::error('Manual import failed: '.$e->getMessage());

            return $this
                ->httpResponse()
                ->setError()
                ->setMessage($e->getMessage());
        }
    }

    public function preview(Request $request): BaseHttpResponse
    {
        try {
            $url = $request->input('url');

            if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
                return $this
                    ->httpResponse()
                    ->setError()
                    ->setMessage('Invalid URL');
            }

            // Scrape product data
            $productData = $this->scraper->scrapeProduct($url);

            return $this
                ->httpResponse()
                ->setData($productData);
        } catch (Exception $e) {
            return $this
                ->httpResponse()
                ->setError()
                ->setMessage($e->getMessage());
        }
    }

    public function logs()
    {
        $this->pageTitle(trans('plugins/ali-express-importer::ali-express-importer.import_logs'));

        $logs = AliExpressImportLog::query()
            ->with('product')
            ->latest()
            ->paginate(20);

        return view('plugins/ali-express-importer::logs', compact('logs'));
    }
}
