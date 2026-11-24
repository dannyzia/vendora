<?php

namespace Botble\AliExpressImporter\Models;

use Botble\Base\Models\BaseModel;
use Botble\Ecommerce\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AliExpressImportLog extends BaseModel
{
    protected $table = 'ali_express_import_logs';

    protected $fillable = [
        'url',
        'product_id',
        'status',
        'error_message',
        'imported_images_count',
        'imported_variants_count',
    ];

    protected $casts = [
        'imported_images_count' => 'integer',
        'imported_variants_count' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
