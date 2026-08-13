# Manual VIN Onboard + Affirm Hold — Drop-in Package

**Ticket:** CR-08-13  
**For:** First Dealer Direct Laravel app (`First-Dealer-Direct-App`)

When a customer enters a VIN that is **not in the database**, show a choice:

1. **Enter info and buy now** — manual vehicle/customer entry, full warranty checkout, Affirm **authorize only**
2. **Contact us** — existing lead form

Money is authorized at checkout and **not drawn** until admin **Assign & complete**s a partner dealership (that action captures Affirm and finishes the purchase).

---

## Copy (customer-facing)

### Choice screen
> **We couldn't find that VIN**  
> Choose how you'd like to continue.

### Buy now card
> **Enter your info and finish purchase**  
> Add your vehicle and contact details, then complete checkout.  
>
> **What happens next**  
> - Your payment is authorized today — we won't take the money yet.  
> - We'll contact you to match you with the best partner dealership.  
> - If your car needs an inspection, we'll arrange that when we reach out.

### Contact card
> **Prefer to talk first?**  
> Leave your info and our team will get back to you.

---

## Install

Copy into the Laravel app root (mirror paths):

```text
config/manual_onboard.php
app/Support/TenantFeatures.php
app/Services/ManualOnboardService.php
app/Services/AffirmHoldStripeService.php   (methods to merge OR call from StripePaymentService)
app/Http/Controllers/ManualOnboardController.php
app/Http/Controllers/Admin/AffirmCaptureController.php
app/Http/Controllers/Admin/PartnerAssignmentController.php
app/Services/PartnerAssignmentService.php
app/Http/Controllers/Concerns/HandlesAffirmManualCapture.php
resources/views/warranty/partials/vin_not_found_choice.blade.php
resources/views/warranty/pages/manual_entry.blade.php
resources/views/admin/partials/affirm_authorized_orders.blade.php
database/seeders/FddDirectTenantSeeder.php
patches/INTEGRATION.md
```

Then follow **`patches/INTEGRATION.md`** (required wire-ups: routes, `submitVin` response, Stripe checkout, webhook, provider/config).

**Docs**

- [User guide](docs/USER_GUIDE.md) — customer + ops  
- [Technical design](docs/TECHNICAL.md) — architecture, APIs, data model  

```bash
php artisan config:clear
php artisan db:seed --class=FddDirectTenantSeeder
```

---

## Affirm + partner assignment

| Step | What happens |
|------|----------------|
| Customer completes Affirm | PaymentIntent `requires_capture`; order → `authorized` (held, not drawn) |
| Admin **Assign & complete** | Reassign Customer/Vehicle/Deal/Order to partner tenant → capture Affirm → `paid` + vehicle sold |
| Auth unused ~30 days | Stripe cancels; order → `canceled` |

**Assign partner is the trigger** that runs capture and completes the purchase. Standalone Capture remains available if assign moved the records but Stripe capture failed.

Only tenants with `features.affirm_manual_capture = true` (seeded Direct tenant) use hold capture. Other dealerships keep today's auto-capture.

---

## Success checks

1. Unknown VIN → choice screen (not straight to lead only).  
2. Manual path creates Customer + Vehicle + Deal and enters wizard.  
3. Affirm checkout leaves order `authorized` (vehicle not sold yet).  
4. Admin picks partner → **Assign & complete** moves tenant, captures Affirm, marks paid/sold.
