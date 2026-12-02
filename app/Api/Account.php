<?php

/**
 * Open Geode Index
 * Module: Api/Account
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function api_get_me() {
    if (!require_auth()) return;
    $u = current_user();
    $devs = db_read('developers.php');
    if (!is_array($devs)) $devs = [];
    foreach ($devs as $d) if (is_array($d) && ($d['username'] ?? null) === $u) return json_response(['error' => '', 'payload' => $d]);
    json_response(['error' => '', 'payload' => ['id' => null, 'username' => $u, 'display_name' => $u, 'verified' => false, 'admin' => is_admin(), 'github_id' => null]]);
}


function api_put_me() {
    if (!require_auth()) return;
    $u = current_user();
    $body = json_input();
    if (!is_array($body) || !$body) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);

    $devs = db_read('developers.php');
    if (!is_array($devs)) $devs = [];
    $index = null;
    foreach ($devs as $i => $d) if (is_array($d) && strcasecmp((string)($d['username'] ?? ''), $u) === 0) { $index = $i; break; }
    if ($index === null) {
        $devs[] = ['id' => next_numeric_id($devs), 'username' => $u, 'display_name' => $u, 'verified' => false, 'admin' => is_admin(), 'github_id' => null, 'created_at' => iso8601_utc()];
        $index = count($devs) - 1;
    }

    if (array_key_exists('display_name', $body)) {
        if (!is_scalar($body['display_name'])) return json_response(['error' => 'display_name must be text', 'payload' => null], 400);
        $name = trim(clean_utf8((string)$body['display_name']));
        if ($name === '' || strlen($name) > 128) return json_response(['error' => 'display_name must be between 1 and 128 bytes', 'payload' => null], 400);
        $devs[$index]['display_name'] = $name;
    }
    foreach (['bio' => 500, 'location' => 100, 'status' => 100] as $field => $limit) {
        if (!array_key_exists($field, $body)) continue;
        if (!is_scalar($body[$field])) return json_response(['error' => $field . ' must be text', 'payload' => null], 400);
        $value = trim(clean_utf8((string)$body[$field]));
        if (strlen($value) > $limit) return json_response(['error' => $field . ' is too long (max ' . $limit . ' bytes)', 'payload' => null], 400);
        $devs[$index][$field] = $value;
    }
    if (array_key_exists('website', $body)) {
        if (!is_scalar($body['website'])) return json_response(['error' => 'website must be text', 'payload' => null], 400);
        $website = trim((string)$body['website']);
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true))) {
            return json_response(['error' => 'website must be a valid HTTP(S) URL', 'payload' => null], 400);
        }
        if (strlen($website) > 500) return json_response(['error' => 'website is too long', 'payload' => null], 400);
        $devs[$index]['website'] = $website;
    }

    if (!db_write('developers.php', $devs)) return json_response(['error' => 'Could not save profile changes', 'payload' => null], 500);
    api_log('profile.update', ['username' => $u]);
    json_response(['error' => '', 'payload' => $devs[$index]]);
}


function api_get_own_mods() {
    if (!require_auth()) return;
    $u = current_user();
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    $own = array_values(array_filter($mods, function ($m) use ($u) {
        if (!is_array($m)) return false;
        if (!empty($m['developers']) && is_array($m['developers'])) {
            foreach ($m['developers'] as $d) if (!empty($d['username']) && $d['username'] === $u) return true;
        }
        return false;
    }));
    json_response(['error' => '', 'payload' => $own]);
}


function api_delete_token() {
    if (!require_auth()) return;
    $h = getallheaders_lower();
    if (!empty($h['authorization']) && preg_match('/Bearer\\s+(\\S+)/i', $h['authorization'], $m)) {
        $tokenHash = hash('sha256', $m[1]);
        $removed = false;
        $ok = db_update('tokens.php', function ($tokens) use ($tokenHash, &$removed) {
            if (!is_array($tokens)) $tokens = [];
            if (isset($tokens[$tokenHash])) { unset($tokens[$tokenHash]); $removed = true; }
            return $tokens;
        }, []);
        if (!$ok) return json_response(['error' => 'Could not revoke token', 'payload' => null], 500);
        return json_response(['error' => '', 'payload' => ['revoked' => $removed]], $removed ? 200 : 404);
    }
    json_response(['error' => '', 'payload' => null], 204);
}


function api_delete_tokens() {
    if (!require_auth()) return;
    $u = current_user();
    $ok = db_update('tokens.php', function ($tokens) use ($u) {
        if (!is_array($tokens)) $tokens = [];
        foreach ($tokens as $key => $meta) if (is_array($meta) && ($meta['username'] ?? null) === $u) unset($tokens[$key]);
        return $tokens;
    }, []);
    if (!$ok) return json_response(['error' => 'Could not revoke tokens', 'payload' => null], 500);
    json_response(['error' => '', 'payload' => null], 204);
}
