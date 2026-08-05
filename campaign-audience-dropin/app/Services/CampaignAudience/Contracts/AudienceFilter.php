<?php

namespace App\Services\CampaignAudience\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface AudienceFilter
{
    /** Payload / JSON key, e.g. "makes" */
    public function key(): string;

    public function label(): string;

    /** multi | date | number | boolean | text */
    public function uiType(): string;

    public function enabled(): bool;

    /** Return null if valid, otherwise human error message */
    public function validate(mixed $value): ?string;

    /**
     * Apply constraints to a Deal query builder.
     *
     * @param  array{campaign:\App\Models\Campaign, tenant_ids:array<int>, payload:array}  $context
     */
    public function apply(Builder $dealQuery, mixed $value, array $context = []): Builder;
}
