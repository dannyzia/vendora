<?php

namespace App\Listeners;

use App\Models\PolicyAcceptance;
use Botble\Marketplace\Events\NewVendorRegistered;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class RecordVendorPolicyAcceptance
{
    /**
     * Record the vendor's acceptance of the current returns and refunds policy.
     */
    public function handle(NewVendorRegistered $event): void
    {
        if (! Schema::hasTable('sg_policy_acceptances')) {
            return;
        }

        $customer = $event->customer;
        $store = $customer->store;
        $storeId = ($store !== null && $store->exists) ? (int) $store->getKey() : null;

        $acceptance = PolicyAcceptance::query()->firstOrCreate(
            [
                'customer_id' => (int) $customer->getKey(),
                'policy_version' => PolicyAcceptance::CURRENT_VERSION,
            ],
            [
                'store_id' => $storeId,
                'accepted_at' => Carbon::now(),
            ]
        );

        if ($acceptance->store_id === null && $storeId !== null) {
            $acceptance->store_id = $storeId;
            $acceptance->save();
        }
    }
}
