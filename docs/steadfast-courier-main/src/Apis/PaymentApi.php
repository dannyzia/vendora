<?php

namespace Nayemuf\SteadfastCourier\Apis;

class PaymentApi extends BaseApi
{
    /**
     * Get payments list
     */
    public function getPayments(): array
    {
        return $this->request('GET', '/payments');
    }

    /**
     * Get single payment with consignments
     */
    public function getPayment(int $paymentId): array
    {
        return $this->request('GET', "/payments/{$paymentId}");
    }
}
