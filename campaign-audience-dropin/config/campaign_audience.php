<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Registered audience filters (order matters only for documentation;
    | date_from + months_after_purchase are applied as one unit in resolver)
    |--------------------------------------------------------------------------
    */
    'registry' => [
        \App\Services\CampaignAudience\Filters\MakesFilter::class,
        \App\Services\CampaignAudience\Filters\ModelsFilter::class,
        \App\Services\CampaignAudience\Filters\DateFromFilter::class,
        \App\Services\CampaignAudience\Filters\MonthsAfterPurchaseFilter::class,
        \App\Services\CampaignAudience\Filters\RequireEmailFilter::class,
        \App\Services\CampaignAudience\Filters\HasVscFilter::class,
        \App\Services\CampaignAudience\Filters\MileageMinFilter::class,
        \App\Services\CampaignAudience\Filters\MileageMaxFilter::class,
        \App\Services\CampaignAudience\Filters\ExcludeWholesalersFilter::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-filter enable switches (key() => bool)
    |--------------------------------------------------------------------------
    */
    'enabled' => [
        'makes' => true,
        'models' => true,
        'date_from' => true,
        'months_after_purchase' => true,
        'require_email' => true,
        'has_vsc' => true,
        'mileage_min' => true,
        'mileage_max' => true,
        'exclude_wholesalers' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | VSC detection for has_vsc filter
    | Exact service_contracts.name values. Empty list → name LIKE %VSC%.
    |--------------------------------------------------------------------------
    */
    'vsc_contract_names' => [
        'CENTURY VSC',
        'SWDS-CENTURY',
        'ZURICH',
        'FORD ESP',
        'ZURICH-VSC',
        'ZURICH VSC',
        'SWDS-CENTURY VSC',
        'AXIOM VSC',
        'Century - VSC',
        'HONDA CARE VSC',
        'SWDS VSC',
        'VSC-SOUTHWEST',
        'VSC-CENTURY',
        'ZURICH VSC 100K+',
        'UAC VSC',
        'ZURICH VSC (OVER 100K)',
        'SWDS TECH VSC',
        'SWDS VSC-CENTURY',
        'ZURICH - VSC (OVER 100K)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Wholesaler rule: customers with more than N purchases in any calendar year
    |--------------------------------------------------------------------------
    */
    'wholesaler_max_purchases_per_year' => 3,

    /*
    |--------------------------------------------------------------------------
    | Always-on constraints
    |--------------------------------------------------------------------------
    */
    'exclude_sold_vehicles' => true,
];
