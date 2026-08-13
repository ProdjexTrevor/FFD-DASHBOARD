# Technical Design — Manual VIN Onboard, Affirm Hold, Partner Assignment

**Ticket:** CR-08-13  
**Package:** `manual-tenant-affirm-dropin/`  
**Target app:** First Dealer Direct Laravel (`First-Dealer-Direct-App`)  
**Install:** Copy package files + apply `patches/INTEGRATION.md`

---

## Goals

1. When `Vehicle` lookup by VIN fails, offer **choice UI** (manual buy vs contact lead).
2. Manual buy creates Customer + Vehicle + Deal under a dedicated **FDD Direct** tenant and enters the existing warranty wizard.
3. Affirm via existing Stripe Checkout uses **`capture_method=manual`** for that tenant → order status **`authorized`** (not paid).
4. Admin **Assign & complete** reassigns ownership to a partner tenant, **captures** Affirm, marks **paid**, fulfills vehicle.

Non-goals: native Affirm Direct API (bypass Stripe); changing happy-path for known VINs; auto dealership matching.

---

## Architecture

```mermaid
flowchart TD
  vinEntry[VIN entry on tenant site] --> lookup{Vehicle found?}
  lookup -->|yes| existing[Existing register/login/resume]
  lookup -->|no| choice[Choice UI]
  choice -->|Contact us| lead[Existing submit-lead]
  choice -->|Buy now| direct["/fdd-direct/manual-entry"]
  direct --> create[Create Customer Vehicle Deal User]
  create --> wizard[Warranty steps 2-5]
  wizard --> affirm[Stripe Checkout Affirm manual capture]
  affirm --> authorized[Order status authorized]
  authorized --> assign[Admin Assign and complete]
  assign --> reassign[tenant_id move]
  reassign --> capture[PI capture]
  capture --> paid[Order paid + vehicle sold]
```

### Tenancy

- Runtime tenancy remains **path-based** (`/{tenantDomain}/…` + `SetTenant`).
- Holding tenant domain: config `manual_onboard.direct_tenant_domain` (default `fdd-direct`).
- Features on `tenants.features` JSON:
  - `manual_onboard`
  - `affirm_manual_capture`
  - `affirm_only_one_time`
  - `partner_assignment_required`

Helper: `App\Support\TenantFeatures`.

---

## Feature breakdown

### 1. VIN missing → choice

| Item | Detail |
|------|--------|
| Trigger | `WarrantyStepsController::submitVin` — no `Vehicle` for VIN |
| Response | `to_choice_form: true` (+ `direct_tenant_domain`) when `manual_onboard.show_choice_when_vin_missing` |
| UI | `resources/views/warranty/partials/vin_not_found_choice.blade.php` |
| Alpine | `patches/input_vin_alpine.js` — `choiceForm`, `goManualEntry()`, `goContactForm()` |
| Buy now | Redirect `/{directDomain}/warranty/manual-entry?vin=…` |
| Contact | Existing `leadForm` / `submit-lead` on **current** tenant |

### 2. Manual onboard

| Item | Detail |
|------|--------|
| Routes | `GET warranty/manual-entry`, `POST api/manual-onboard` |
| Controller | `ManualOnboardController` |
| Service | `ManualOnboardService` |
| Guard | Tenant must have `features.manual_onboard` |
| Creates | `Customer`, `Vehicle`, `Deal` (stub `MANUAL-{id}`, `response.source=manual_onboard`), `User`, `WarrrantyStep` step 1 |
| VIN | Optional; if empty → unique 17-char placeholder `MANUAL{tenantPad}{random}` |
| Session | `current_application_vin`; redirect to existing step 2 URL |

### 3. Affirm authorize (hold)

| Item | Detail |
|------|--------|
| Existing path | `StripePaymentService::addUpdateInvoice` + Affirm PM in step 5 |
| Change | When `manual_capture` / `TenantFeatures::requiresAffirmManualCapture`: set Checkout `payment_intent_data.capture_method = manual` (+ Affirm PM options) |
| Helper | `AffirmHoldStripeService::checkoutSessionManualCaptureParams()` |
| Webhook | Trait `HandlesAffirmManualCapture::markAuthorizedIfAffirmHold` — if PI `requires_capture`, set Order/Invoice/WarrantyPurchase **`authorized`**; **do not** fulfill |
| Other tenants | Unchanged auto-capture behavior |

### 4. Partner assignment (completion trigger)

| Item | Detail |
|------|--------|
| Routes | `GET api/partner-dealerships`, `POST api/orders/{order}/assign-partner` |
| Controller | `PartnerAssignmentController` |
| Service | `PartnerAssignmentService::assignAndComplete` |
| UI | `admin/partials/affirm_authorized_orders.blade.php` |

**Sequence (Stripe-safe):**

1. Validate order `status=authorized`, PI present, target tenant active, no VIN collision on target.
2. **DB transaction:** reassign `customers.tenant_id`, `vehicles.tenant_id`, matching `deals.tenant_id`, `pg_orders.tenant_id`; write audit on `order.calculation.partner_assignment` and `deal.response`.
3. **Capture** PaymentIntent via Stripe.
4. Mark order/invoice/payment/warranty_purchase **`paid`**; set vehicle `sold` (or `inspection` if `inspection_required`).

If step 2 succeeds and step 3 fails: records sit on **partner** as `authorized` — retry with `POST …/capture-affirm`.

### 5. Void / retry capture

| Endpoint | Purpose |
|----------|---------|
| `POST …/void-affirm` | Cancel PI; order → `canceled` |
| `POST …/capture-affirm` | Capture only (no reassignment) |

---

## Data model touchpoints

| Table / model | Role |
|---------------|------|
| `tenants` | Direct tenant + `features` JSON; fee/`century_code` for Direct pricing rules |
| `customers` | Created on Direct; `tenant_id` updated on assign |
| `vehicles` | Manual create; scoped by tenant; reassigned on assign |
| `deals` | Stub required by wizard (`vehicle->deal`); reassigned on assign |
| `pg_orders` (`Order`) | Statuses: `pending` → `authorized` → `paid` / `canceled` |
| `pg_invoices` / `pg_payments` | Synced to `authorized` / `paid` |
| `warranty_purchases` | Status mirrors payment; `paid` unlocks `Vehicle::is_purchased` |
| `leads` | Unchanged contact path |

**Uniqueness:** Assign aborts if `(vin, target_tenant_id)` already exists on another vehicle.

**Package/rates:** Coverage package selected under Direct remains on the purchase; `order.calculation` snapshot preserves priced totals. Partner fee books are **not** recalculated at assign (by design for v1).

---

## Config

`config/manual_onboard.php`

- `show_choice_when_vin_missing`
- `direct_tenant_domain`
- `direct_tenant_features`
- `copy.*` — customer-facing strings

Seeder: `FddDirectTenantSeeder` creates/updates `fdd-direct`.

Provider: `ManualOnboardServiceProvider` merges config.

Env (optional):

```env
MANUAL_ONBOARD_TENANT_DOMAIN=fdd-direct
MANUAL_ONBOARD_SUPPORT_EMAIL=support@firstdealerdirect.com
```

---

## API reference (admin)

### List authorized orders
`GET /admin/api/affirm-authorized-orders`

### List partner dealerships
`GET /admin/api/partner-dealerships?exclude_direct=1`

### Assign partner (primary)
`POST /admin/api/orders/{order}/assign-partner`  
Body: `{ "tenant_id": 7 }`

Success: order `paid`, vehicle on partner tenant, Affirm captured.

### Capture only
`POST /admin/api/orders/{order}/capture-affirm`

### Void
`POST /admin/api/orders/{order}/void-affirm`

### Manual onboard (public, tenant-scoped)
`POST /{tenantDomain}/api/manual-onboard`  
Requires Direct tenant with `manual_onboard`.

---

## Security & ops notes

- Admin routes stay behind existing `admin` middleware.
- Capture/assign should be limited to trusted ops roles (same as other payment admin actions).
- Affirm auth window ~**30 days** — monitor `authorized` queue age.
- Prefer Stripe **sandbox** Affirm + manual capture before production keys.
- DT sync jobs: mark manual deals (`response.source=manual_onboard`) so imports don’t overwrite; confirm job filters if needed in production.

---

## Files in package

```text
config/manual_onboard.php
app/Support/TenantFeatures.php
app/Providers/ManualOnboardServiceProvider.php
app/Services/ManualOnboardService.php
app/Services/AffirmHoldStripeService.php
app/Services/PartnerAssignmentService.php
app/Http/Controllers/ManualOnboardController.php
app/Http/Controllers/Admin/AffirmCaptureController.php
app/Http/Controllers/Admin/PartnerAssignmentController.php
app/Http/Controllers/Concerns/HandlesAffirmManualCapture.php
resources/views/warranty/partials/vin_not_found_choice.blade.php
resources/views/warranty/pages/manual_entry.blade.php
resources/views/admin/partials/affirm_authorized_orders.blade.php
database/seeders/FddDirectTenantSeeder.php
patches/INTEGRATION.md
patches/input_vin_alpine.js
patches/StripePaymentService_addUpdateInvoice.reference.php
docs/USER_GUIDE.md
docs/TECHNICAL.md
```

---

## Test plan (technical)

1. Known VIN → unchanged paths.  
2. Unknown VIN → `to_choice_form`; Contact → lead created.  
3. Buy now → Direct manual-entry → Customer/Vehicle/Deal/User → step 2.  
4. Affirm sandbox → Order `authorized`; vehicle not sold; PI `requires_capture`.  
5. Assign partner → records’ `tenant_id` updated; PI captured; order `paid`; vehicle `sold`.  
6. Duplicate VIN on partner → assign rejected with clear error.  
7. Void → PI canceled; order `canceled`; customer not charged.  
8. Non-Direct tenant Affirm/card/ACH → still auto-capture as before.
