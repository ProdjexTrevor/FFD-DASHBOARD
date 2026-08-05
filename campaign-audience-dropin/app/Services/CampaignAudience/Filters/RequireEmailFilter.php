<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

class RequireEmailFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'require_email';
    }

    public function label(): string
    {
        return 'Require email address';
    }

    public function uiType(): string
    {
        return 'boolean';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.require_email', true);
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

        return $dealQuery->whereHas('vehicle.customer', function ($q) {
            $q->whereNotNull('email')->where('email', '!=', '');
        });
    }
}
