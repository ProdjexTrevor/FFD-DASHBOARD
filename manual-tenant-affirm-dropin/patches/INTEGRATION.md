# INTEGRATION — Manual VIN choice + Affirm hold (CR-08-13)

Wire these edits into the live First Dealer Direct Laravel app after copying drop-in files.

---

## 0. Register provider + config

`bootstrap/providers.php` or `config/app.php` providers:

```php
App\Providers\ManualOnboardServiceProvider::class,
```

Optional `.env`:

```env
MANUAL_ONBOARD_TENANT_DOMAIN=fdd-direct
MANUAL_ONBOARD_SUPPORT_EMAIL=support@firstdealerdirect.com
```

```bash
php artisan config:clear
php artisan db:seed --class=FddDirectTenantSeeder
```

Ensure `Tenant` model casts or stores `features` (JSON string or array). If needed:

```php
// app/Models/Tenant.php
protected $casts = [
    // ...existing
    'features' => 'array',
];
```

If you cast to `array`, update the seeder to pass an array (not `json_encode`).

---

## 1. Routes (`routes/web.php`)

Inside the existing `{tenantDomain}` + `setTenant` group (same place as `submit-vin`):

```php
use App\Http\Controllers\ManualOnboardController;
use App\Http\Controllers\Admin\AffirmCaptureController;

Route::get('warranty/manual-entry', [ManualOnboardController::class, 'show']);
Route::post('api/manual-onboard', [ManualOnboardController::class, 'store']);
Route::get('api/manual-onboard/copy', [ManualOnboardController::class, 'copy']);
```

Inside `admin` middleware group:

```php
Route::get('api/affirm-authorized-orders', [AffirmCaptureController::class, 'index']);
Route::post('api/orders/{order}/capture-affirm', [AffirmCaptureController::class, 'capture']);
Route::post('api/orders/{order}/void-affirm', [AffirmCaptureController::class, 'void']);
```

Note: `Order` model uses table `pg_orders` — route model binding still works via `Order $order`.

---

## 2. `submitVin` — return choice form when VIN missing

In [`WarrantyStepsController::submitVin`](app/Http/Controllers/WarrantyStepsController.php), replace the “no vehicle” JSON block:

**Before:**

```php
if (!$vehicle) {
    return response()->json([
        'success' => true,
        'to_register' => false,
        'to_lead_form' => true,
        'to_login' => false,
    ]);
}
```

**After:**

```php
if (!$vehicle) {
    $showChoice = \App\Support\TenantFeatures::showVinMissingChoice();

    return response()->json([
        'success' => true,
        'to_register' => false,
        'to_choice_form' => $showChoice,
        'to_lead_form' => ! $showChoice,
        'to_login' => false,
        'direct_tenant_domain' => config('manual_onboard.direct_tenant_domain', 'fdd-direct'),
    ]);
}
```

---

## 3. `input_vin.blade.php` UI

1. After the VIN form card (still inside `x-data="stepOne()"`), include:

```blade
@include('warranty.partials.vin_not_found_choice')
```

2. In Alpine `stepOne()` data, add fields from `patches/input_vin_alpine.js`.

3. When `submitVin` succeeds, handle `to_choice_form` **before** `to_lead_form`.

4. Add `goManualEntry` / `goContactForm` methods (same patch file).

Manual purchase always opens on the **Direct tenant** (`fdd-direct`) so Affirm hold + partner-assignment rules apply. Contact stays on the current tenant lead form.

---

## 4. Stripe Checkout — Affirm manual capture for Direct tenant

In `StripePaymentService::addUpdateInvoice`, after building the base `$session` create array, merge hold params when the vehicle’s tenant requires it.

Simplest approach — at the call site in `submitStepFiveFinal` when building `$paymentApiPayload`, add:

```php
$paymentApiPayload['manual_capture'] = \App\Support\TenantFeatures::requiresAffirmManualCapture($vehicle->tenant);
```

Then in `addUpdateInvoice`:

```php
use App\Services\AffirmHoldStripeService;

$sessionParams = [
    'mode' => 'payment',
    'payment_method_types' => $stripePaymentMethod,
    // ... existing keys ...
    'payment_intent_data' => [
        'metadata' => [
            'external_id' => (string) $payload['external_id'],
            'invoice_number' => $payload['invoice_number'] ?? null,
        ],
    ],
    // line_items, metadata, urls...
];

if (!empty($payload['manual_capture'])) {
    $sessionParams = array_replace_recursive(
        $sessionParams,
        app(AffirmHoldStripeService::class)->checkoutSessionManualCaptureParams([
            'external_id' => (string) $payload['external_id'],
            'invoice_number' => $payload['invoice_number'] ?? null,
        ])
    );
}

$session = $this->stripe->checkout->sessions->create($sessionParams);
```

For Direct tenant, force Affirm one-time in the payment UI (`affirm_only_one_time` feature) — hide subscription options if present.

---

## 5. Webhook — `authorized` vs `paid`

In `WarrantyStepsController`:

```php
use App\Http\Controllers\Concerns\HandlesAffirmManualCapture;

class WarrantyStepsController extends Controller
{
    use HandlesAffirmManualCapture;
```

In `checkout.session.completed` one-time branch, **before** treating as paid:

```php
if ($this->markAuthorizedIfAffirmHold($order, $session)) {
    $this->logStripeActivity($order, 'Affirm authorized — awaiting partner assignment / capture', 'Payment authorized', true);
    break;
}
```

Keep existing `payment_intent.succeeded` → `paid` + fulfill path (runs after Capture).

Optional: handle `payment_intent.canceled` → status `canceled` (already partially present).

---

## 6. Admin: assign partner (reassign + capture + complete)

### Routes (admin group)

```php
use App\Http\Controllers\Admin\PartnerAssignmentController;
use App\Http\Controllers\Admin\AffirmCaptureController;

Route::get('api/affirm-authorized-orders', [AffirmCaptureController::class, 'index']);
Route::post('api/orders/{order}/capture-affirm', [AffirmCaptureController::class, 'capture']); // retry capture only
Route::post('api/orders/{order}/void-affirm', [AffirmCaptureController::class, 'void']);

Route::get('api/partner-dealerships', [PartnerAssignmentController::class, 'dealerships']);
Route::post('api/orders/{order}/assign-partner', [PartnerAssignmentController::class, 'assign']);
```

### UI

```blade
@include('admin.partials.affirm_authorized_orders')
```

### Staff workflow (primary)

1. Customer completes Affirm on FDD Direct → order status `authorized` (money held, not drawn).
2. Ops picks partner dealership in admin → **Assign & complete**.
3. That single action:
   - Moves Customer, Vehicle, Deal, Order to the partner `tenant_id`
   - Captures Affirm (draws funds)
   - Marks order / warranty purchase `paid` and vehicle `sold` (or `inspection` if flagged)
4. Or **Void auth** if not proceeding.

Audit trail is stored on `order.calculation.partner_assignment` and `deal.response`.

If reassignment succeeds but Stripe capture fails, the order stays `authorized` on the **partner** tenant — use **Capture** to retry funds only.

---

## 7. Layout note

`manual_entry.blade.php` extends `warranty.layout.landing_page` (same as `input_vin`).

---

## Smoke test

1. On any dealer site, enter unknown VIN → choice screen with cleaned copy.
2. **Continue** → `/fdd-direct/warranty/manual-entry?vin=...`
3. Submit form → lands on warranty step 2.
4. Complete Affirm sandbox → order `authorized`, vehicle not sold.
5. Admin Capture → `paid` + fulfillment.
6. Unknown VIN → **Contact us** → existing lead form still works.
