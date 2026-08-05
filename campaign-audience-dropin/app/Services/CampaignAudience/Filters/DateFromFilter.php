<?php

namespace App\Services\CampaignAudience\Filters;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use App\Services\CampaignAudience\Support\DateParser;
use Illuminate\Database\Eloquent\Builder;

/**
 * Standalone "purchase on/after" filter.
 * When used with MonthsAfterPurchaseFilter, AudienceResolver applies composite BETWEEN logic instead.
 */
class DateFromFilter implements AudienceFilter
{
    public function key(): string
    {
        return 'date_from';
    }

    public function label(): string
    {
        return 'Purchase date from';
    }

    public function uiType(): string
    {
        return 'date';
    }

    public function enabled(): bool
    {
        return (bool) config('campaign_audience.enabled.date_from', true);
    }

    public function validate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! DateParser::toYmd($value)) {
            return 'Invalid purchase date (date_from)';
        }

        return null;
    }

    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder
    {
        // Composite date handling lives in AudienceResolver for legacy parity.
        return $dealQuery;
    }
}
