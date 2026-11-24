<?php

use Botble\AliExpressImporter\Http\Controllers\AliExpressImporterController;
use Botble\AliExpressImporter\Http\Controllers\ImportAliExpressProductController;
use Botble\Base\Facades\AdminHelper;
use Illuminate\Support\Facades\Route;

AdminHelper::registerRoutes(function () {
    Route::group([
        'prefix' => 'ali-express-importer',
        'permission' => 'ali-express-importer.index',
    ], function () {
        Route::get('/', [AliExpressImporterController::class, 'index'])
            ->name('ali-express-importer.index');

        Route::post('/import-single', [AliExpressImporterController::class, 'importSingle'])
            ->name('ali-express-importer.import-single')
            ->permission('ali-express-importer.import');

        Route::post('/import-manual', [AliExpressImporterController::class, 'importManual'])
            ->name('ali-express-importer.import-manual')
            ->permission('ali-express-importer.import');

        Route::post('/preview', [AliExpressImporterController::class, 'preview'])
            ->name('ali-express-importer.preview')
            ->permission('ali-express-importer.index');

        Route::get('/logs', [AliExpressImporterController::class, 'logs'])
            ->name('ali-express-importer.logs')
            ->permission('ali-express-importer.index');
    });

    Route::group(['prefix' => 'tools/data-synchronize/import/ali-express-products', 'as' => 'tools.data-synchronize.import.ali-express-products.', 'permission' => 'ali-express-importer.import'], function (): void {
        Route::get('/', [ImportAliExpressProductController::class, 'index'])->name('index');
        Route::post('validate', [ImportAliExpressProductController::class, 'validateData'])->name('validate');
        Route::post('import', [ImportAliExpressProductController::class, 'import'])->name('store');
        Route::post('download-example', [ImportAliExpressProductController::class, 'downloadExample'])->name('download-example');
    });
});
