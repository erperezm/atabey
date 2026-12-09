<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Print agent presence (ATB-13.15)
    |--------------------------------------------------------------------------
    |
    | An agent is online when its last call was less than `online_seconds` ago. When a paired
    | agent has been offline for `offline_alert_minutes` during business hours, the admins of the
    | project get one email until the agent is seen again. Business hours are in the time zone of
    | the app: ISO weekdays (1 Monday to 7 Sunday) and the hours from `start_hour` up to, but not
    | including, `end_hour`.
    |
    */

    'online_seconds' => 15,

    'offline_alert_minutes' => 10,

    'business_hours' => [
        'days' => [1, 2, 3, 4, 5, 6],
        'start_hour' => 7,
        'end_hour' => 19,
    ],

];
