# FDD Direct — Manual VIN & Partner Assignment

**Ticket:** CR-08-13  
**Audience:** Product, ops, dealership staff, customer support

---

## Overview

Customers can still start with a VIN. If we **don’t have that vehicle in our system**, they no longer hit a dead end. They can:

1. **Enter their info and buy now**, or  
2. **Contact us** and wait for a callback.

Purchases started this way go through **FDD Direct**. Payment is **authorized** (held) with Affirm but **not drawn** until an admin assigns a **partner dealership**. That assignment completes the sale.

---

## Customer experience

### Step 1 — Enter VIN
Customer opens a dealership warranty page and enters their VIN (same as today).

### Step 2 — VIN not found → choose a path

**Screen title:** We couldn't find that VIN  
**Subtitle:** Choose how you'd like to continue.

#### Option A — Enter your info and finish purchase
Customer is told:

- Add vehicle and contact details, then complete checkout.
- Payment is **authorized today** — we **won’t take the money yet**.
- We’ll contact them to match the **best partner dealership**.
- If the car needs an **inspection**, we’ll arrange that when we reach out.

They continue to a form (name, contact, address, year/make/model/mileage, optional VIN, password), then go through the normal coverage → documents → signature → **Affirm** checkout.

#### Option B — Prefer to talk first?
Customer leaves contact info on the existing lead form. The team follows up; no purchase is started.

### Step 3 — Affirm checkout
Customer finishes Affirm like a normal purchase.  
**Important:** Money is **held / authorized**, not captured. The car is **not** marked sold yet.

### Step 4 — We assign a partner (ops / admin)
After talking with the customer and picking a dealership, admin:

1. Opens **Awaiting partner assignment**.
2. Selects the partner dealership.
3. Clicks **Assign & complete**.

That single action:

- Moves the customer and vehicle to that dealership.
- **Draws** the Affirm payment.
- Completes the purchase (vehicle sold, or inspection if required).

If the sale shouldn’t proceed, admin can **Void auth** so the customer is not charged.

---

## Admin / ops experience

### Queue: “Awaiting partner assignment”
Lists Affirm-authorized purchases that need a partner.

| Column | Meaning |
|--------|---------|
| Customer | Name, email, phone |
| VIN / Vehicle | VIN and year/make/model |
| Amount | Authorized amount |
| Current tenant | Usually **FDD Direct** |
| Assign partner | Dropdown of active dealerships |
| Actions | **Assign & complete** or **Void auth** |

### Assign & complete (primary action)
Use when a partner dealership is chosen and the sale should finish.

**Does all of this:**

1. Reassigns customer, vehicle, deal, and order to that dealership.  
2. Captures Affirm (funds drawn).  
3. Marks the purchase paid and completes fulfillment.

### Void auth
Cancels the Affirm hold. Customer is not charged. Use if the customer backs out or can’t be matched.

### Capture (retry only)
Only needed if assignment moved the records but Stripe/Affirm capture failed. Retry drawing funds without picking a dealer again.

---

## What customers should hear (talking points)

- “We couldn’t find your VIN in our system, but you can still get coverage.”
- “You can buy now online, or leave your info and we’ll call you.”
- “If you buy now, Affirm only **authorizes** today. We don’t take the money until we place you with a partner store.”
- “We’ll help with dealership matching and any inspection after we connect.”

---

## What this is *not*

- It does **not** change the normal path when the VIN **is** already in the system (register / login / resume as today).
- It does **not** auto-pick a dealership for the customer.
- It does **not** charge Affirm until **Assign & complete** (or a retry Capture).

---

## FAQ

**Q: Can they use a real VIN on the manual form?**  
Yes. VIN is optional; if provided it must be 17 characters. If blank, the system creates an internal placeholder so checkout can continue.

**Q: Which dealership “owns” the sale after assign?**  
The partner dealership selected in admin. Before assign, records live under **FDD Direct**.

**Q: How long can an authorization sit?**  
About **30 days** (Affirm/Stripe). If not captured in time, the hold expires and the customer isn’t charged — ops should assign or void before then.

**Q: What if the VIN already exists at the partner store?**  
Assign is blocked until the duplicate is resolved, so the partner’s existing vehicle record isn’t overwritten.
