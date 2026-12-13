<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Print agent presence (ATB-13.15)
    |--------------------------------------------------------------------------
    |
    | An agent is online when its last call was less than `online_seconds` ago. When a paired
    | agent has been offline for `offline_alert_minutes`, at any hour of any day, the admins of the
    | project get one email until the agent is seen again.
    |
    */

    'online_seconds' => 15,

    'offline_alert_minutes' => 10,

];
