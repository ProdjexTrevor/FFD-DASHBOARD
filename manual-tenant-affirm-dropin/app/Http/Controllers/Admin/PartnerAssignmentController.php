<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\PartnerAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class PartnerAssignmentController extends Controller
{
    public function __construct(protected PartnerAssignmentService $assignments)
    {
    }

    /**
     * Active dealerships for the assign picker (excludes current order tenant by default).
     * GET /admin/api/partner-dealerships?exclude_tenant_id=
     */
    public function dealerships(Request $request)
    {
        $query = Tenant::query()
            ->where('status', 'active')
            ->orderBy('name');

        if ($request->filled('exclude_tenant_id')) {
            $query->where('id', '!=', (int) $request->exclude_tenant_id);
        }

        // Prefer real dealerships over the Direct holding tenant
        $directDomain = config('manual_onboard.direct_tenant_domain', 'fdd-direct');
        if ($request->boolean('exclude_direct', true)) {
            $query->where('domain', '!=', $directDomain);
        }

        $rows = $query->get(['id', 'name', 'domain']);

        return response()->json([
            'success' => true,
            'data' => $rows,
        ]);
    }

    /**
     * Assign partner dealership + capture Affirm + complete purchase.
     * POST /admin/api/orders/{order}/assign-partner
     * Body: { tenant_id: number }
     */
    public function assign(Request $request, Order $order)
    {
        $validator = Validator::make($request->all(), [
            'tenant_id' => 'required|integer|exists:tenants,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Select a partner dealership.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $result = $this->assignments->assignAndComplete(
                $order,
                (int) $request->tenant_id,
                optional($request->user())->id
            );

            \Log::info('Partner assignment completed', [
                'order_id' => $order->id,
                'to_tenant_id' => $result['tenant']->id,
                'admin_user_id' => optional($request->user())->id,
                'stripe_status' => $result['stripe_status'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Assigned to '.$result['tenant']->name.'. Payment captured and purchase completed.',
                'data' => [
                    'order_id' => $result['order']->id,
                    'order_status' => $result['order']->status,
                    'tenant_id' => $result['tenant']->id,
                    'tenant_name' => $result['tenant']->name,
                    'vehicle_id' => $result['vehicle']->id,
                    'vehicle_status' => $result['vehicle']->status,
                    'stripe_status' => $result['stripe_status'],
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            \Log::error('Partner assignment failed', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Assignment failed. Check logs and Affirm/Stripe status before retrying.',
            ], 500);
        }
    }
}
