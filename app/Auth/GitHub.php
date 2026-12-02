<?php

/**
 * Open Geode Index
 * Module: Auth/GitHub
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function github_callback_url() {
    if (defined('CALLBACK_URL') && is_string(CALLBACK_URL) && CALLBACK_URL !== '') return CALLBACK_URL;
    return current_url_base() . '/callback';
}


function github_oauth_pkce_pair() {
    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    return [$verifier, $challenge];
}


function github_exchange_code($code, $codeVerifier = null) {
    if (!defined('CLIENT_ID') || CLIENT_ID === '') {
        return ['error' => 'config', 'description' => 'CLIENT_ID is not defined in _config.php', 'raw' => null];
    }
    if (!defined('CLIENT_SECRET') || CLIENT_SECRET === '') {
        return ['error' => 'config', 'description' => 'CLIENT_SECRET is not defined in _config.php', 'raw' => null];
    }
    if (!is_string($code) || $code === '' || strlen($code) > 2048) {
        return ['error' => 'bad_request', 'description' => 'The GitHub authorization code is invalid.', 'raw' => null];
    }

    $redirect_uri = github_callback_url();
    $fields = [
        'client_id' => CLIENT_ID,
        'client_secret' => CLIENT_SECRET,
        'code' => $code,
        'redirect_uri' => $redirect_uri,
    ];
    if (is_string($codeVerifier) && preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $codeVerifier)) {
        $fields['code_verifier'] = $codeVerifier;
    }
    $post = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);

    $remote = open_remote_stream('https://github.com/login/oauth/access_token', 20, 0, 1024 * 1024, 'POST', [
        'Accept' => 'application/json',
        'Content-Type' => 'application/x-www-form-urlencoded',
    ], $post);
    if ($remote === null) {
        $transport = (string)($GLOBALS['OGI_REMOTE_FETCH_ERROR'] ?? 'The HTTPS request failed.');
        api_log('oauth.exchange.fail', ['reason' => 'network_or_http', 'transport' => $transport, 'redirect_uri' => $redirect_uri]);
        return ['error' => 'network', 'description' => 'Cannot complete the request to github.com. ' . $transport, 'raw' => null];
    }

    $status = (int)($remote['status'] ?? 0);
    $contentType = (string)(response_header_value($remote['headers'] ?? [], 'Content-Type') ?? 'unknown');
    $res = stream_get_contents($remote['stream'], 1024 * 1024 + 1);
    fclose($remote['stream']);
    if (!is_string($res) || strlen($res) > 1024 * 1024 || $status < 200 || $status >= 300) {
        api_log('oauth.exchange.fail', ['reason' => 'http_response', 'http_status' => $status, 'content_type' => $contentType, 'redirect_uri' => $redirect_uri]);
        return ['error' => 'network', 'description' => 'GitHub token endpoint returned HTTP ' . $status . ' (Content-Type: ' . clean_utf8($contentType) . ').', 'raw' => null];
    }

    // GitHub normally returns JSON for Accept: application/json, but its documented
    // default response is application/x-www-form-urlencoded. Accept both formats.
    $json = json_decode($res, true);
    if (!is_array($json)) {
        $form = [];
        parse_str(trim($res), $form);
        if (is_array($form) && (!empty($form['access_token']) || !empty($form['error']))) $json = $form;
    }
    if (!is_array($json)) {
        api_log('oauth.exchange.fail', ['reason' => 'bad_response', 'http_status' => $status, 'content_type' => $contentType, 'redirect_uri' => $redirect_uri]);
        return ['error' => 'bad_response', 'description' => 'GitHub returned an unexpected token response (HTTP ' . $status . ', Content-Type: ' . clean_utf8($contentType) . '). The response was neither JSON nor the documented form-encoded format.', 'raw' => null];
    }

    if (!empty($json['error'])) {
        api_log('oauth.exchange.fail', ['reason' => (string)$json['error'], 'description' => isset($json['error_description']) ? clean_utf8((string)$json['error_description']) : null, 'redirect_uri' => $redirect_uri]);
        return [
            'error' => (string)$json['error'],
            'description' => isset($json['error_description']) ? clean_utf8((string)$json['error_description']) : 'GitHub rejected the token exchange',
            'raw' => null,
        ];
    }
    if (empty($json['access_token']) || !is_string($json['access_token'])) {
        api_log('oauth.exchange.fail', ['reason' => 'no_token', 'http_status' => $status, 'content_type' => $contentType, 'redirect_uri' => $redirect_uri]);
        return ['error' => 'no_token', 'description' => 'GitHub did not return an access_token', 'raw' => null];
    }
    return ['token' => $json['access_token']];
}


function github_get_user($token) {
    if (!is_string($token) || $token === '' || !preg_match('/^[A-Za-z0-9_]+$/', $token)) return null;
    $remote = open_remote_stream('https://api.github.com/user', 10, 0, 1024 * 1024, 'GET', [
        'Authorization' => 'Bearer ' . $token,
        'Accept' => 'application/json',
    ]);
    if ($remote === null || $remote['status'] !== 200) { if ($remote !== null) fclose($remote['stream']); return null; }
    $res = stream_get_contents($remote['stream'], 1024 * 1024 + 1);
    fclose($remote['stream']);
    if (!is_string($res) || strlen($res) > 1024 * 1024) return null;
    $decoded = json_decode($res, true);
    return json_last_error() === JSON_ERROR_NONE && is_array($decoded) && empty($decoded['message']) ? $decoded : null;
}


function issue_local_tokens_for_user($username, $tokens_override = null) {
    // Ignore caller snapshots; token issuance must be atomic against the live dataset.
    $access = bin2hex(random_bytes(32));
    $refresh = bin2hex(random_bytes(32));
    $now = time();
    $ok = db_update('tokens.php', function ($tokens) use ($username, $access, $refresh, $now) {
        $tokens = prune_token_storage($tokens, $now, 50);
        $tokens[hash('sha256', $access)] = [
            'username' => (string)$username,
            'issued_at' => iso8601_utc($now),
            'expires_at' => iso8601_utc($now + ACCESS_TOKEN_TTL),
            'refresh_token_hash' => hash('sha256', $refresh),
            'refresh_expires_at' => iso8601_utc($now + REFRESH_TOKEN_TTL),
        ];
        return $tokens;
    }, []);
    if (!$ok) return null;
    return ['access_token' => $access, 'refresh_token' => $refresh];
}


function ensure_developer_record($username, $display = null) {
    $created = false;
    $ok = db_update('developers.php', function ($devs) use ($username, $display, &$created) {
        if (!is_array($devs)) $devs = [];
        foreach ($devs as $developer) if (is_array($developer) && strcasecmp((string)($developer['username'] ?? ''), (string)$username) === 0) return $devs;
        $devs[] = ['id' => next_numeric_id($devs), 'username' => $username, 'display_name' => $display ?: $username, 'verified' => false, 'admin' => false, 'github_id' => null, 'created_at' => iso8601_utc()];
        $created = true;
        return $devs;
    }, []);
    return $ok;
}


function current_url_base() {
    if (defined('SITE_URL') && is_string(SITE_URL)) {
        $configured = rtrim(SITE_URL, '/');
        $parts = @parse_url($configured);
        if (is_array($parts) && in_array(strtolower((string)($parts['scheme'] ?? '')), ['https', 'http'], true)
            && !empty($parts['host']) && empty($parts['user']) && empty($parts['pass'])
            && !isset($parts['query']) && !isset($parts['fragment']) && !isset($parts['path'])) return $configured;
    }
    $host = (string)($_SERVER['SERVER_NAME'] ?? 'localhost');
    $host = trim($host, '[]');
    if (!preg_match('/^(?:[A-Za-z0-9.-]+|[0-9a-fA-F:]+)$/', $host)) $host = 'localhost';
    $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $host;
}
