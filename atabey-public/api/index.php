<?php

/*
|--------------------------------------------------------------------------
| Atabey API front controller (public part)
|--------------------------------------------------------------------------
|
| This is the only file of the PHP side that lives in public_html. It loads the
| application from the private core folder.
|
| >>> THE ONLY PLACE TO CONFIGURE <<<
|
| Set ATABEY_CORE_PATH to the absolute path of the atabey-core folder, for example
| '/home/youruser/atabey-core'. It must be OUTSIDE public_html.
|
| When it is left empty, the core is expected next to public_html:
|   public part in public_html            -> /home/youruser/atabey-core
|   public part in public_html/atabey     -> /home/youruser/atabey-core
*/
const ATABEY_CORE_PATH = '/homes3/quarsec/atabey_data';

$core = ATABEY_CORE_PATH !== '' ? rtrim(ATABEY_CORE_PATH, '/\\') : null;

if ($core === null) {
    // Walk up from this folder to the directory that holds public_html.
    $dir = __DIR__;
    while (basename($dir) !== 'public_html' && dirname($dir) !== $dir) {
        $dir = dirname($dir);
    }
    $core = dirname($dir).'/atabey-core';
}

if (! is_file($core.'/vendor/autoload.php')) {
    http_response_code(500);
    header('Content-Type: application/json');
    error_log("Atabey: core not found at {$core}. Set ATABEY_CORE_PATH in api/index.php.");
    echo json_encode(['message' => 'The application core was not found. Check ATABEY_CORE_PATH in api/index.php.']);
    exit(1);
}

// When installed in a sub-folder (public_html/atabey), the request path starts with that
// folder. Tell Laravel where its "script" lives so it still sees /api/... and builds
// correct URLs. The folder is found from the file system, which works with any PHP setup.
$publicRoot = dirname(__DIR__);
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';

if ($documentRoot !== '' && str_starts_with($publicRoot, $documentRoot)) {
    $subFolder = str_replace('\\', '/', substr($publicRoot, strlen($documentRoot)));
} else {
    $subFolder = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php', 2), '/');
}

$_SERVER['SCRIPT_NAME'] = rtrim($subFolder, '/').'/index.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];

define('LARAVEL_START', microtime(true));

if (file_exists($maintenance = $core.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $core.'/vendor/autoload.php';

/** @var Illuminate\Foundation\Application $app */
$app = require_once $core.'/bootstrap/app.php';
$app->usePublicPath(dirname(__DIR__));

$app->handleRequest(Illuminate\Http\Request::capture());
