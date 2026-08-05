<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * has_vsc = true  → VIN has matching VSC service_contracts row for the deal tenant
 * has_vsc = false → VIN has none
 * has_vsc = null  → no filter
 */
class HasVscFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'has_vsc';
    }

    public function label(): string
    {
        return 'Has vehicle service contract (VSC)';
    }

    public function uiType(): string
    {
        return 'boolean_tri';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.has_vsc', true);
    }

    public function validate(mixed $value): ?string
    {
        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        if ($value === null || $value === '') {
            return $dealQuery;
        }

        $hasVsc = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        $method = $hasVsc ? 'whereExists' : 'whereNotExists';
        $names = array_values(array_filter(config('campaign_audience.vsc_contract_names', [])));

        return $dealQuery->{$method}(function ($sub) use ($names) {
            $sub->selectRaw('1')
                ->from('service_contracts')
                ->whereColumn('service_contracts.vin', 'deals.vin')
                ->whereColumn('service_contracts.tenant_id', 'deals.tenant_id');

            if ($names !== []) {
                $sub->whereIn('service_contracts.name', $names);
            } else {
                $sub->where('service_contracts.name', 'like', '%VSC%');
            }
        });
    }
}
