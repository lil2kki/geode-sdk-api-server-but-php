<?php

/**
 * Open Geode Index
 * Module: Support/Security
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function csrf_check_if_session() {
    // Bearer authentication is not vulnerable to browser CSRF.
    if (empty($_SESSION['github_user'])) return;

    $headers = getallheaders_lower();
    $sent = $headers['x-csrf-token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ''));
    if ($sent === '' && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH', 'DELETE'], true)) {
        $body = json_input();
        if (is_array($body)) $sent = $body['csrf'] ?? '';
    }

    if (!is_string($sent) || $sent === '' || !hash_equals(CSRF_TOKEN, $sent)) {
        if (function_exists('is_browser_form_request') && is_browser_form_request()) {
            publish_form_response(['error' => 'CSRF token mismatch. Reload the page and submit again.', 'payload' => null], 403);
        }
        json_response(['error' => 'CSRF token mismatch', 'payload' => null], 403);
    }
}


function rate_limit($bucket, $max = 300, $window = 60) {
    // Authenticated actions are limited per account, not per reverse-proxy IP.
    // Anonymous endpoints retain an IP-based bucket as a fallback.
    $username = function_exists('current_user') ? current_user() : null;
    $identity = is_string($username) && $username !== ''
        ? 'user:' . hash('sha256', strtolower($username))
        : 'ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $key = (string)$bucket . ':' . $identity;
    $now = time();
    $state = null;
    $ok = db_update('ratelimit.php', function ($data) use ($key, $now, $window, &$state) {
        if (!is_array($data)) $data = [];
        if (mt_rand(1, 50) === 1) {
            foreach ($data as $k => $v) if (!is_array($v) || (int)($v['reset'] ?? 0) < $now) unset($data[$k]);
        }
        $b = isset($data[$key]) && is_array($data[$key]) ? $data[$key] : ['count' => 0, 'reset' => $now + $window];
        if ($now >= (int)($b['reset'] ?? 0)) $b = ['count' => 0, 'reset' => $now + $window];
        $b['count'] = max(0, (int)($b['count'] ?? 0)) + 1;
        $data[$key] = $b;
        $state = $b;
        return $data;
    }, []);
    if (!$ok || !is_array($state)) {
        error_log('[OGI] Rate limiter storage failed; rejecting request.');
        json_response(['error' => 'rate limiter temporarily unavailable', 'payload' => null], 503);
    }
    if ($state['count'] > $max) {
        header('Retry-After: ' . max(1, (int)$state['reset'] - $now));
        json_response(['error' => 'rate limit exceeded', 'payload' => null], 429);
    }
}


function api_log($action, $data = []) {
    $entry = [
        'ts'     => gmdate('Y-m-d\\TH:i:s\\Z'),
        'ip'     => $_SERVER['REMOTE_ADDR'] ?? null,
        'method' => $_SERVER['REQUEST_METHOD'] ?? null,
        'uri'    => (parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'),
        'user'   => current_user(),
        'action' => $action,
        'data'   => $data,
    ];
    if (!db_update('access.php', function ($rows) use ($entry) {
        if (!is_array($rows)) $rows = [];
        $rows[] = $entry;
        if (count($rows) > 10000) $rows = array_slice($rows, -10000);
        return $rows;
    }, [])) error_log('[OGI] Could not append to access.php');
}


function resolve_public_host_ips($host) {
    $host = trim((string)$host, '[]');
    if ($host === '') return [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? [$host] : [];
    }
    if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) return [];
    $ips = [];
    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) foreach ($records as $record) {
            if (!empty($record['ip'])) $ips[] = $record['ip'];
            if (!empty($record['ipv6'])) $ips[] = $record['ipv6'];
        }
    }
    if (!$ips && function_exists('gethostbynamel')) {
        $resolved = @gethostbynamel($host);
        if (is_array($resolved)) $ips = $resolved;
    }
    $ips = array_values(array_unique($ips));
    if (!$ips) return [];
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return [];
    }
    return $ips;
}


function is_safe_url($url) {
    if (!is_string($url) || $url === '' || strlen($url) > 4096 || preg_match('/[\\x00-\\x20\\x7f\\\\]/', $url)) return false;
    $parts = @parse_url($url);
    if (!is_array($parts)) return false;
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || !empty($parts['user']) || !empty($parts['pass'])) return false;
    $host = trim((string)($parts['host'] ?? ''), '[]');
    if ($host === '' || (strpos($host, '.') === false && !filter_var($host, FILTER_VALIDATE_IP))) return false;
    if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) return false;
    return !empty(resolve_public_host_ips($host));
}
