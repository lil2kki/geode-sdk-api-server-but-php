<?php

/**
 * Open Geode Index
 * Module: Api/Authentication
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function api_login_github() {
    if (!defined('CLIENT_ID') || CLIENT_ID === '') return json_response(['error' => 'GitHub OAuth CLIENT_ID is not configured', 'payload' => null], 503);
    $state = bin2hex(random_bytes(32));
    list($verifier, $challenge) = github_oauth_pkce_pair();
    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_code_verifier'] = $verifier;
    $redirect = github_callback_url();
    $params = http_build_query(['client_id' => CLIENT_ID, 'redirect_uri' => $redirect, 'scope' => 'read:user', 'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']);
    json_response(['error' => '', 'payload' => "https://github.com/login/oauth/authorize?$params"]);
}


function api_login_github_web() { return api_login_github(); }


function api_login_callback() {
    $body = json_input();
    if (!is_array($body) || !$body) $body = array_merge($_GET, $_POST);

    if (empty($body['code']) || empty($body['state']) || !is_string($body['code']) || !is_string($body['state']) || strlen($body['code']) > 2048 || strlen($body['state']) > 128) {
        return render_oauth_error(
            'Bad request',
            'The callback did not contain the "code" or "state" parameter.',
            ['code_present' => isset($_GET['code']), 'state_present' => isset($_GET['state']), 'request_keys' => array_values(array_diff(array_keys($_REQUEST), ['code', 'state']))]
        );
    }

    if (!isset($_SESSION['oauth_state']) || !hash_equals($_SESSION['oauth_state'], (string)$body['state'])) {
        return render_oauth_error(
            'Invalid state',
            'The CSRF state does not match. The authorization flow may have been started in another browser tab or the session expired.',
            ['state_present' => true, 'session_state_present' => isset($_SESSION['oauth_state'])]
        );
    }

    // The verifier belongs to this one-time state and must never be reused.
    $codeVerifier = $_SESSION['oauth_code_verifier'] ?? null;
    unset($_SESSION['oauth_state'], $_SESSION['oauth_code_verifier']);
    if (!is_string($codeVerifier) || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $codeVerifier)) {
        return render_oauth_error('Login expired', 'The PKCE verifier is missing or expired. Start a new GitHub login.', []);
    }

    $ex = github_exchange_code($body['code'], $codeVerifier);
    if (isset($ex['error'])) {
        return render_oauth_error('Failed to obtain access token', $ex['description'], [
            'github_error' => $ex['error'],
            'redirect_uri' => github_callback_url(),
            'raw'          => null,
        ]);
    }
    $token = $ex['token'];

    $user = github_get_user($token);
    if (!$user || empty($user['login'])) {
        return render_oauth_error(
            'Failed to fetch GitHub user',
            'The token exchange succeeded but the request to api.github.com/user failed. Possibly a rate limit or network issue.',
            ['token_present' => true]
        );
    }

    if (!session_regenerate_id(true)) return render_oauth_error('Login failed', 'Could not safely rotate the session identifier.', []);
    $_SESSION['github_user']  = $user['login'];
    if (!ensure_developer_record($user['login'], $user['name'] ?? $user['login'])) {
        return render_oauth_error('Login failed', 'Could not save the developer profile. Check data directory permissions.', []);
    }
    $local = issue_local_tokens_for_user($user['login']);
    if (!$local) return render_oauth_error('Login failed', 'Could not save local access tokens. Check data directory permissions.', []);
    api_log('login.callback', ['user' => $user['login']]);

    render_oauth_success($user['login'], $local);
}


function api_login_github_poll() {
    json_response(['error' => 'not implemented', 'payload' => null], 501);
}


function api_login_github_token() {
    rate_limit('github-token', 10, 300);
    $body = json_input();
    if (!is_array($body) || empty($body['token'])) return json_response(['error' => request_input_error('token is required'), 'payload' => null], 400);

    $user = github_get_user($body['token']);
    if (!$user || empty($user['login'])) return json_response(['error' => 'invalid access token', 'payload' => null], 400);

    if (!ensure_developer_record($user['login'], $user['name'] ?? $user['login'])) return json_response(['error' => 'Could not save developer profile', 'payload' => null], 500);
    $local = issue_local_tokens_for_user($user['login']);
    if (!$local) return json_response(['error' => 'Could not save local access tokens', 'payload' => null], 500);
    json_response(['error' => '', 'payload' => $local]);
}


function api_refresh_token() {
    rate_limit('token-refresh', 20, 300);
    $body = json_input();
    if (!is_array($body) || empty($body['refresh_token']) || !is_string($body['refresh_token']) || strlen($body['refresh_token']) > 256) {
        return json_response(['error' => request_input_error('refresh_token is required'), 'payload' => null], 400);
    }
    $refresh = $body['refresh_token'];
    $refreshHash = hash('sha256', $refresh);
    $newTokens = null;
    $invalid = false;
    $ok = db_update('tokens.php', function ($tokens) use ($refresh, $refreshHash, &$newTokens, &$invalid) {
        $tokens = prune_token_storage($tokens, time(), 50);
        foreach ($tokens as $accessKey => $meta) {
            if (!is_array($meta)) continue;
            $storedHash = (string)($meta['refresh_token_hash'] ?? '');
            $legacyMatch = !empty($meta['refresh_token']) && hash_equals(hash('sha256', (string)$meta['refresh_token']), $refreshHash);
            if (($storedHash !== '' && hash_equals($storedHash, $refreshHash)) || $legacyMatch) {
                $expires = isset($meta['refresh_expires_at']) ? strtotime((string)$meta['refresh_expires_at']) : false;
                unset($tokens[$accessKey]);
                if ($expires === false || $expires < time() || empty($meta['username'])) { $invalid = true; break; }
                $access = bin2hex(random_bytes(32));
                $nextRefresh = bin2hex(random_bytes(32));
                $now = time();
                $tokens[hash('sha256', $access)] = [
                    'username' => (string)$meta['username'],
                    'issued_at' => iso8601_utc($now),
                    'expires_at' => iso8601_utc($now + ACCESS_TOKEN_TTL),
                    'refresh_token_hash' => hash('sha256', $nextRefresh),
                    'refresh_expires_at' => iso8601_utc($now + REFRESH_TOKEN_TTL),
                ];
                $newTokens = ['access_token' => $access, 'refresh_token' => $nextRefresh];
                break;
            }
        }
        return $tokens;
    }, []);
    if (!$ok) return json_response(['error' => 'could not rotate token', 'payload' => null], 500);
    if ($newTokens === null) return json_response(['error' => 'invalid or expired refresh token', 'payload' => null], 401);
    return json_response(['error' => '', 'payload' => $newTokens]);
}
