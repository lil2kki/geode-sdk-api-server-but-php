<?php

/**
 * Open Geode Index
 * Module: Auth/Authentication
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function prune_token_storage($tokens, $now = null, $maxPerUser = 50) {
    if (!is_array($tokens)) $tokens = [];
    $now = $now === null ? time() : (int)$now;
    $groups = [];
    foreach ($tokens as $key => &$meta) {
        if ($key === '_schema_version') continue;
        if (!is_array($meta) || empty($meta['username'])) { unset($tokens[$key]); continue; }
        if (!empty($meta['refresh_token']) && empty($meta['refresh_token_hash'])) {
            $meta['refresh_token_hash'] = hash('sha256', (string)$meta['refresh_token']);
        }
        unset($meta['refresh_token']);
        $refreshExpires = isset($meta['refresh_expires_at']) ? strtotime((string)$meta['refresh_expires_at']) : null;
        $accessExpires = isset($meta['expires_at']) ? strtotime((string)$meta['expires_at']) : null;
        if (($refreshExpires !== null && ($refreshExpires === false || $refreshExpires <= $now))
            || ($refreshExpires === null && $accessExpires !== null && ($accessExpires === false || $accessExpires <= $now))) {
            unset($tokens[$key]);
            continue;
        }
        $username = (string)$meta['username'];
        $groups[$username][] = ['key' => $key, 'issued' => strtotime((string)($meta['issued_at'] ?? '')) ?: 0];
    }
    unset($meta);
    foreach ($groups as $entries) {
        if (count($entries) <= $maxPerUser) continue;
        usort($entries, function ($a, $b) { return $a['issued'] <=> $b['issued']; });
        $remove = count($entries) - $maxPerUser;
        for ($i = 0; $i < $remove; $i++) unset($tokens[$entries[$i]['key']]);
    }
    $tokens['_schema_version'] = 2;
    return $tokens;
}


function migrate_legacy_token_storage() {
    $path = DATA_DIR . '/tokens.php';
    if (!is_file($path) || is_link($path)) return true;
    $tokens = db_read('tokens.php');
    if (!is_array($tokens) || (int)($tokens['_schema_version'] ?? 0) >= 2) return true;
    return db_update('tokens.php', function ($current) {
        if (!is_array($current)) $current = [];
        if ((int)($current['_schema_version'] ?? 0) >= 2) return $current;
        $hashed = ['_schema_version' => 2];
        foreach ($current as $access => $meta) {
            if (!is_array($meta)) continue;
            $access = (string)$access;
            if ($access === '' || $access === '_schema_version') continue;
            $key = preg_match('/^[a-f0-9]{64}$/i', $access) ? strtolower($access) : hash('sha256', $access);
            if (!empty($meta['refresh_token']) && empty($meta['refresh_token_hash'])) {
                $meta['refresh_token_hash'] = hash('sha256', (string)$meta['refresh_token']);
            }
            unset($meta['refresh_token']);
            $hashed[$key] = $meta;
        }
        return prune_token_storage($hashed, time(), 50);
    }, []);
}


function current_user() {
    if (!empty($_SESSION['github_user'])) return $_SESSION['github_user'];

    $h = getallheaders_lower();
    if (!empty($h['authorization']) && preg_match('/Bearer\s+(\S+)/i', $h['authorization'], $m)) {
        $token = $m[1];
        if (strlen($token) > 256) return null;
        $tokens = db_read('tokens.php');
        if (!is_array($tokens)) $tokens = [];
        $tokenKey = hash('sha256', $token);
        $meta = $tokens[$tokenKey] ?? ($tokens[$token] ?? null);
        if (is_array($meta) && !empty($meta['username'])) {
            $expires = isset($meta['expires_at']) ? strtotime((string)$meta['expires_at']) : false;
            if ($expires === false || $expires < time()) return null;
            return $meta['username'];
        }
    }
    return null;
}


function is_admin() {
    global $ADMIN_USERS;
    $u = current_user();
    $admins = is_array($ADMIN_USERS ?? null) ? $ADMIN_USERS : [];
    return $u !== null && in_array($u, $admins, true);
}


function require_auth() {
    $u = current_user();
    if (!$u) { json_response(['error' => 'Unauthorized', 'payload' => null], 401); return false; }
    return true;
}


function require_admin() {
    if (!is_admin()) { json_response(['error' => 'Forbidden - Admin only', 'payload' => null], 403); return false; }
    return true;
}


function getallheaders_lower() {
    $headers = [];
    if (function_exists('getallheaders')) {
        foreach ((array)getallheaders() as $key => $value) $headers[strtolower((string)$key)] = $value;
    } else {
        foreach ($_SERVER as $name => $value) {
            if (strpos($name, 'HTTP_') === 0) {
                $key = strtolower(str_replace('_', '-', substr($name, 5)));
                $headers[$key] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
        if (isset($_SERVER['CONTENT_LENGTH'])) $headers['content-length'] = $_SERVER['CONTENT_LENGTH'];
    }
    return $headers;
}
