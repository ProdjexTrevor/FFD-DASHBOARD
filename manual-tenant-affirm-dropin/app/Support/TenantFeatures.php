<?php

namespace App\Support;

use App\Models\Tenant;

class TenantFeatures
{
    public static function from(?Tenant $tenant): array
    {
        if (! $tenant) {
            return [];
        }

        $features = $tenant->features ?? [];
        if (is_string($features)) {
            $decoded = json_decode($features, true);
            $features = is_array($decoded) ? $decoded : [];
        }

        return is_array($features) ? $features : [];
    }

    public static function enabled(?Tenant $tenant, string $key, bool $default = false): bool
    {
        $features = self::from($tenant);

        return (bool) ($features[$key] ?? $default);
    }

    public static function allowsManualOnboard(?Tenant $tenant): bool
    {
        return self::enabled($tenant, 'manual_onboard', false);
    }

    public static function requiresAffirmManualCapture(?Tenant $tenant): bool
    {
        return self::enabled($tenant, 'affirm_manual_capture', false);
    }

    public static function affirmOnlyOneTime(?Tenant $tenant): bool
    {
        return self::enabled($tenant, 'affirm_only_one_time', false);
    }

    public static function showVinMissingChoice(): bool
    {
        return (bool) config('manual_onboard.show_choice_when_vin_missing', true);
    }
}
