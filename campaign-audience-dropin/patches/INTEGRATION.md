# Integration patches — paste into existing FDD app files

After copying the drop-in files, apply these small edits. **No DB migration required.**

---

## 1. Register provider

### Laravel 11+ (`bootstrap/providers.php`)

```php
return [
    App\Providers\AppServiceProvider::class,
    // ...
    App\Providers\CampaignAudienceServiceProvider::class,
];
```

### Laravel 10 (`config/app.php` → `providers`)

```php
App\Providers\CampaignAudienceServiceProvider::class,
```

Clear config cache after first deploy:

```bash
php artisan config:clear
```

---

## 2. `CampaignsApiController.php`

### A. Imports + trait

Near the top of the class:

```php
use App\Http\Controllers\Admin\Concerns\UsesCampaignAudienceResolver;

class CampaignsApiController extends Controller
{
    use UsesCampaignAudienceResolver;
```

### B. Replace `getDealsAgainstTargetAudience` body

```php
public function getDealsAgainstTargetAudience(Request $request)
{
    return $this->resolveAudiencePreviewResponse($request);
}
```

(You can delete the old method body; the trait mirrors the previous JSON shape.)

### C. Update `saveTargetAudience` filter storage

Where multi-filter builds `$audienceFilter` (else branch), replace the hand-built array:

**Before:**

```php
$audienceFilter = [
    'is_one_off' => false,
    'makes' => $makes,
    'models' => $models,
    'date_from' => $dateFrom,
    'months_after_purchase' => $months_after_purchase,
];
```

**After:**

```php
$normalized = $this->audienceFilterPayloadOrError($request);
if ($normalized instanceof \Illuminate\Http\JsonResponse) {
    return $normalized;
}
$audienceFilter = $normalized;
```

Also relax the “at least one filter” check so new fields count. Replace:

```php
if (empty($makes) && empty($models) && empty($dateFrom) && empty($dateTo)) {
```

with:

```php
$probe = $this->audienceFilterPayloadOrError($request);
if ($probe instanceof \Illuminate\Http\JsonResponse) {
    return $probe;
}
// use $probe later as $audienceFilter when saving (avoid calling twice if you want)
```

Minimal approach: keep customer_list validation, then when saving always:

```php
if ($isOneOff) {
    $audienceFilter = [
        'is_one_off' => true,
        'one_off_email' => $oneOffEmail,
    ];
    $audienceType = 'customer';
} else {
    $normalized = $this->audienceFilterPayloadOrError($request);
    if ($normalized instanceof \Illuminate\Http\JsonResponse) {
        return $normalized;
    }
    $audienceFilter = $normalized;
    $audienceType = 'vehicle';
}
```

And change the early multi-mode filter validation to only require `customer_list` (filters validated inside normalizer). If you prefer not touching early validation yet, at least ensure Apply uses the trait so UI can pass the new keys.

---

## 3. `ProcessCampaignMessagesCommand.php`

In `checkUpdateTargetAudience`, replace the whole multi-filter query block with:

```php
private function checkUpdateTargetAudience(Campaign $campaign)
{
    $raw = $campaign->audience_filter;
    $audienceFilter = is_array($raw) ? $raw : json_decode($raw ?? '[]', true);
    $campaignId = $campaign->id;

    if (empty($audienceFilter['is_one_off'])) {
        $existingCustomerIds = \App\Models\CampaignTarget::where('campaign_id', $campaignId)
            ->pluck('customer_id')
            ->toArray();

        $campaign = Campaign::with('tenants')->findOrFail($campaignId);

        $rows = app(\App\Services\CampaignAudience\AudienceResolver::class)
            ->resolveTargetRows($campaign, $audienceFilter ?? []);

        if (empty($rows)) {
            \Log::info('No valid customers found to save for campaign '.$campaign->id);
            return;
        }

        $newCustomerIds = array_column($rows, 'customer_id');
        $addedCustomerIds = array_diff($newCustomerIds, $existingCustomerIds);

        if (! empty($addedCustomerIds)) {
            $addedRows = array_values(array_filter($rows, function ($row) use ($addedCustomerIds) {
                return in_array($row['customer_id'], $addedCustomerIds, true);
            }));
            \Log::info('New target audience rows added for campaign '.$campaignId, [
                'count' => count($addedRows),
                'rows' => $addedRows,
            ]);
        } else {
            \Log::info('No new customers added to campaign '.$campaignId);
        }

        \App\Models\CampaignTarget::where('campaign_id', $campaignId)->delete();
        \App\Models\CampaignTarget::insert($rows);

        // Do NOT rewrite audience_filter here — preserve original date formats & new keys.
    }
}
```

This fixes the old behavior that re-saved `date_from` as `Y-m-d` after parsing.

---

## 4. `detailed_campaign_page.blade.php` UI

### A. Include partial

After the Purchase date accordion (still inside `x-show="!singleCustomerFormVisible"` / multi-filter area), add:

```blade
@include('admin.partials.campaign_audience_filters_extra')
```

### B. Alpine `data()` defaults

In the component `return { ... }`, add:

```js
extraFiltersOpen: false,
requireEmail: false,
hasVsc: '',          // '', 'true', 'false'
mileageMin: '',
mileageMax: '',
excludeWholesalers: false,
```

### C. Apply payload (multi mode)

Where you set `payload.makes` / `payload.models` / etc., also set:

```js
payload.require_email = this.requireEmail;
payload.has_vsc = this.hasVsc === '' ? null : this.hasVsc === 'true';
payload.mileage_min = this.mileageMin === '' ? null : this.mileageMin;
payload.mileage_max = this.mileageMax === '' ? null : this.mileageMax;
payload.exclude_wholesalers = this.excludeWholesalers;
```

Do the **same** in `saveTargetAudience` multi-mode payload.

### D. Restore saved filters in `fetchInitialLoadData`

Inside `if (campaign.audience_filter)` multi branch:

```js
this.requireEmail = !!filters.require_email;
if (filters.has_vsc === true) this.hasVsc = 'true';
else if (filters.has_vsc === false) this.hasVsc = 'false';
else this.hasVsc = '';
this.mileageMin = filters.mileage_min ?? '';
this.mileageMax = filters.mileage_max ?? '';
this.excludeWholesalers = !!filters.exclude_wholesalers;
```

---

## 5. Payload JSON examples

**LEGS #5 style (has email, miles band, no VSC):**

```json
{
  "is_one_off": false,
  "require_email": true,
  "has_vsc": false,
  "mileage_min": 30000,
  "mileage_max": 84999,
  "date_from": "07/21/2025",
  "months_after_purchase": null,
  "exclude_wholesalers": true,
  "makes": [],
  "models": []
}
```

**Classic make filter (unchanged):**

```json
{
  "is_one_off": false,
  "makes": ["Honda"],
  "models": ["Accord"],
  "date_from": "01/01/2024",
  "months_after_purchase": 24
}
```

---

## 6. Smoke test

1. Open a draft campaign → Target audience.
2. Set **Require email** + **No VSC** + mileage 30000–85000 → Apply.
3. Confirm count looks sane vs prior exports.
4. Save Target Audience → reload page → filters restore.
5. Trigger/process campaign cron once → `campaign_targets` refresh without wiping `audience_filter` keys.

---

## Optional: feature flags

`config/campaign_audience.php` → `enabled.*` and `vsc_contract_names` / `wholesaler_max_purchases_per_year`.
