<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Order;
use App\Models\Tenant;
use App\Services\AffirmHoldStripeService;
use App\Support\TenantFeatures;

/**
 * Helpers for Affirm authorize-now / capture-later.
 * Use from WarrantyStepsController + StripePaymentService patches (see INTEGRATION.md).
 */
trait HandlesAffirmManualCapture
{
    protected function tenantWantsAffirmHold(?Tenant $tenant): bool
    {
        return TenantFeatures::requiresAffirmManualCapture($tenant);
    }

    /**
     * Merge Affirm manual-capture params into Stripe Checkout create array.
     */
    protected function applyAffirmHoldToCheckoutParams(array $sessionParams, ?Tenant $tenant, array $metadata = []): array
    {
        if (! $this->tenantWantsAffirmHold($tenant)) {
            return $sessionParams;
        }

        $hold = app(AffirmHoldStripeService::class)->checkoutSessionManualCaptureParams($metadata);

        return array_replace_recursive($sessionParams, $hold);
    }

    /**
     * When Checkout completes with an uncaptured Affirm auth, mark authorized (not paid).
     *
     * @param  object  $session  Stripe Checkout Session object
     */
    protected function markAuthorizedIfAffirmHold(Order $order, $session): bool
    {
        $paymentStatus = $session->payment_status ?? null;
        $piId = $session->payment_intent ?? $order->stripe_payment_intent_id;

        // Classic paid path
        if ($paymentStatus === 'paid') {
            return false;
        }

        // Manual capture: unpaid / no_payment_required until capture
        if (! in_array($paymentStatus, ['unpaid', 'no_payment_required', null], true) && $paymentStatus !== 'unpaid') {
            // if somehow other status, still check PI
        }

        if (! $piId) {
            return false;
        }

        $pi = app(AffirmHoldStripeService::class)->retrievePaymentIntent((string) $piId);
        $status = $pi['status'] ?? null;

        if ($status !== 'requires_capture') {
            return false;
        }

        $order->update([
            'status' => 'authorized',
            'stripe_payment_intent_id' => (string) $piId,
            'webhook_response' => json_encode([
                'checkout_session' => method_exists($session, 'toArray') ? $session->toArray() : (array) $session,
                'payment_intent_status' => $status,
            ]),
        ]);

        if (method_exists($this, 'syncInvoiceRecord')) {
            $this->syncInvoiceRecord($order, [
                'stripe_payment_intent_id' => (string) $piId,
                'stripe_checkout_session_id' => $session->id ?? $order->stripe_checkout_session_id,
                'status' => 'authorized',
                'payment_link' => $order->payment_link,
            ]);
        }

        if (method_exists($this, 'syncWarrantyPurchaseStatus')) {
            $this->syncWarrantyPurchaseStatus($order, 'authorized');
        }

        return true;
    }
}
