<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

class ModelsFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'models';
    }

    public function label(): string
    {
        return 'Models';
    }

    public function uiType(): string
    {
        return 'multi';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.models', true);
    }

    public function validate(mixed $value): ?string
    {
        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        $models = array_values(array_filter((array) $value));
        if ($models === []) {
            return $dealQuery;
        }

        return $dealQuery->whereHas('vehicle', function ($q) use ($models) {
            $q->whereIn('model', $models);
        });
    }
}
