<?php

namespace Botble\AliExpressImporter\Http\Requests;

use Botble\Support\Http\Requests\Request;

class ImportSingleProductRequest extends Request
{
    public function rules(): array
    {
        return [
            'url' => [
                'required',
                'url',
                'regex:/aliexpress\.com\/item/',
            ],
            'category_id' => [
                'required',
                'exists:ec_product_categories,id',
            ],
            'import_variants' => [
                'nullable',
                'boolean',
            ],
            'import_description' => [
                'nullable',
                'boolean',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'url.required' => trans('plugins/ali-express-importer::ali-express-importer.validation.url_required'),
            'url.url' => trans('plugins/ali-express-importer::ali-express-importer.validation.url_invalid'),
            'url.regex' => trans('plugins/ali-express-importer::ali-express-importer.validation.url_must_be_aliexpress'),
            'category_id.required' => trans('plugins/ali-express-importer::ali-express-importer.validation.category_required'),
            'category_id.exists' => trans('plugins/ali-express-importer::ali-express-importer.validation.category_invalid'),
        ];
    }
}
