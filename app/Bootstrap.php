<?php

/** Initialise application constants, security headers, storage and session state. */
function app_bootstrap(): void
{
    define('APP_ROOT', dirname(__DIR__));
    define('DATA_DIR', APP_ROOT . '/data');

    if (!defined('OGI_DATA_ACCESS')) {
        define('OGI_DATA_ACCESS', true);
    }

    define('SESSION_COOKIE', 'ogi_session');
    define('ACCESS_TOKEN_TTL', 60 * 60 * 24 * 7);
    define('REFRESH_TOKEN_TTL', 60 * 60 * 24 * 30);
    define('DEBUG', false);

    if (!defined('MAX_UPLOAD_BYTES')) {
        define('MAX_UPLOAD_BYTES', 128 * 1024 * 1024);
    }

    define('MAX_JSON_BODY_BYTES', 2 * 1024 * 1024);
    define('UPSTREAM_CACHE_TTL', 300);

    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('log_errors', '1');
    error_reporting(E_ALL);

    register_shutdown_function(static function (): void {
        $error = error_get_last();
        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

        if (!$error || !in_array($error['type'], $fatalTypes, true)) {
            return;
        }

        error_log(sprintf(
            '[OGI] Fatal PHP error: %s in %s:%d',
            $error['message'] ?? 'unknown',
            $error['file'] ?? 'unknown',
            $error['line'] ?? 0
        ));

        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        if (strpos($path, '/v1/') !== 0 || headers_sent()) {
            return;
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo '{"error":"Internal server error","payload":null}';
    });

    if (is_dir(DATA_DIR)) {
        if (is_file(DATA_DIR . '/access.log')) {
            @chmod(DATA_DIR . '/access.log', 0600);
        }

        ogi_migrate_access_log(DATA_DIR);
    } else {
        error_log('[OGI] Existing data directory is missing; refusing to create or reset it.');
    }

    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.use_trans_sid', '0');
        session_name(SESSION_COOKIE);

        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        @session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    define('CSRF_TOKEN', $_SESSION['csrf']);
}
