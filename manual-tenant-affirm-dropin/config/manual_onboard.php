<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Enable choice UI when VIN is not found (all tenants that use input_vin)
    |--------------------------------------------------------------------------
    */
    'show_choice_when_vin_missing' => true,

    /*
    |--------------------------------------------------------------------------
    | Tenant domain used for FDD Direct / partner-assignment flow
    |--------------------------------------------------------------------------
    */
    'direct_tenant_domain' => env('MANUAL_ONBOARD_TENANT_DOMAIN', 'fdd-direct'),

    /*
    |--------------------------------------------------------------------------
    | Default features applied to the Direct tenant (also set by seeder)
    |--------------------------------------------------------------------------
    */
    'direct_tenant_features' => [
        'manual_onboard' => true,
        'affirm_manual_capture' => true,
        'affirm_only_one_time' => true,
        'partner_assignment_required' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer-facing copy
    |--------------------------------------------------------------------------
    */
    'copy' => [
        'choice_title' => "We couldn't find that VIN",
        'choice_subtitle' => 'Choose how you\'d like to continue.',

        'buy_title' => 'Enter your info and finish purchase',
        'buy_intro' => 'Add your vehicle and contact details, then complete checkout.',
        'buy_bullets' => [
            'Your payment is authorized today — we won\'t take the money yet.',
            'We\'ll contact you to match you with the best partner dealership.',
            'If your car needs an inspection, we\'ll arrange that when we reach out.',
        ],
        'buy_cta' => 'Continue',

        'contact_title' => 'Prefer to talk first?',
        'contact_intro' => 'Leave your info and our team will get back to you.',
        'contact_cta' => 'Contact us',

        'manual_page_title' => 'Tell us about your vehicle',
        'manual_page_intro' => 'Enter your details below. After you finish checkout, your payment is held (authorized) until we assign a partner dealership.',
    ],
];
