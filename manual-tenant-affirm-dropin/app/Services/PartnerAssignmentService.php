<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Vehicle;
use App\Models\WarrantyPurchase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Admin: assign an Affirm-authorized Direct purchase to a partner dealership,
 * then capture payment and complete fulfillment.
 *
 * Order of operations (safe with Stripe):
 * 1) Reassign Customer/Vehicle/Deal/Order to partner (still authorized)
 * 2) Capture Affirm
 * 3) Mark paid + fulfill
 *
 * If capture fails after reassign, records stay on the partner as authorized —
 * retry with Capture-only or call assign again is blocked; use capture endpoint.
 */
class PartnerAssignmentService
{
    public function __construct(protected AffirmHoldStripeService $affirmHold)
    {
    }

    /**
     * @return array{order:Order,vehicle:Vehicle,tenant:Tenant,stripe_status:?string}
     */
    public function assignAndComplete(Order $order, int $targetTenantId, ?int $adminUserId = null): array
    {
        if ($order->status !== 'authorized') {
            throw new InvalidArgumentException('Order must be authorized (Affirm hold) before partner assignment.');
        }

        if (empty($order->stripe_payment_intent_id)) {
            throw new InvalidArgumentException('Order is missing a Stripe payment intent.');
        }

        $target = Tenant::query()->find($targetTenantId);
        if (! $target || ($target->status ?? 'active') !== 'active') {
            throw new InvalidArgumentException('Selected dealership was not found or is inactive.');
        }

        if ((int) $order->tenant_id === (int) $target->id) {
            throw new InvalidArgumentException('Order is already on that dealership. Use Capture if you only need to draw funds.');
        }

        $vehicle = Vehicle::withoutGlobalScopes()->find($order->vehicle_id);
        if (! $vehicle) {
            throw new InvalidArgumentException('Vehicle for this order was not found.');
        }

        $vinConflict = Vehicle::withoutGlobalScopes()
            ->where('tenant_id', $target->id)
            ->where('vin', $vehicle->vin)
            ->where('id', '!=', $vehicle->id)
            ->exists();

        if ($vinConflict) {
            throw new InvalidArgumentException(
                'That VIN already exists at the selected dealership. Resolve the duplicate before assigning.'
            );
        }

        $sourceTenantId = (int) $order->tenant_id;

        DB::transaction(function () use ($order, $vehicle, $target, $sourceTenantId, $adminUserId) {
            $this->reassignRecords($order, $vehicle, $target, $sourceTenantId, $adminUserId);
        });

        $order->refresh();
        $vehicle->refresh();

        $capture = $this->affirmHold->capturePaymentIntent($order->stripe_payment_intent_id);
        if (! empty($capture['error'])) {
            throw new InvalidArgumentException(
                'Dealership assigned, but Affirm capture failed: '.($capture['message'] ?? 'unknown error').
                ' Use Capture on this order to retry drawing funds.'
            );
        }

        $amountPaid = (float) ($order->amount ?? 0);
        $this->markPaidAndFulfill($order, $vehicle, $amountPaid, $capture['raw'] ?? [], $adminUserId);

        return [
            'order' => $order->fresh(['vehicle.customer', 'tenant']),
            'vehicle' => $vehicle->fresh(['customer', 'tenant']),
            'tenant' => $target,
            'stripe_status' => $capture['status'] ?? null,
        ];
    }

    protected function reassignRecords(
        Order $order,
        Vehicle $vehicle,
        Tenant $target,
        int $sourceTenantId,
        ?int $adminUserId
    ): void {
        $customer = Customer::query()->find($vehicle->customer_id);
        if ($customer) {
            $customer->tenant_id = $target->id;
            $customer->save();
        }

        $vehicle->tenant_id = $target->id;
        $vehicle->save();

        Deal::query()
            ->where('vin', $vehicle->vin)
            ->where('tenant_id', $sourceTenantId)
            ->update(['tenant_id' => $target->id]);

        $deal = Deal::query()
            ->where('vin', $vehicle->vin)
            ->where('tenant_id', $target->id)
            ->latest('id')
            ->first();

        if ($deal) {
            $response = [];
            if (! empty($deal->response)) {
                $decoded = is_array($deal->response) ? $deal->response : json_decode($deal->response, true);
                $response = is_array($decoded) ? $decoded : [];
            }
            $response['partner_assigned_from_tenant_id'] = $sourceTenantId;
            $response['partner_assigned_at'] = now()->toIso8601String();
            $response['partner_assignment_required'] = false;
            $deal->response = json_encode($response);
            $deal->save();
        }

        $calc = $order->calculation ?? [];
        if (! is_array($calc)) {
            $calc = is_string($order->calculation) ? (json_decode($order->calculation, true) ?: []) : [];
        }

        $calc['partner_assignment'] = [
            'from_tenant_id' => $sourceTenantId,
            'to_tenant_id' => $target->id,
            'to_tenant_domain' => $target->domain,
            'to_tenant_name' => $target->name,
            'assigned_at' => now()->toIso8601String(),
            'assigned_by' => $adminUserId,
        ];

        $order->tenant_id = $target->id;
        $order->calculation = $calc;
        $order->save();
    }

    protected function markPaidAndFulfill(
        Order $order,
        Vehicle $vehicle,
        float $amountPaid,
        array $stripeRaw,
        ?int $adminUserId
    ): void {
        $calc = $order->calculation ?? [];
        if (! is_array($calc)) {
            $calc = [];
        }
        $calc['affirm_captured_at'] = now()->toIso8601String();
        $calc['affirm_captured_by'] = $adminUserId;
        $calc['completed_via'] = 'partner_assignment';

        $order->status = 'paid';
        $order->calculation = $calc;
        $order->webhook_response = json_encode($stripeRaw);
        $order->save();

        $invoice = Invoice::query()->where('payment_id', $order->id)->first();
        if ($invoice) {
            $invoice->status = 'paid';
            if (in_array('amount_paid', $invoice->getFillable(), true) || array_key_exists('amount_paid', $invoice->getAttributes())) {
                $invoice->amount_paid = $amountPaid;
            }
            $invoice->stripe_payment_intent_id = $order->stripe_payment_intent_id;
            $invoice->save();
        }

        $paymentAttrs = [
            'type' => 'one-time',
            'customer_id' => $vehicle->customer_id,
            'amount' => $amountPaid,
            'status' => 'paid',
            'payment_date' => now(),
            'stripe_checkout_session_id' => $order->stripe_checkout_session_id,
        ];
        if ($order->warrantyPurchase?->package_id) {
            $paymentAttrs['package_id'] = $order->warrantyPurchase->package_id;
        }

        Payment::query()->updateOrCreate(
            [
                'order_id' => $order->id,
                'stripe_payment_intent_id' => $order->stripe_payment_intent_id,
            ],
            $paymentAttrs
        );

        if ($order->warranty_purchase_id) {
            WarrantyPurchase::query()
                ->where('id', $order->warranty_purchase_id)
                ->update([
                    'status' => 'paid',
                    'purchase_date' => now(),
                ]);
        }

        if ($vehicle->inspection_required) {
            $vehicle->status = 'inspection';
        } else {
            $vehicle->status = 'sold';
        }
        $vehicle->purchase_date = now()->format('Y-m-d');
        $vehicle->save();
    }
}
