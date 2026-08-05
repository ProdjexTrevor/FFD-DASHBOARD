<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

class MileageMinFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'mileage_min';
    }

    public function label(): string
    {
        return 'Mileage (min)';
    }

    public function uiType(): string
    {
        return 'number';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.mileage_min', true);
    }

    public function validate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value) || (int) $value < 0) {
            return 'mileage_min must be a non-negative number';
        }

        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        $min = (int) $value;

        return $dealQuery->whereHas('vehicle', function ($q) use ($min) {
            $q->whereNotNull('last_mileage')
                ->where('last_mileage', '>=', $min);
        });
    }
}
