<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

class MakesFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'makes';
    }

    public function label(): string
    {
        return 'Makes';
    }

    public function uiType(): string
    {
        return 'multi';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.makes', true);
    }

    public function validate(mixed $value): ?string
    {
        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        $makes = array_values(array_filter((array) $value));
        if ($makes === []) {
            return $dealQuery;
        }

        return $dealQuery->whereHas('vehicle', function ($q) use ($makes) {
            $q->whereIn('make', $makes);
        });
    }
}
