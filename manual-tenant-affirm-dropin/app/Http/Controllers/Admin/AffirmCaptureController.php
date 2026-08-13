<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\AffirmHoldStripeService;
use App\Support\TenantFeatures;
use Illuminate\Http\Request;

class AffirmCaptureController extends Controller
{
    public function __construct(protected AffirmHoldStripeService $affirmHold)
    {
    }

    /**
     * List Affirm-authorized orders awaiting partner assignment / capture.
     * GET /admin/api/affirm-authorized-orders
     */
    public function index(Request $request)
    {
        $query = Order::query()
            ->with(['vehicle.customer', 'tenant'])
            ->where('status', 'authorized')
            ->whereNotNull('stripe_payment_intent_id')
            ->latest('id');

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (int) $request->tenant_id);
        }

        $orders = $query->paginate((int) ($request->perPage ?? 25));

        return response()->json([
            'success' => true,
            'data' => $orders->items(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
                'per_page' => $orders->perPage(),
            ],
        ]);
    }

    /**
     * Capture an authorized Affirm payment (draw funds after partner assigned).
     * POST /admin/api/orders/{order}/capture-affirm
     */
    public function capture(Request $request, Order $order)
    {
        if ($order->status !== 'authorized') {
            return response()->json([
                'success' => false,
                'message' => 'Order is not awaiting capture (status must be authorized).',
            ], 422);
        }

        if (empty($order->stripe_payment_intent_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Missing Stripe payment intent on this order.',
            ], 422);
        }

        $tenant = $order->tenant;
        if ($tenant && ! TenantFeatures::requiresAffirmManualCapture($tenant)) {
            // Still allow capture if somehow authorized; log for audit.
            \Log::warning('Capturing Affirm hold on tenant without affirm_manual_capture flag', [
                'order_id' => $order->id,
                'tenant_id' => $order->tenant_id,
            ]);
        }

        $result = $this->affirmHold->capturePaymentIntent($order->stripe_payment_intent_id);

        if (! empty($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Capture failed.',
            ], 422);
        }

        // Webhook payment_intent.succeeded should mark paid + fulfill.
        // Optimistically mark capturing / leave authorized until webhook — safer:
        // leave status authorized; webhook moves to paid.
        // Optional note on order calculation.
        $calc = $order->calculation ?? [];
        if (! is_array($calc)) {
            $calc = [];
        }
        $calc['affirm_captured_at'] = now()->toIso8601String();
        $calc['affirm_captured_by'] = optional($request->user())->id;
        $order->update([
            'calculation' => $calc,
            'webhook_response' => json_encode($result['raw'] ?? []),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Capture submitted. Order will move to paid when Stripe confirms.',
            'stripe_status' => $result['status'] ?? null,
        ]);
    }

    /**
     * Void / cancel an authorized Affirm payment.
     * POST /admin/api/orders/{order}/void-affirm
     */
    public function void(Request $request, Order $order)
    {
        if ($order->status !== 'authorized') {
            return response()->json([
                'success' => false,
                'message' => 'Only authorized orders can be voided.',
            ], 422);
        }

        if (empty($order->stripe_payment_intent_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Missing Stripe payment intent on this order.',
            ], 422);
        }

        $result = $this->affirmHold->cancelPaymentIntent($order->stripe_payment_intent_id);

        if (! empty($result['error'])) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Void failed.',
            ], 422);
        }

        $order->update(['status' => 'canceled']);

        if ($order->warranty_purchase_id) {
            \App\Models\WarrantyPurchase::where('id', $order->warranty_purchase_id)
                ->update(['status' => 'canceled']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Authorization canceled. Customer will not be charged.',
        ]);
    }
}
