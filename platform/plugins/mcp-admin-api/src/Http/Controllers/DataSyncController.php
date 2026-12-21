<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Facades\BaseHelper;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\DataSyncDatasets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

/**
 * The admin Tools → Export/Import screens as data.
 *
 * Every dataset the panel offers is served by the same Botble exporter or
 * importer the panel's own controller uses, so a change to a column or a rule
 * moves both surfaces together. The panel streams a file download; a tool call
 * cannot receive a stream, so files travel as base64 with the panel's file name
 * and mime type beside them.
 *
 * Imports write, so they follow the admin write pipeline: Idempotency-Key, a
 * dry_run that only validates, and confirm_large_change before anything live.
 */
class DataSyncController extends Controller
{
    use HandlesAdminWrite;

    /**
     * Largest file a tool call may send or receive, in bytes. Base64 inflates a
     * file by a third, so this is also the cap on the encoded request body.
     */
    protected const MAX_FILE_BYTES = 20 * 1024 * 1024;

    protected const ALLOWED_FORMATS = ['csv', 'xlsx'];

    protected const ALLOWED_IMPORT_EXTENSIONS = ['csv', 'xls', 'xlsx'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * The dataset catalogue: what the panel's tools page lists, with the columns
     * each one exports or expects.
     */
    public function datasets(Request $request): JsonResponse
    {
        $rows = [];

        foreach (DataSyncDatasets::all() as $key => $definition) {
            $available = DataSyncDatasets::isAvailable($definition);

            $rows[] = [
                'key' => $key,
                'label' => $definition['label'],
                'available' => $available,
                'plugin' => $definition['plugin'] ?? null,
                'can_export' => $available && ($definition['exporter'] ?? null) !== null,
                'can_import' => $available && (($definition['importer'] ?? null) !== null || ($definition['importer_manager'] ?? null) !== null),
                'export_permission' => $definition['export_permission'] ?? null,
                'import_permission' => $definition['import_permission'] ?? null,
                'requires_type' => (bool) ($definition['requires_type'] ?? false),
                'options' => array_values((array) ($definition['options'] ?? [])),
            ];
        }

        return response()->json([
            'data' => [
                'datasets' => $rows,
                'formats' => self::ALLOWED_FORMATS,
                'import_extensions' => self::ALLOWED_IMPORT_EXTENSIONS,
                'max_file_bytes' => self::MAX_FILE_BYTES,
            ],
        ]);
    }

    /**
     * Run one dataset's exporter and return the file base64 encoded.
     */
    public function export(Request $request): JsonResponse
    {
        $definition = $this->definitionOrFail($request, 'exporter');

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, $definition['export_permission'] ?? null, 'data_export')) {
            return $denied;
        }

        $validated = $request->validate([
            'dataset' => ['required', 'string'],
            'format' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_FORMATS)],
            'columns' => ['nullable', 'array'],
            'columns.*' => ['required', 'string'],
            'options' => ['nullable', 'array'],
        ]);

        try {
            $exporter = $this->makeExporter($definition, $request);
            $exporter->format($validated['format']);

            if (! empty($validated['columns'])) {
                $exporter->acceptedColumns($validated['columns']);
            }

            $this->applyExporterOptions($definition, $exporter, (array) ($validated['options'] ?? []));
            $this->guardDemoMode();

            $response = $exporter->export();
            $file = $this->fileFromResponse($response);

            if ($file->getSize() > self::MAX_FILE_BYTES) {
                return $this->errorResponse(
                    'export_too_large',
                    sprintf(
                        'The export is %d bytes, above the %d byte tool limit. Narrow it with columns, options or a smaller date range.',
                        $file->getSize(),
                        self::MAX_FILE_BYTES
                    ),
                    413,
                    ['size' => $file->getSize(), 'dataset' => $validated['dataset']]
                );
            }

            return response()->json([
                'data' => [
                    'dataset' => $validated['dataset'],
                    'file_name' => $exporter->getExportFileName(),
                    'format' => $validated['format'],
                    'mime_type' => $this->mimeTypeFor($validated['format']),
                    'size' => $file->getSize(),
                    'encoding' => 'base64',
                    'content' => base64_encode((string) file_get_contents($file->getPathname())),
                ],
            ]);
        } catch (Throwable $exception) {
            BaseHelper::logError($exception);

            return $this->errorResponse('export_failed', $exception->getMessage(), 422);
        }
    }

    /**
     * The example/template file the panel's "download example" button returns.
     */
    public function example(Request $request): JsonResponse
    {
        $definition = $this->definitionOrFail($request, 'importer');

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, $definition['import_permission'] ?? null, 'data_import')) {
            return $denied;
        }

        $validated = $request->validate([
            'dataset' => ['required', 'string'],
            'format' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_FORMATS)],
        ]);

        try {
            $importer = $this->makeImporter($definition, $request);
            $file = $this->fileFromResponse($importer->downloadExample($validated['format']));

            return response()->json([
                'data' => [
                    'dataset' => $validated['dataset'],
                    'file_name' => 'example-'.$validated['dataset'].'.'.$validated['format'],
                    'format' => $validated['format'],
                    'mime_type' => $this->mimeTypeFor($validated['format']),
                    'size' => $file->getSize(),
                    'encoding' => 'base64',
                    'content' => base64_encode((string) file_get_contents($file->getPathname())),
                ],
            ]);
        } catch (Throwable $exception) {
            BaseHelper::logError($exception);

            return $this->errorResponse('example_failed', $exception->getMessage(), 422);
        }
    }

    /**
     * Store a base64 spreadsheet in the import folder so validate/import can read
     * it. The panel's DropZone upload does the same, one chunk at a time.
     */
    public function upload(Request $request): JsonResponse
    {
        $definition = $this->definitionOrFail($request, 'importer');

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        $key = $this->idempotencyKeyOrFail($request, 'data_import');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, $definition['import_permission'] ?? null, 'data_import')) {
            return $denied;
        }

        $validated = $request->validate([
            'dataset' => ['required', 'string'],
            'file_name' => ['required', 'string', 'max:255'],
            'content_base64' => ['required', 'string'],
        ]);

        $contents = base64_decode($validated['content_base64'], true);

        if ($contents === false || $contents === '') {
            return $this->reject(
                $request,
                'data_import',
                null,
                'invalid_file_content',
                'content_base64 is not valid base64.',
                422,
                [],
                $key
            );
        }

        if (strlen($contents) > self::MAX_FILE_BYTES) {
            return $this->reject(
                $request,
                'data_import',
                null,
                'file_too_large',
                sprintf('The file is %d bytes, above the %d byte limit.', strlen($contents), self::MAX_FILE_BYTES),
                413,
                [],
                $key
            );
        }

        $extension = strtolower(pathinfo($validated['file_name'], PATHINFO_EXTENSION));

        if (! in_array($extension, self::ALLOWED_IMPORT_EXTENSIONS, true)) {
            return $this->reject(
                $request,
                'data_import',
                null,
                'unsupported_file_type',
                sprintf('Only %s files are accepted.', implode(', ', self::ALLOWED_IMPORT_EXTENSIONS)),
                422,
                ['extension' => $extension],
                $key
            );
        }

        $storedName = $this->storedFileName($validated['file_name'], $extension);
        $path = $this->storageFolder().'/'.$storedName;

        if (! Storage::disk($this->storageDisk())->put($path, $contents)) {
            return $this->reject(
                $request,
                'data_import',
                null,
                'upload_failed',
                'The file could not be written to the import folder.',
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'data_import', null, $key, false, [], [
            'dataset' => $validated['dataset'],
            'file_name' => $storedName,
            'size' => strlen($contents),
        ]);

        $payload = [
            'dry_run' => false,
            'data' => [
                'dataset' => $validated['dataset'],
                'file_name' => $storedName,
                'size' => strlen($contents),
                'path' => $path,
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Check a stored file against the importer's rules without writing anything.
     */
    public function validateData(Request $request): JsonResponse
    {
        $definition = $this->definitionOrFail($request, 'importer');

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, $definition['import_permission'] ?? null, 'data_import')) {
            return $denied;
        }

        $validated = $request->validate([
            'dataset' => ['required', 'string'],
            'file_name' => ['required', 'string', 'max:255', 'regex:/^[^\/\\\\]+$/', 'not_regex:/\.\./'],
            'offset' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        try {
            $response = $this->makeImporter($definition, $request)->validate(
                $validated['file_name'],
                (int) ($validated['offset'] ?? 0),
                (int) ($validated['limit'] ?? 100),
            );

            return response()->json([
                'data' => [
                    'dataset' => $validated['dataset'],
                    'file_name' => $response->fileName,
                    'total' => $response->total,
                    'offset' => $response->offset,
                    'count' => $response->count,
                    'errors' => $response->errors,
                    'valid' => $response->errors === [],
                ],
            ]);
        } catch (Throwable $exception) {
            return $this->errorResponse('import_validation_failed', $exception->getMessage(), 422);
        }
    }

    /**
     * Run one chunk of an importer. dry_run defaults to true and only validates;
     * a live chunk needs confirm_large_change=true, which the tool never sets on
     * its own.
     */
    public function import(Request $request): JsonResponse
    {
        $definition = $this->definitionOrFail($request, 'importer');

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        $key = $this->idempotencyKeyOrFail($request, 'data_import');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, $definition['import_permission'] ?? null, 'data_import')) {
            return $denied;
        }

        $validated = $request->validate([
            'dataset' => ['required', 'string'],
            'file_name' => ['required', 'string', 'max:255', 'regex:/^[^\/\\\\]+$/', 'not_regex:/\.\./'],
            'offset' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'total' => ['nullable', 'integer', 'min:0'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
            'type' => ['nullable', 'string', 'max:64'],
            'class' => ['nullable', 'string', 'max:255'],
        ]);

        $dryRun = $request->boolean('dry_run', true);
        $offset = (int) ($validated['offset'] ?? 0);
        $limit = (int) ($validated['limit'] ?? 100);

        try {
            $importer = $this->makeImporter($definition, $request);

            if ($dryRun) {
                $check = $importer->validate($validated['file_name'], $offset, $limit);

                $this->auditSuccess($request, 'data_import', null, $key, true, [], [
                    'dataset' => $validated['dataset'],
                    'file_name' => $validated['file_name'],
                    'offset' => $offset,
                ]);

                return response()->json([
                    'dry_run' => true,
                    'before' => ['file_name' => $validated['file_name'], 'offset' => $offset],
                    'after' => null,
                    'data' => [
                        'dataset' => $validated['dataset'],
                        'file_name' => $check->fileName,
                        'total' => $check->total,
                        'offset' => $check->offset,
                        'count' => $check->count,
                        'errors' => $check->errors,
                        'would_import' => max(0, $check->count - count($check->errors)),
                        'imported' => 0,
                    ],
                ]);
            }

            if (! $request->boolean('confirm_large_change', false)) {
                return $this->reject(
                    $request,
                    'data_import',
                    null,
                    'large_change_confirmation_required',
                    'An import creates or overwrites many records. Re-run with dry_run=false and confirm_large_change=true after a human approved it.',
                    422,
                    ['dataset' => $validated['dataset'], 'file_name' => $validated['file_name']],
                    $key
                );
            }

            $this->guardDemoMode();

            $response = $importer->import($validated['file_name'], $offset, $limit);

            $total = (int) ($validated['total'] ?? 0) + $response->imported;

            $this->auditSuccess($request, 'data_import', null, $key, false, [], [
                'dataset' => $validated['dataset'],
                'file_name' => $validated['file_name'],
                'offset' => $response->offset,
                'imported' => $response->imported,
            ]);

            $payload = [
                'dry_run' => false,
                'before' => ['file_name' => $validated['file_name'], 'offset' => $offset],
                'after' => ['offset' => $response->offset, 'imported' => $response->imported],
                'data' => [
                    'dataset' => $validated['dataset'],
                    'file_name' => $validated['file_name'],
                    'offset' => $response->offset,
                    'count' => $response->count,
                    'imported' => $response->imported,
                    'total_imported' => $total,
                    'failures' => $response->failures,
                    'done' => $response->offset <= $offset,
                ],
            ];

            $this->idempotency->put($request, $key, 200, $payload);

            return response()->json($payload);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'data_import',
                null,
                'import_failed',
                $exception->getMessage(),
                422,
                [],
                $key
            );
        }
    }

    /**
     * The bulk import screen for shipping rule items, which is not a
     * data-synchronize importer: it validates with Laravel Excel and writes
     * through ShippingRuleItemImport.
     */
    public function shippingRuleItemsImport(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'shipping_rule_items_import');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule_items_import')) {
            return $denied;
        }

        if (! $this->pluginAvailable('ecommerce')) {
            return $this->errorResponse(
                'dataset_unavailable',
                'The ecommerce plugin is not active on this instance.',
                409
            );
        }

        $validated = $request->validate([
            'file_name' => ['required', 'string', 'max:255'],
            'content_base64' => ['required', 'string'],
            'import_type' => ['nullable', 'string', 'in:overwrite,add_new,skip'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $contents = base64_decode($validated['content_base64'], true);

        if ($contents === false || $contents === '') {
            return $this->reject($request, 'shipping_rule_items_import', null, 'invalid_file_content', 'content_base64 is not valid base64.', 422, [], $key);
        }

        if (strlen($contents) > self::MAX_FILE_BYTES) {
            return $this->reject($request, 'shipping_rule_items_import', null, 'file_too_large', 'The file is above the tool limit.', 413, [], $key);
        }

        $extension = strtolower(pathinfo($validated['file_name'], PATHINFO_EXTENSION));

        if (! in_array($extension, self::ALLOWED_IMPORT_EXTENSIONS, true)) {
            return $this->reject($request, 'shipping_rule_items_import', null, 'unsupported_file_type', 'Only csv, xls and xlsx files are accepted.', 422, [], $key);
        }

        $temporary = tempnam(sys_get_temp_dir(), 'mcp-shipping-import-');
        file_put_contents($temporary, $contents);

        $file = new UploadedFile($this->withExtension($temporary, $extension), $validated['file_name'], 'text/csv', null, true);

        try {
            $validator = App::make('Botble\Ecommerce\Imports\ValidateShippingRuleItemImport');
            $validator
                ->setValidatorClass(App::make('Botble\Ecommerce\Http\Requests\ShippingRuleItemRequest'))
                ->import($file);

            $failures = $validator->failures();

            if ($failures->count() > 0) {
                return $this->reject(
                    $request,
                    'shipping_rule_items_import',
                    null,
                    'import_validation_failed',
                    'The file has rows that fail validation; nothing was imported.',
                    422,
                    ['total_failed' => $failures->count(), 'failures' => $failures->toArray()],
                    $key
                );
            }

            $dryRun = $request->boolean('dry_run', true);

            if ($dryRun) {
                $this->auditSuccess($request, 'shipping_rule_items_import', null, $key, true, [], ['file_name' => $validated['file_name']]);

                return response()->json([
                    'dry_run' => true,
                    'before' => ['file_name' => $validated['file_name']],
                    'after' => null,
                    'data' => ['valid' => true, 'imported' => 0],
                ]);
            }

            if (! $request->boolean('confirm_large_change', false)) {
                return $this->reject(
                    $request,
                    'shipping_rule_items_import',
                    null,
                    'large_change_confirmation_required',
                    'A bulk import creates or overwrites many shipping rule items. Re-run with dry_run=false and confirm_large_change=true after a human approved it.',
                    422,
                    [],
                    $key
                );
            }

            $import = App::make('Botble\Ecommerce\Imports\ShippingRuleItemImport');
            $import
                ->setValidatorClass(App::make('Botble\Ecommerce\Http\Requests\ShippingRuleItemRequest'))
                ->setImportType($validated['import_type'] ?? 'overwrite')
                ->import($file);

            $payload = [
                'dry_run' => false,
                'before' => ['file_name' => $validated['file_name']],
                'after' => ['imported' => $import->successes()->count()],
                'data' => [
                    'imported' => $import->successes()->count(),
                    'failed' => $import->failures()->count(),
                ],
            ];

            $this->auditSuccess($request, 'shipping_rule_items_import', null, $key, false, [], $payload['data']);

            $this->idempotency->put($request, $key, 200, $payload);

            return response()->json($payload);
        } catch (Throwable $exception) {
            return $this->reject($request, 'shipping_rule_items_import', null, 'import_failed', $exception->getMessage(), 422, [], $key);
        } finally {
            @unlink($file->getPathname());
        }
    }

    /**
     * The AliExpress importer's log table.
     */
    public function aliExpressLogs(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ali-express-importer.index', 'ali_express_import')) {
            return $denied;
        }

        if (! $this->pluginAvailable('ali-express-importer')) {
            return $this->errorResponse('dataset_unavailable', 'The AliExpress importer plugin is not active on this instance.', 409);
        }

        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $logModel = 'Botble\AliExpressImporter\Models\AliExpressImportLog';

        $logs = $logModel::query()
            ->with('product')
            ->latest()
            ->paginate((int) ($validated['per_page'] ?? 20));

        return response()->json([
            'data' => $logs->getCollection()->map(fn ($log): array => [
                'id' => (int) $log->id,
                'url' => $log->url,
                'product_id' => $log->product_id ? (int) $log->product_id : null,
                'product_name' => $log->product?->name,
                'status' => $log->status,
                'error_message' => $log->error_message,
                'imported_images_count' => (int) $log->imported_images_count,
                'imported_variants_count' => (int) $log->imported_variants_count,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    /**
     * Scrape one AliExpress page and return the product data the panel previews.
     * Read-only: nothing is stored.
     */
    public function aliExpressPreview(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ali-express-importer.index', 'ali_express_import')) {
            return $denied;
        }

        if (! $this->pluginAvailable('ali-express-importer')) {
            return $this->errorResponse('dataset_unavailable', 'The AliExpress importer plugin is not active on this instance.', 409);
        }

        $validated = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
        ]);

        try {
            $scraper = App::make('Botble\AliExpressImporter\Services\AliExpressScraper');

            return response()->json(['data' => $scraper->scrapeProduct($validated['url'])]);
        } catch (Throwable $exception) {
            return $this->errorResponse('ali_express_scrape_failed', $exception->getMessage(), 502);
        }
    }

    /**
     * Import one AliExpress product, either from its URL or from values supplied
     * by the caller (the panel's manual tab).
     */
    public function aliExpressImport(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'ali_express_import');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, 'ali-express-importer.import', 'ali_express_import')) {
            return $denied;
        }

        if (! $this->pluginAvailable('ali-express-importer')) {
            return $this->errorResponse('dataset_unavailable', 'The AliExpress importer plugin is not active on this instance.', 409);
        }

        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:single,manual'],
            'url' => ['required_if:mode,single', 'nullable', 'url', 'max:2048'],
            'title' => ['required_if:mode,manual', 'nullable', 'string', 'max:255'],
            'price' => ['required_if:mode,manual', 'nullable', 'numeric', 'min:0'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'sku' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'images' => ['nullable', 'array'],
            'images.*' => ['string', 'max:2048'],
            'category_id' => ['required', 'integer', 'exists:ec_product_categories,id'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'ali_express_import', null, $key, true, [], ['mode' => $validated['mode']]);

            return response()->json([
                'dry_run' => true,
                'before' => ['mode' => $validated['mode'], 'category_id' => (int) $validated['category_id']],
                'after' => null,
                'data' => ['imported' => 0, 'would_import' => 1],
            ]);
        }

        if (! $request->boolean('confirm_large_change', false)) {
            return $this->reject(
                $request,
                'ali_express_import',
                null,
                'large_change_confirmation_required',
                'Importing a product creates records. Re-run with dry_run=false and confirm_large_change=true after a human approved it.',
                422,
                [],
                $key
            );
        }

        try {
            $importer = App::make('Botble\AliExpressImporter\Importers\AliExpressProductImporter');

            $count = $validated['mode'] === 'single'
                ? $importer->handle([['url' => $validated['url'], 'category_id' => (int) $validated['category_id']]])
                : $importer->handleSimpleManualImport([
                    'title' => $validated['title'],
                    'price' => (float) $validated['price'],
                    'sale_price' => isset($validated['sale_price']) ? (float) $validated['sale_price'] : null,
                    'sku' => $validated['sku'] ?? null,
                    'description' => $validated['description'] ?? '',
                    'images' => (array) ($validated['images'] ?? []),
                    'category_id' => (int) $validated['category_id'],
                ]);

            $payload = [
                'dry_run' => false,
                'before' => ['mode' => $validated['mode'], 'category_id' => (int) $validated['category_id']],
                'after' => ['imported' => (int) $count],
                'data' => ['imported' => (int) $count],
            ];

            $this->auditSuccess($request, 'ali_express_import', null, $key, false, [], $payload['data']);

            $this->idempotency->put($request, $key, 200, $payload);

            return response()->json($payload);
        } catch (Throwable $exception) {
            return $this->reject($request, 'ali_express_import', null, 'import_failed', $exception->getMessage(), 422, [], $key);
        }
    }

    /**
     * The blog categories the WordPress importer can map posts onto.
     */
    public function wordpressCategories(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.options', 'wordpress_import')) {
            return $denied;
        }

        if (! class_exists('Botble\Blog\Models\Category')) {
            return $this->errorResponse('blog_not_installed', 'The blog plugin is not installed on this instance.', 409);
        }

        $categoryModel = 'Botble\Blog\Models\Category';

        return response()->json([
            'data' => $categoryModel::query()
                ->select(['id', 'name', 'parent_id', 'status'])
                ->orderBy('name')
                ->get()
                ->map(fn ($category): array => [
                    'id' => (int) $category->id,
                    'name' => $category->name,
                    'parent_id' => $category->parent_id ? (int) $category->parent_id : null,
                    'status' => $category->status,
                ])
                ->all(),
        ]);
    }

    /**
     * Import a WordPress export (WXR) file: posts, pages, categories, tags and,
     * when asked, their images.
     */
    public function wordpressImport(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'wordpress_import');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, 'settings.options', 'wordpress_import')) {
            return $denied;
        }

        if (! $this->pluginAvailable('wordpress-importer')) {
            return $this->errorResponse('dataset_unavailable', 'The WordPress importer plugin is not active on this instance.', 409);
        }

        $validated = $request->validate([
            'content_base64' => ['required', 'string'],
            'copy_images' => ['nullable', 'boolean'],
            'copy_categories' => ['nullable', 'boolean'],
            'default_category_id' => ['nullable', 'integer'],
            'load_seo_meta' => ['nullable', 'boolean'],
            'timeout' => ['nullable', 'integer', 'min:30', 'max:3600'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $contents = base64_decode($validated['content_base64'], true);

        if ($contents === false || $contents === '') {
            return $this->reject($request, 'wordpress_import', null, 'invalid_file_content', 'content_base64 is not valid base64.', 422, [], $key);
        }

        $temporary = tempnam(sys_get_temp_dir(), 'mcp-wp-import-');
        $path = $this->withExtension($temporary, 'xml');
        file_put_contents($path, $contents);

        $request->files->set('wpexport', new UploadedFile($path, 'wordpress-export.xml', 'text/xml', null, true));

        try {
            $importer = App::make('Botble\WordpressImporter\WordpressImporter');
            $verify = $importer->verifyRequest($request);

            if ($verify['error']) {
                return $this->reject($request, 'wordpress_import', null, 'invalid_export_file', (string) $verify['message'], 422, [], $key);
            }

            if ($request->boolean('dry_run', true)) {
                $this->auditSuccess($request, 'wordpress_import', null, $key, true, [], ['size' => strlen($contents)]);

                return response()->json([
                    'dry_run' => true,
                    'before' => ['size' => strlen($contents)],
                    'after' => null,
                    'data' => ['valid' => true, 'imported' => 0],
                ]);
            }

            if (! $request->boolean('confirm_large_change', false)) {
                return $this->reject(
                    $request,
                    'wordpress_import',
                    null,
                    'large_change_confirmation_required',
                    'A WordPress import creates many records. Re-run with dry_run=false and confirm_large_change=true after a human approved it.',
                    422,
                    [],
                    $key
                );
            }

            $result = $importer->import();

            $payload = [
                'dry_run' => false,
                'before' => ['size' => strlen($contents)],
                'after' => $result,
                'data' => $result,
            ];

            $this->auditSuccess($request, 'wordpress_import', null, $key, false, [], $result);

            $this->idempotency->put($request, $key, 200, $payload);

            return response()->json($payload);
        } catch (Throwable $exception) {
            return $this->reject($request, 'wordpress_import', null, 'import_failed', $exception->getMessage(), 422, [], $key);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Download a country's states and cities from the location source the panel's
     * bulk import screen uses.
     */
    public function remoteLocationImport(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'location_remote_import');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, 'location.bulk-import.index', 'location_remote_import')) {
            return $denied;
        }

        if (! $this->pluginAvailable('location')) {
            return $this->errorResponse('dataset_unavailable', 'The location plugin is not active on this instance.', 409);
        }

        $validated = $request->validate([
            'country_code' => ['required', 'string', 'size:2'],
            'continue' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $location = 'Botble\Location\Facades\Location';
        $code = strtolower($validated['country_code']);

        if (! array_key_exists($code, $location::getAvailableCountries())) {
            return $this->reject(
                $request,
                'location_remote_import',
                null,
                'unknown_country',
                sprintf('No remote location data is available for [%s].', $validated['country_code']),
                422,
                ['available' => array_keys($location::getAvailableCountries())],
                $key
            );
        }

        if ($request->boolean('dry_run', true)) {
            $this->auditSuccess($request, 'location_remote_import', null, $key, true, [], ['country_code' => $code]);

            return response()->json([
                'dry_run' => true,
                'before' => ['country_code' => $code],
                'after' => null,
                'data' => ['available' => true, 'imported' => 0],
            ]);
        }

        if (! $request->boolean('confirm_large_change', false)) {
            return $this->reject(
                $request,
                'location_remote_import',
                null,
                'large_change_confirmation_required',
                'Downloading a country creates many states and cities. Re-run with dry_run=false and confirm_large_change=true after a human approved it.',
                422,
                [],
                $key
            );
        }

        try {
            $result = $location::downloadRemoteLocation($code, $request->boolean('continue', false));
        } catch (Throwable $exception) {
            return $this->reject($request, 'location_remote_import', null, 'import_failed', $exception->getMessage(), 422, [], $key);
        }

        if ($result['error']) {
            return $this->reject($request, 'location_remote_import', null, 'import_failed', (string) $result['message'], 422, [], $key);
        }

        $payload = [
            'dry_run' => false,
            'before' => ['country_code' => $code],
            'after' => ['country_code' => $code],
            'data' => ['country_code' => $code, 'message' => $result['message']],
        ];

        $this->auditSuccess($request, 'location_remote_import', null, $key, false, [], ['country_code' => $code]);

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  'exporter'|'importer'  $side
     * @return array<string, mixed>|JsonResponse
     */
    protected function definitionOrFail(Request $request, string $side): array|JsonResponse
    {
        $key = (string) $request->input('dataset');

        if ($key === '') {
            return $this->errorResponse('dataset_required', 'dataset is required.', 422);
        }

        $definition = DataSyncDatasets::find($key);

        if ($definition === null) {
            return $this->errorResponse(
                'dataset_not_found',
                sprintf('Unknown dataset [%s]. Known datasets: %s.', $key, implode(', ', array_keys(DataSyncDatasets::all()))),
                404
            );
        }

        if (! DataSyncDatasets::isAvailable($definition)) {
            return $this->errorResponse(
                'dataset_unavailable',
                sprintf('The [%s] dataset is not available on this installation.', $key),
                409
            );
        }

        if ($side === 'exporter' && ($definition['exporter'] ?? null) === null && ($definition['exporter_manager'] ?? null) === null) {
            return $this->errorResponse('dataset_not_exportable', sprintf('The [%s] dataset cannot be exported.', $key), 422);
        }

        if ($side === 'importer' && ($definition['importer'] ?? null) === null && ($definition['importer_manager'] ?? null) === null) {
            return $this->errorResponse('dataset_not_importable', sprintf('The [%s] dataset cannot be imported.', $key), 422);
        }

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    protected function makeExporter(array $definition, Request $request): object
    {
        if (($definition['exporter_manager'] ?? null) !== null) {
            $manager = App::make($definition['exporter_manager']);

            return $manager->getExporter($this->translationType($request));
        }

        $class = $definition['exporter'];

        return method_exists($class, 'make') ? $class::make() : App::make($class);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    protected function makeImporter(array $definition, Request $request): object
    {
        if (($definition['importer_manager'] ?? null) !== null) {
            $manager = App::make($definition['importer_manager']);
            $type = $this->translationType($request);

            if ($type === 'model') {
                $class = (string) $request->input('class');

                if ($class === '' || ! class_exists($class)) {
                    throw new \InvalidArgumentException('Importing model translations needs class: a model class name.');
                }

                return App::make('Botble\LanguageAdvanced\Importers\ModelTranslationImporter', ['modelClass' => $class]);
            }

            return $manager->getImporter($type);
        }

        $class = $definition['importer'];

        return method_exists($class, 'make') ? $class::make() : App::make($class);
    }

    protected function translationType(Request $request): string
    {
        $type = (string) $request->input('type');

        if ($type === '') {
            throw new \InvalidArgumentException('This dataset needs type: the translation type the panel route carries.');
        }

        return $type;
    }

    /**
     * The per-dataset options the panel's own export controller reads, applied
     * only when the exporter implements that setter.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $options
     */
    protected function applyExporterOptions(array $definition, object $exporter, array $options): void
    {
        $allowed = (array) ($definition['options'] ?? []);

        foreach ($options as $name => $value) {
            if (! in_array($name, $allowed, true) || $value === null) {
                continue;
            }

            $setter = 'set'.str_replace(' ', '', ucwords(str_replace('_', ' ', (string) $name)));

            if (method_exists($exporter, $setter)) {
                $exporter->{$setter}($value);
            }
        }
    }

    protected function fileFromResponse(mixed $response): File
    {
        if ($response instanceof BinaryFileResponse) {
            return $response->getFile();
        }

        throw new \RuntimeException('The exporter did not return a file response.');
    }

    protected function mimeTypeFor(string $format): string
    {
        return $format === 'csv'
            ? 'text/csv'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    protected function storageDisk(): string
    {
        return (string) config('packages.data-synchronize.data-synchronize.storage.disk', 'local');
    }

    protected function storageFolder(): string
    {
        return (string) config('packages.data-synchronize.data-synchronize.storage.path', 'data-synchronize');
    }

    protected function storedFileName(string $name, string $extension): string
    {
        $base = pathinfo(basename(str_replace('\\', '/', $name)), PATHINFO_FILENAME);
        $base = preg_replace('/[^\w.-]+/u', '-', $base) ?: 'import';
        $base = preg_replace('/\.{2,}/', '.', $base);
        $base = trim(mb_substr($base, 0, 100), '-.');

        return sprintf('%s-%s.%s', $base ?: 'import', md5(uniqid('', true)), $extension);
    }

    /**
     * Maatwebsite Excel and Botble's own readers pick a reader from the file
     * extension, so the temporary copy keeps the caller's extension.
     */
    protected function withExtension(string $path, string $extension): string
    {
        $target = $path.'.'.$extension;

        if (! @rename($path, $target)) {
            @copy($path, $target);
            @unlink($path);
        }

        return $target;
    }

    /**
     * A class can autoload while its plugin is switched off; reading its tables
     * would then fail with a SQL error instead of a clean 409.
     */
    protected function pluginAvailable(string $plugin): bool
    {
        return function_exists('is_plugin_active') && is_plugin_active($plugin);
    }

    protected function guardDemoMode(): void
    {
        if (BaseHelper::hasDemoModeEnabled()) {
            throw new \RuntimeException('Exports and imports are disabled in demo mode.');
        }
    }
}
