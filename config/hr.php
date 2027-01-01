<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Workday defaults
    |--------------------------------------------------------------------------
    | These are the defaults. Admins can override each one from Settings,
    | and the stored value always wins over the value here.
    */
    'company_name' => env('HR_COMPANY_NAME', 'MetaLink Vision'),
    'company_address' => '',
    'company_number' => '',
    'company_email' => '',
    'company_phone' => '',
    'work_start' => '09:00',
    'work_end' => '18:00',
    'grace_minutes' => 10,
    'early_clock_in_minutes' => 59,
    'break_allowance_minutes' => 60,
    'break_warning_minutes' => 50,
    'auto_clock_out' => '23:59',
    'weekend_days' => '0,6',
    'currency' => env('HR_CURRENCY', 'GBP'),
    'restrict_clock_in_ips' => '',

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    | Comma-separated proxy IPs (or "*") in front of the app, e.g. a load balancer.
    | Needed so office IP restrictions see the employee's real IP address.
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
    |--------------------------------------------------------------------------
    | Performance score weights (percent, total 100)
    |--------------------------------------------------------------------------
    */
    'score_weights' => [
        'task_completion' => 30,
        'on_time_delivery' => 25,
        'attendance' => 20,
        'daily_reports' => 5,
        'manager_rating' => 20,
    ],
];
