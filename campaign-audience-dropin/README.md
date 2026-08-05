# Campaign Audience Filters — Drop-in Package

Portable package for the **First Dealer Direct** Laravel app. Makes campaign audience filters
**extensible** and adds new criteria without rewriting core campaign internals every time.

**Location (this repo):** `campaign-audience-dropin/`  
Copy these files into the live FDD app (or the extract under `_app_extract/First-Dealer-Direct-App`).

---

## What you get

| Area | Contents |
|------|----------|
| Filter registry | Register any filter by class + config |
| Existing filters | Makes, models, purchase date from, months after purchase |
| New filters | Require email, has/no VSC, min/max miles, exclude wholesalers |
| Resolver | Shared logic for UI preview + cron re-resolve |
| Controller trait | Drop-in replacement for audience preview API |
| UI partial | Accordion for the new filter fields |
| Integration guide | Exact paste points: `patches/INTEGRATION.md` |

**Existing campaigns keep working.** JSON keys `makes`, `models`, `date_from`, `months_after_purchase`, `is_one_off`, `one_off_email` are unchanged.

---

## Folder layout (copy mirror)

```text
campaign-audience-dropin/
├── README.md
├── patches/INTEGRATION.md
├── config/campaign_audience.php
├── app/
│   ├── Providers/CampaignAudienceServiceProvider.php
│   ├── Http/Controllers/Admin/Concerns/UsesCampaignAudienceResolver.php
│   └── Services/CampaignAudience/
│       ├── AudienceFilterRegistry.php
│       ├── AudienceResolver.php
│       ├── Contracts/AudienceFilter.php
│       ├── Support/DateParser.php
│       └── Filters/*.php
└── resources/views/admin/partials/campaign_audience_filters_extra.blade.php
```

---

## Install (copy + 4 wire-ups)

### 1. Copy files into Laravel app root

| From package | To FDD app |
|--------------|------------|
| `config/campaign_audience.php` | `config/campaign_audience.php` |
| `app/Services/CampaignAudience/**` | `app/Services/CampaignAudience/**` |
| `app/Providers/CampaignAudienceServiceProvider.php` | `app/Providers/…` |
| `app/Http/Controllers/Admin/Concerns/UsesCampaignAudienceResolver.php` | `app/Http/Controllers/Admin/Concerns/…` |
| `resources/views/admin/partials/campaign_audience_filters_extra.blade.php` | `resources/views/admin/partials/…` |

### 2. Register provider

```php
// Laravel 11: bootstrap/providers.php  OR  Laravel 10: config/app.php providers
App\Providers\CampaignAudienceServiceProvider::class,
```

Then: `php artisan config:clear`

### 3–5. Wire controller, cron, UI

Follow **`patches/INTEGRATION.md`** (controller trait, `ProcessCampaignMessagesCommand`, Alpine payload + blade include).

---

## New filter keys

| Key | Type | Effect |
|-----|------|--------|
| `require_email` | bool | Customer must have non-empty email |
| `has_vsc` | bool\|null | `true` / `false` / omit = any |
| `mileage_min` | int\|null | `vehicles.last_mileage` ≥ N |
| `mileage_max` | int\|null | `vehicles.last_mileage` ≤ N |
| `exclude_wholesalers` | bool | Drop customers with more than N purchases in any calendar year (default N=3) |

VSC names and wholesaler threshold live in `config/campaign_audience.php`.

---

## Adding another filter later

1. Implement `AudienceFilter` in `app/Services/CampaignAudience/Filters/MyFilter.php`
2. Add class to `config/campaign_audience.php` → `registry`
3. Toggle under `enabled`
4. Add UI control + pass `key()` in Apply/Save JSON

Resolver + cron pick it up automatically once wired (step 3 above).

---

## Design notes

- Resolver **reads** `deals` / `vehicles` / `customers` / `service_contracts`. Materializing targets still uses existing `campaign_targets` insert (same as today’s save/cron).
- **No migrations** and no changes to dealership source tables.
- Date handling accepts flatpickr (`m/d/Y …`) and keeps `date_from` as stored when you stop the cron from rewriting `audience_filter` (see INTEGRATION.md).

---

## Next: optional LEGS presets

If you want button/presets for LEGS #3/#4/#5 on the campaign page, say so—that can be a second small partial that only fills Alpine filter state and calls Apply.
