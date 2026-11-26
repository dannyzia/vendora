<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\VendorInfo;
use Botble\McpVendorApi\Http\Requests\UpdateStoreRequest;
use Botble\McpVendorApi\Http\Resources\StoreResource;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class StoreController extends Controller
{
    public function show(Request $request): StoreResource
    {
        $store = VendorContext::store($request);

        return $this->resource($store);
    }

    public function update(UpdateStoreRequest $request)
    {
        $store = VendorContext::store($request);

        $allowed = (array) config('plugins.mcp-vendor-api.general.store.editable_fields', []);
        $data = Arr::only($request->validated(), $allowed);

        if ($data === []) {
            return response()->json([
                'message' => 'No editable store field was provided.',
                'code' => 'nothing_to_update',
                'editable_fields' => array_values($allowed),
            ], 422);
        }

        try {
            DB::transaction(function () use ($store, $data): void {
                $store->fill($data);
                $store->save();
            });
        } catch (Throwable $exception) {
            return response()->json([
                'message' => 'The store could not be saved: '.$exception->getMessage(),
                'code' => 'store_write_failed',
            ], 500);
        }

        return $this->resource($store->refresh());
    }

    protected function resource(Store $store): StoreResource
    {
        $store->setRelation(
            'vendorInfo',
            VendorInfo::query()->where('customer_id', $store->customer_id)->first()
        );

        return new StoreResource($store);
    }
}
