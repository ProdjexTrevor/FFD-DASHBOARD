<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Months after purchase" upper bound (as-of today).
 * Composite with date_from is handled in AudienceResolver.
 */
class MonthsAfterPurchaseFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'months_after_purchase';
    }

    public function label(): string
    {
        return 'Months after purchase (max age)';
    }

    public function uiType(): string
    {
        return 'number';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.months_after_purchase', true);
    }

    public function validate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value) || (int) $value < 0) {
            return 'months_after_purchase must be a non-negative number';
        }

        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        return $dealQuery;
    }
}
