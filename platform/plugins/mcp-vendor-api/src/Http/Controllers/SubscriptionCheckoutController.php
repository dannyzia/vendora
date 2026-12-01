<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Models\SubscriptionPlan;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\Marketplace\Services\CancelVendorSubscriptionService;
use Botble\Marketplace\Services\SubscriptionCheckoutService;
use Botble\Marketplace\Services\VendorSubscriptionService;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\CancelSubscriptionRequest;
use Botble\McpVendorApi\Http\Requests\SubscribePlanRequest;
use Botble\McpVendorApi\Http\Requests\UpdateSubscriptionAutoRenewRequest;
use Botble\McpVendorApi\Http\Resources\SubscriptionResource;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The subscription actions the dashboard offers beside its read-only plan and
 * invoice pages: buy a plan, toggle auto-renew and cancel.
 *
 * The purchase runs through the marketplace's own checkout service, so a plan
 * whose price is zero is activated directly, a gateway plan answers with the URL
 * the vendor has to open, and a balance plan is charged from the wallet exactly as
 * it is on the dashboard. Nothing about pricing is recalculated here.
 */
class SubscriptionCheckoutController extends Controller
{
    use HandlesVendorWrite;

    public function __construct(
        protected VendorSubscriptionService $subscriptions,
        protected SubscriptionCheckoutService $checkout,
        protected CancelVendorSubscriptionService $canceller
    ) {}

    public function store(SubscribePlanRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $plan = SubscriptionPlan::query()
            ->available()
            ->find((int) $request->input('plan_id'));

        if (! $plan instanceof SubscriptionPlan) {
            return $this->errorResponse(
                'plan_not_found',
                'No published subscription plan has that id.',
                404
            );
        }

        if ($this->subscriptions->pending($vendor)) {
            return $this->errorResponse(
                'subscription_pending',
                'This vendor already has a subscription request awaiting payment or approval.',
                422
            );
        }

        // The checkout service reads the billing block from a request instance; it
        // is rebuilt here with only the validated fields, so an unexpected key can
        // never reach the billing snapshot or the invoice.
        $billing = Request::create('/vendor/mcp/subscription-checkout', 'POST', $request->validated());

        try {
            $result = $this->checkout->handle($plan, $vendor, $billing);
        } catch (QueryException $exception) {
            // A database failure is not a refusal, and its message carries SQL and
            // table names. Catch it before RuntimeException, which it extends.
            Log::error('Vendor MCP subscription checkout failed on the database', [
                'plan_id' => $plan->getKey(),
                'customer_id' => $vendor->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse(
                'subscription_checkout_failed',
                'The subscription checkout could not be completed. Nothing was charged.',
                500
            );
        } catch (RuntimeException $exception) {
            // Domain refusals are written for the vendor (insufficient balance,
            // gateway not allowed, no payment method), so the message is safe.
            return $this->errorResponse('subscription_checkout_refused', $exception->getMessage(), 422);
        } catch (Throwable $exception) {
            Log::error('Vendor MCP subscription checkout failed', [
                'plan_id' => $plan->getKey(),
                'customer_id' => $vendor->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse(
                'subscription_checkout_failed',
                'The subscription checkout could not be completed. Nothing was charged.',
                500
            );
        }

        $current = $this->subscriptions->current($vendor);
        $pending = $this->subscriptions->pending($vendor);

        return $this->dataResponse([
            'plan_id' => (int) $plan->getKey(),
            'plan_name' => (string) $plan->name,
            'status' => $current instanceof VendorSubscription
                ? 'active'
                : ($pending ? 'pending' : 'unknown'),
            // Only a gateway or a manual-review checkout answers with a URL to open;
            // an activated or balance-paid plan carries the dashboard URL instead,
            // which is reported as is and is not a payment link.
            'checkout_url' => $result instanceof RedirectResponse ? $result->getTargetUrl() : null,
            'subscription' => $current
                ? (new SubscriptionResource($current))->resolve($request)
                : null,
        ]);
    }

    public function updateAutoRenew(UpdateSubscriptionAutoRenewRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $subscription = $this->subscriptions->current($vendor);

        if (! $subscription) {
            return $this->errorResponse(
                'no_active_subscription',
                'This vendor has no active subscription to change.',
                422
            );
        }

        $autoRenew = $request->boolean('auto_renew');

        try {
            $subscription->auto_renew = $autoRenew;
            $subscription->save();
        } catch (Throwable $exception) {
            Log::error('Vendor MCP auto-renew update failed', [
                'subscription_id' => $subscription->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('subscription_write_failed', 'The auto-renew setting could not be saved.', 500);
        }

        return $this->dataResponse([
            'subscription_id' => (int) $subscription->getKey(),
            'auto_renew' => (bool) $subscription->auto_renew,
            'ends_at' => $subscription->ends_at?->toIso8601String(),
        ]);
    }

    public function cancel(CancelSubscriptionRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        if (! $this->subscriptions->current($vendor)) {
            return $this->errorResponse(
                'no_active_subscription',
                'This vendor has no active subscription to cancel.',
                422
            );
        }

        try {
            $this->canceller->handle($vendor);
        } catch (RuntimeException $exception) {
            return $this->errorResponse('subscription_cancel_refused', $exception->getMessage(), 422);
        } catch (Throwable $exception) {
            Log::error('Vendor MCP subscription cancellation failed', [
                'customer_id' => $vendor->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse(
                'subscription_cancel_failed',
                'The subscription could not be cancelled.',
                500
            );
        }

        $current = $this->subscriptions->current($vendor);

        return $this->dataResponse([
            'canceled' => true,
            'subscription' => $current
                ? (new SubscriptionResource($current))->resolve($request)
                : null,
        ]);
    }
}
