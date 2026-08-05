<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Drops customers with more than N deals in any single calendar year (default 3).
 * Mirrors the "exclude wholesalers" heuristic used on dashboard LEGS/purchase exports.
 */
class ExcludeWholesalersFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'exclude_wholesalers';
    }

    public function label(): string
    {
        return 'Exclude wholesalers';
    }

    public function uiType(): string
    {
        return 'boolean';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.exclude_wholesalers', true);
    }

    public function validate(mixed $value): ?string
    {
        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        if (! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return $dealQuery;
        }

        $threshold = (int) config('campaign_audience.wholesaler_max_purchases_per_year', 3);
        $tenantIds = $context['tenant_ids'] ?? [];

        $wholesaleCustomerIds = DB::table('deals')
            ->join('vehicles', 'vehicles.id', '=', 'deals.vehicle_id')
            ->select('vehicles.customer_id')
            ->whereNotNull('vehicles.customer_id')
            ->whereNotNull('vehicles.purchase_date')
            ->when(! empty($tenantIds), fn ($q) => $q->whereIn('deals.tenant_id', $tenantIds))
            ->groupBy('vehicles.customer_id', DB::raw('YEAR(vehicles.purchase_date)'))
            ->havingRaw('COUNT(*) > ?', [$threshold])
            ->pluck('customer_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($wholesaleCustomerIds === []) {
            return $dealQuery;
        }

        return $dealQuery->whereHas('vehicle', function ($q) use ($wholesaleCustomerIds) {
            $q->whereNotIn('customer_id', $wholesaleCustomerIds);
        });
    }
}
