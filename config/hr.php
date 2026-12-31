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
    'work_start' => '09:00',
    'work_end' => '18:00',
    'grace_minutes' => 10,
    'break_allowance_minutes' => 60,
    'break_warning_minutes' => 50,
    'auto_clock_out' => '23:59',
    'weekend_days' => '0,6',
    'currency' => 'USD',
    'two_level_leave_approval' => '0',
    'restrict_clock_in_ips' => '',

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
