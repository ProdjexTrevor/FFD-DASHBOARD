<?php

namespace App\Providers;

use App\Services\CampaignAudience\AudienceFilterRegistry;
use App\Services\CampaignAudience\AudienceResolver;
use Illuminate\Support\ServiceProvider;

class CampaignAudienceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../config/campaign_audience.php',
            'campaign_audience'
        );

        $this->app->singleton(AudienceFilterRegistry::class, function ($app) {
            $registry = new AudienceFilterRegistry($app);
            $registry->registerMany(config('campaign_audience.registry', []));

            return $registry;
        });

        $this->app->singleton(AudienceResolver::class, function ($app) {
            return new AudienceResolver($app->make(AudienceFilterRegistry::class));
        });
    }

    public function boot(): void
    {
        //
    }
}
