<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class ManualOnboardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../config/manual_onboard.php',
            'manual_onboard'
        );
    }

    public function boot(): void
    {
        //
    }
}
