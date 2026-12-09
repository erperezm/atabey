<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application version
    |--------------------------------------------------------------------------
    |
    | Semantic version of the release. The package build writes it to the VERSION
    | file of the core, so an update replaces it together with the code (an APP_VERSION
    | inside .env would keep the old number).
    |
    */

    'version' => is_file($versionFile = base_path('VERSION'))
        ? trim((string) file_get_contents($versionFile))
        : env('APP_VERSION', '0.1.0-dev'),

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

    /*
    |--------------------------------------------------------------------------
    | Business modules with role permissions (ATB-2.4)
    |--------------------------------------------------------------------------
    |
    | Each module story appends its name here (for example 'products'). It then gets the
    | standard actions view, create, update, void, delete and correct as permissions
    | `<module>.<action>`, assigned to the roles by App\Projects\Permissions. After a release
    | adds a module, the updater rebuilds the permission tables.
    */
    'modules' => ['categories', 'units', 'products', 'suppliers', 'customers', 'expense_categories', 'expenses', 'purchases', 'shrinkage_reasons', 'sales', 'payables', 'supplier_payments', 'receivables', 'customer_payments', 'sale_returns'],

    /*
    |--------------------------------------------------------------------------
    | Scheduler (ATB-0.17)
    |--------------------------------------------------------------------------
    |
    | A single cron job in cPanel runs `php artisan schedule:run` every minute;
    | the delivery queue, backups and notices hang from it. The heartbeat file
    | tells the installer and the admin whether that job really runs.
    |
    */

    'scheduler' => [
        'heartbeat_path' => storage_path('app/scheduler.heartbeat'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Web installer (ATB-0.8)
    |--------------------------------------------------------------------------
    |
    | The installer runs from the browser on hosting without SSH. It is protected by a
    | secret token kept in a file inside the core, and it locks itself once it finishes.
    |
    */

    'install' => [
        // File with the secret token. You create it by hand; at least 20 characters.
        'token_path' => base_path('install.token'),
        'token_min_length' => 20,
        // Written when the installation or an update finishes (version, token fingerprint).
        'record_path' => storage_path('app/installed.json'),
        'env_path' => base_path('.env'),
        'env_example_path' => base_path('.env.example'),
        'min_php_version' => '8.4.0',
        'timezone' => 'America/Santo_Domingo',
        // Freeze the config after installing/updating (faster boot). Tests turn it off.
        'cache_config' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Production security (ATB-0.13)
    |--------------------------------------------------------------------------
    |
    | HTTPS is enforced once the app is installed on an https:// address (the
    | installer writes APP_URL). ATABEY_FORCE_HTTPS can override it either way.
    | Trusted proxies are only needed when a proxy or CDN terminates TLS in front
    | of the server: a comma-separated list of addresses, or * for all of them.
    |
    */

    'security' => [
        'force_https' => (bool) env(
            'ATABEY_FORCE_HTTPS',
            env('APP_ENV', 'production') === 'production' && str_starts_with((string) env('APP_URL', ''), 'https://'),
        ),
        // Seconds the browser must keep using HTTPS only. Sent on secure responses.
        'hsts_max_age' => 31536000,
        'trusted_proxies' => env('TRUSTED_PROXIES'),
        // Requests per minute and user (or IP address when signed out) for the whole API.
        'api_rate_limit' => (int) env('ATABEY_API_RATE_LIMIT', 120),
    ],

    'delivery' => [
        // Emails sent each hour at most: shared hosting caps what one account may send (ATB-13.8).
        // What is over waits in the queue for the next hour. Set it to the hosting's limit.
        'mail_hourly_limit' => (int) env('MAIL_HOURLY_LIMIT', 100),
        // Minutes to wait before each new attempt of a failed delivery; when they run out it is given up.
        'retry_minutes' => [1, 5, 15],
    ],

];
