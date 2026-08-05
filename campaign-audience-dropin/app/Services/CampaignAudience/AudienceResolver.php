<?php

namespace App\Services\CampaignAudience;

use App\Models\Campaign;
use App\Models\CampaignUnsubscribers;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Tenant;
use App\Services\CampaignAudience\Support\DateParser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AudienceResolver
{
    public function __construct(protected AudienceFilterRegistry $registry)
    {
    }

    /**
     * Normalize request / stored filter payload (shared keys).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalizePayload(array $input): array
    {
        $isOneOff = filter_var($input['is_one_off'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($isOneOff) {
            return [
                'is_one_off' => true,
                'one_off_email' => trim((string) ($input['one_off_email'] ?? '')),
            ];
        }

        $payload = [
            'is_one_off' => false,
            'makes' => array_values(array_filter((array) ($input['makes'] ?? []))),
            'models' => array_values(array_filter((array) ($input['models'] ?? []))),
            'date_from' => $input['date_from'] ?? null,
            'months_after_purchase' => $input['months_after_purchase'] ?? null,
            'require_email' => filter_var($input['require_email'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'has_vsc' => array_key_exists('has_vsc', $input) && $input['has_vsc'] !== '' && $input['has_vsc'] !== null
                ? filter_var($input['has_vsc'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null,
            'mileage_min' => $input['mileage_min'] !== '' && $input['mileage_min'] !== null
                ? (int) $input['mileage_min']
                : null,
            'mileage_max' => $input['mileage_max'] !== '' && $input['mileage_max'] !== null
                ? (int) $input['mileage_max']
                : null,
            'exclude_wholesalers' => filter_var($input['exclude_wholesalers'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        // Keep date_from in original UI format when saving display; parse only at apply time.
        return $payload;
    }

    /**
     * Validate multi-filter payload has at least one active criterion.
     */
    public function validateHasCriteria(array $payload): ?string
    {
        if (! empty($payload['is_one_off'])) {
            if (empty($payload['one_off_email'])) {
                return 'One-off email is required';
            }

            return null;
        }

        $hasLegacy = ! empty($payload['makes'])
            || ! empty($payload['models'])
            || ! empty($payload['date_from'])
            || ! empty($payload['months_after_purchase']);

        $hasNew = ! empty($payload['require_email'])
            || $payload['has_vsc'] !== null
            || $payload['mileage_min'] !== null
            || $payload['mileage_max'] !== null
            || ! empty($payload['exclude_wholesalers']);

        if (! $hasLegacy && ! $hasNew) {
            return 'Please provide at least one filter (make, model, date, miles, VSC, or email requirement)';
        }

        foreach ($this->registry->all() as $filter) {
            if (! $filter->enabled()) {
                continue;
            }
            $key = $filter->key();
            if (! array_key_exists($key, $payload)) {
                continue;
            }
            $value = $payload[$key];
            if ($value === null || $value === '' || $value === [] || $value === false) {
                continue;
            }
            if ($error = $filter->validate($value)) {
                return $error;
            }
        }

        return null;
    }

    /**
     * Build Deal query for multi-vehicle audience mode.
     *
     * @param  array<string, mixed>  $payload
     */
    public function buildDealQuery(Campaign $campaign, array $payload): Builder
    {
        $tenantIds = $campaign->tenants()->pluck('tenants.id')->toArray();
        if (empty($tenantIds)) {
            $tenantIds = $campaign->tenants->pluck('id')->toArray();
        }

        $query = Deal::query()
            ->with(['vehicle.customer'])
            ->whereIn('tenant_id', $tenantIds);

        if (config('campaign_audience.exclude_sold_vehicles', true)) {
            $query->whereHas('vehicle', function ($q) {
                $q->where('status', '!=', 'sold');
            });
        }

        $context = [
            'campaign' => $campaign,
            'tenant_ids' => $tenantIds,
            'payload' => $payload,
        ];

        // Date window is composite (from + months_after) — apply as one unit first for parity with legacy
        $dateFrom = DateParser::toYmd($payload['date_from'] ?? null);
        $dateTo = null;
        if (! empty($payload['months_after_purchase'])) {
            $dateTo = now()->subMonths((int) $payload['months_after_purchase'])->format('Y-m-d');
        }

        if ($dateFrom && $dateTo) {
            $query->whereHas('vehicle', function ($q) use ($dateFrom, $dateTo) {
                $q->whereRaw('DATE(purchase_date) BETWEEN ? AND ?', [$dateFrom, $dateTo]);
            });
        } elseif ($dateFrom) {
            $query->whereHas('vehicle', function ($q) use ($dateFrom) {
                $q->whereRaw('DATE(purchase_date) >= ?', [$dateFrom]);
            });
        } elseif ($dateTo) {
            $query->whereHas('vehicle', function ($q) use ($dateTo) {
                $q->whereRaw('DATE(purchase_date) <= ?', [$dateTo]);
            });
        }

        foreach ($this->registry->all() as $filter) {
            if (! $filter->enabled()) {
                continue;
            }

            // Skip filters handled above as composite date logic
            if (in_array($filter->key(), ['date_from', 'months_after_purchase'], true)) {
                continue;
            }

            $value = $payload[$filter->key()] ?? null;
            if ($value === null || $value === '' || $value === [] || $value === false) {
                continue;
            }

            $query = $filter->apply($query, $value, $context);
        }

        return $query;
    }

    /**
     * One-off customer → deals for that customer in campaign tenants.
     *
     * @return array{ok:bool,message?:string,status?:int,query?:Builder,customer?:Customer}
     */
    public function buildOneOffQuery(Campaign $campaign, string $email): array
    {
        $tenantIds = $campaign->tenants()->pluck('tenants.id')->toArray();
        if (empty($tenantIds)) {
            $tenantIds = $campaign->tenants->pluck('id')->toArray();
        }

        $customer = Customer::query()->where('email', $email)->first();
        if (! $customer) {
            return ['ok' => false, 'message' => 'No customer found with this email address', 'status' => 404];
        }

        if (! in_array($customer->tenant_id, $tenantIds, true)) {
            $tenantName = optional(Tenant::find($customer->tenant_id))->name ?? 'Unknown';

            return [
                'ok' => false,
                'message' => "This customer belongs to a different tenant ({$tenantName}) that is not associated with this campaign",
                'status' => 403,
            ];
        }

        $query = Deal::query()
            ->with(['vehicle.customer'])
            ->whereHas('vehicle', function ($q) use ($customer) {
                $q->where('customer_id', $customer->id);
            })
            ->where('tenant_id', $customer->tenant_id);

        return ['ok' => true, 'query' => $query, 'customer' => $customer];
    }

    /**
     * Map deals to UI/preview rows.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function mapDealsToRows(Collection $deals, Campaign $campaign, bool $includeUnsubFlag = true): Collection
    {
        return $deals->map(function ($deal) use ($campaign, $includeUnsubFlag) {
            $vehicle = $deal->vehicle;
            $customer = $vehicle->customer ?? null;

            $row = [
                'vehicle_id' => $deal->id,
                'deal_id' => $deal->id,
                'customer_id' => $customer?->id,
                'tenant_id' => $deal->tenant_id,
                'customer_name' => $customer?->name,
                'customer_email' => $customer?->email ?? null,
                'customer_phone' => $customer?->phone ?? null,
                'vehicle_name' => trim(($vehicle->year ?? '').' '.($vehicle->make ?? '').' '.($vehicle->model ?? '')) ?: null,
                'vin' => $deal->vin,
                'purchase_date' => $vehicle->purchase_date ?? null,
                'last_mileage' => $vehicle->last_mileage ?? null,
                'notes' => null,
                'status' => $vehicle->status ?? 'new',
                'last_touch_point' => $vehicle->last_touch_point ?? null,
            ];

            try {
                $row['notes'] = $vehicle?->vehicleNotes?->first();
            } catch (\Throwable) {
                $row['notes'] = null;
            }

            if ($includeUnsubFlag) {
                $row['is_unsubscribed'] = $customer
                    ? CampaignUnsubscribers::where('customer_id', $customer->id)
                        ->where('type', $campaign->type)
                        ->exists()
                    : false;
            }

            return $row;
        });
    }

    /**
     * Rows suitable for campaign_targets insert (caller writes DB).
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function resolveTargetRows(Campaign $campaign, array $payload): array
    {
        $payload = $this->normalizePayload($payload);

        if (! empty($payload['is_one_off'])) {
            $oneOff = $this->buildOneOffQuery($campaign, (string) $payload['one_off_email']);
            if (! $oneOff['ok']) {
                return [];
            }
            $deals = $oneOff['query']->get();
        } else {
            $deals = $this->buildDealQuery($campaign, $payload)->get();
        }

        $rows = [];
        foreach ($deals as $deal) {
            $vehicle = $deal->vehicle;
            $customer = $vehicle->customer ?? null;
            if (! $vehicle || ! $customer) {
                continue;
            }

            $rows[] = [
                'campaign_id' => (int) $campaign->id,
                'customer_id' => $customer->id,
                'tenant_id' => $deal->tenant_id,
                'vehicle_id' => $vehicle->id,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        return $rows;
    }
}
