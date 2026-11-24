<?php

namespace Botble\AliExpressImporter\Http\Controllers;

use Botble\AliExpressImporter\Importers\AliExpressProductImporter;
use Botble\DataSynchronize\Http\Controllers\ImportController;
use Botble\DataSynchronize\Importer\Importer;

class ImportAliExpressProductController extends ImportController
{
    protected function getImporter(): Importer
    {
        return AliExpressProductImporter::make();
    }
}
