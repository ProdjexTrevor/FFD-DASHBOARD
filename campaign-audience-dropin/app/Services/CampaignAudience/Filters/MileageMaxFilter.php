<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

class MileageMaxFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'mileage_max';
    }

    public function label(): string
    {
        return 'Mileage (max)';
    }

    public function uiType(): string
    {
        return 'number';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.mileage_max', true);
    }

    public function validate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value) || (int) $value < 0) {
            return 'mileage_max must be a non-negative number';
        }

        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        $max = (int) $value;

        return $dealQuery->whereHas('vehicle', function ($q) use ($max) {
            $q->whereNotNull('last_mileage')
                ->where('last_mileage', '<=', $max);
        });
    }
}
