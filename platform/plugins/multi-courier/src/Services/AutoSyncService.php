<?php

namespace Ashikul\MultiCourier\Services;

use Ashikul\MultiCourier\Models\Shipment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AutoSyncService
{
    public function __construct(private CourierManager $manager)
    {
    }

    public function enabled(): bool
    {
        return filter_var(setting('multi_courier_auto_sync_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function intervalMinutes(): int
    {
        return max(1, min(1440, (int) setting('multi_courier_auto_sync_interval', 10)));
    }

    public function runIfDue(bool $force = false): array
    {
        if (app(LicenseService::class)->isSecurityLocked()) {
            return ['processed' => 0, 'updated' => 0, 'failed' => 0, 'skipped' => true, 'locked' => true];
        }

        if (! $force && ! $this->enabled()) {
            return ['processed' => 0, 'updated' => 0, 'failed' => 0, 'skipped' => true];
        }

        $last = (int) setting('multi_courier_auto_sync_last_run', 0);
        if (! $force && $last > time() - ($this->intervalMinutes() * 60)) {
            return ['processed' => 0, 'updated' => 0, 'failed' => 0, 'skipped' => true];
        }

        $lock = Cache::lock('multi-courier:auto-status-sync', 240);
        if (! $lock->get()) {
            return ['processed' => 0, 'updated' => 0, 'failed' => 0, 'skipped' => true];
        }

        $processed = 0;
        $updated = 0;
        $failed = 0;

        try {
            $batch = max(10, min(500, (int) setting('multi_courier_auto_sync_batch', 100)));

            Shipment::query()
                ->whereNotNull('consignment_id')
                ->where('consignment_id', '!=', '')
                ->where(function ($query): void {
                    $query->whereNull('status')
                        ->orWhereNotIn('status', [
                            'delivered', 'completed', 'cancelled', 'canceled', 'returned',
                            'return', 'return_completed', 'delivery_failed', 'lost',
                        ]);
                })
                ->orderByRaw('CASE WHEN last_synced_at IS NULL THEN 0 ELSE 1 END')
                ->orderBy('last_synced_at')
                ->limit($batch)
                ->get()
                ->each(function (Shipment $shipment) use (&$processed, &$updated, &$failed): void {
                    $processed++;
                    $before = (string) $shipment->status;

                    try {
                        $fresh = $this->manager->sync($shipment);
                        if (strcasecmp($before, (string) $fresh->status) !== 0) {
                            $updated++;
                        }
                    } catch (\Throwable $e) {
                        $failed++;
                        $shipment->update([
                            'last_error' => $e->getMessage(),
                            'last_synced_at' => now(),
                        ]);
                        Log::warning('Multi Courier automatic status sync failed.', [
                            'shipment_id' => $shipment->getKey(),
                            'courier' => $shipment->courier,
                            'error' => $e->getMessage(),
                        ]);
                    }
                });

            setting()->set('multi_courier_auto_sync_last_run', time())->save();

            return compact('processed', 'updated', 'failed') + ['skipped' => false];
        } finally {
            optional($lock)->release();
        }
    }
}
