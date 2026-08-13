<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\ManualOnboardService;
use App\Support\TenantFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class ManualOnboardController extends Controller
{
    public function __construct(protected ManualOnboardService $manualOnboard)
    {
    }

    /**
     * GET /{tenantDomain}/warranty/manual-entry
     */
    public function show(Request $request)
    {
        $tenant = Tenant::current();
        if (! $tenant || ! TenantFeatures::allowsManualOnboard($tenant)) {
            abort(404);
        }

        $vin = strtoupper((string) $request->query('vin', ''));

        return view('warranty.pages.manual_entry', [
            'tenant' => $tenant,
            'vin' => strlen($vin) === 17 ? $vin : '',
            'copy' => config('manual_onboard.copy'),
        ]);
    }

    /**
     * POST /{tenantDomain}/api/manual-onboard
     */
    public function store(Request $request)
    {
        $tenant = Tenant::current();
        if (! $tenant || ! TenantFeatures::allowsManualOnboard($tenant)) {
            return response()->json([
                'success' => false,
                'message' => 'Manual purchase is not available for this dealership.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:40',
            'address' => 'required|string|min:5|max:255',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:50',
            'zip' => 'required|string|max:20',
            'vin' => 'nullable|string|size:17|alpha_num',
            'year' => 'required|integer|min:1990|max:'.(date('Y') + 1),
            'make' => 'required|string|max:100',
            'model' => 'required|string|max:100',
            'trim' => 'nullable|string|max:100',
            'last_mileage' => 'required|integer|min:0|max:1000000',
            'purchase_date' => 'nullable|date',
            'password' => 'required|string|min:6',
            'password_confirmation' => 'required|same:password',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $result = $this->manualOnboard->onboard($tenant, $validator->validated());

            return response()->json([
                'success' => true,
                'message' => 'Account created. Continue to finish your purchase.',
                'redirect_url' => $result['redirect_url'],
                'vin' => $result['vehicle']->vin,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);
        } catch (\Throwable $e) {
            \Log::error('Manual onboard failed', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'We could not start your purchase. Please try again or contact us.',
            ], 500);
        }
    }

    /**
     * GET /{tenantDomain}/api/manual-onboard/copy
     * Lets Alpine load copy without hardcoding.
     */
    public function copy()
    {
        return response()->json([
            'success' => true,
            'data' => config('manual_onboard.copy'),
            'manual_entry_url' => '/'.(Tenant::current()?->domain).'/warranty/manual-entry',
            'enabled' => TenantFeatures::allowsManualOnboard(Tenant::current())
                || TenantFeatures::showVinMissingChoice(),
        ]);
    }
}
