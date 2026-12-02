<?php

// Buffer config output so a BOM or accidental whitespace cannot corrupt JSON responses.
ob_start();
require_once __DIR__ . '/_config.php';
if (ob_get_level() > 0) {
    @ob_clean();
}

$modules = [
    'app/Support/Utf8.php',
    'app/Storage/Datasets.php',
    'app/Support/RemoteHttp.php',
    'app/Support/Security.php',
    'app/Support/Http.php',
    'app/Support/Markdown.php',
    'app/Files/GeodePackage.php',
    'app/Domain/Validation.php',
    'app/Domain/Mods.php',
    'app/Auth/Authentication.php',
    'app/Auth/GitHub.php',
    'app/Upstream/Client.php',
    'app/Api/Reference.php',
    'app/Api/Authentication.php',
    'app/Api/Account.php',
    'app/Api/Community.php',
    'app/Api/Catalog.php',
    'app/Api/Versions.php',
    'app/Views/Layout.php',
    'app/Views/CatalogPages.php',
    'app/Views/AccountPages.php',
    'app/Views/Admin.php',
    'app/Router.php',
    'app/Bootstrap.php',
];

foreach ($modules as $module) {
    require_once __DIR__ . '/' . $module;
}

app_bootstrap();

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uri = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
if ($uri !== '/' && str_ends_with($uri, '/')) {
    $uri = rtrim($uri, '/');
}

// Token storage migration is lazy so public requests never rewrite authentication data.
$authRoutes = [
    '/login',
    '/callback',
    '/v1/login/github',
    '/v1/login/github/web',
    '/v1/login/github/token',
    '/v1/login/refresh',
];

if (in_array($uri, $authRoutes, true) && !migrate_legacy_token_storage()) {
    error_log('[OGI] Legacy token storage migration is pending; continuing with compatible token reads.');
}

route($method, $uri);
