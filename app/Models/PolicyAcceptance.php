<?php

namespace App\Models;

use Botble\Ecommerce\Models\Customer;
use Botble\Marketplace\Models\Store;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class PolicyAcceptance extends Model
{
    public const CURRENT_VERSION = '3.0';

    protected $table = 'sg_policy_acceptances';

    protected $fillable = [
        'customer_id',
        'store_id',
        'policy_version',
        'accepted_at',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
    ];

    /**
     * The customer who accepted the policy.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * The store linked to the acceptance, when present.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * Check whether a customer has accepted the given policy version.
     */
    public static function hasAccepted(int $customerId, string $version = self::CURRENT_VERSION): bool
    {
        if (! Schema::hasTable('sg_policy_acceptances')) {
            return false;
        }

        return self::query()
            ->where('customer_id', $customerId)
            ->where('policy_version', $version)
            ->exists();
    }
}
