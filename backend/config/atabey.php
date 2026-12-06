<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application version
    |--------------------------------------------------------------------------
    |
    | Semantic version of the release. The release tooling (ATB-0.5) writes it
    | to APP_VERSION in the delivery package.
    |
    */

    'version' => env('APP_VERSION', '0.1.0'),

    /*
    |--------------------------------------------------------------------------
    | Supported UI languages
    |--------------------------------------------------------------------------
    |
    | API messages are translated into these languages. The first one is the
    | fallback when the client does not ask for a supported language.
    |
    */

    'locales' => ['en', 'es'],

];
