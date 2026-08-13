<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Creates / updates the FDD Direct tenant used for unknown-VIN full purchases
 * with Affirm authorize-now / capture-later.
 *
 * php artisan db:seed --class=FddDirectTenantSeeder
 */
class FddDirectTenantSeeder extends Seeder
{
    public function run(): void
    {
        $domain = config('manual_onboard.direct_tenant_domain', 'fdd-direct');
        $features = config('manual_onboard.direct_tenant_features', [
            'manual_onboard' => true,
            'affirm_manual_capture' => true,
            'affirm_only_one_time' => true,
            'partner_assignment_required' => true,
        ]);

        $tenant = Tenant::query()->where('domain', $domain)->first();

        $payload = [
            'domain' => $domain,
            'name' => 'FDD Direct',
            'status' => 'active',
            'support_email' => env('MANUAL_ONBOARD_SUPPORT_EMAIL', 'support@firstdealerdirect.com'),
            'features' => is_string($features) ? $features : json_encode($features),
            // Tune fees / century_code in admin after seed for “different rules”
        ];

        if ($tenant) {
            $tenant->fill($payload);
            $tenant->save();
            $this->command?->info("Updated tenant [{$domain}] id={$tenant->id}");
        } else {
            $tenant = Tenant::create($payload);
            $this->command?->info("Created tenant [{$domain}] id={$tenant->id}");
        }
    }
}
