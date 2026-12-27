<?php

return [
    /*
    |--------------------------------------------------------------------------
    | War Types
    |--------------------------------------------------------------------------
    |
    | Valid war declaration types supported by Politics & War. Federated war
    | plans are validated against these keys.
    |
    */
    'war_types' => [
        'ordinary' => 'Ordinary',
        'raid' => 'Raid',
        'attrition' => 'Attrition',
    ],

    /*
    |--------------------------------------------------------------------------
    | Slot Capacity Defaults
    |--------------------------------------------------------------------------
    |
    | Offensive slot caps determine whether a member can take a blockade relief
    | request. Project modifiers are keyed by the PW project slug and applied as
    | additive adjustments (positive opens slots, negative reserves them).
    |
    */
    'slot_caps' => [
        'default_offensive' => 6,
        'project_modifiers' => [
            'space_program' => 1, // TODO make this accurate
            'advanced_urban_planning' => 1,
            'activity_center' => 1,
            'vital_defense_system' => -1,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Activity Window
    |--------------------------------------------------------------------------
    |
    | How recently a member must have been active to be suggested for blockade
    | relief.
    |
    */
    'plan_defaults' => [
        'activity_window_hours' => 72,
    ],
];
