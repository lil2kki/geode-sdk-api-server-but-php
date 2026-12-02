<?php

/**
 * Open Geode Index
 * Module: Api/Reference
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function api_tags_index() {
    $tags = db_read('tags.php');
    if (!is_array($tags)) $tags = [];
    $names = [];
    foreach ($tags as $t) $names[] = is_array($t) && isset($t['name']) ? $t['name'] : (string)$t;
    json_response_etag(['error' => '', 'payload' => $names], 200, 300);
}


function api_tags_detailed() {
    $tags = db_read('tags.php');
    if (!is_array($tags)) $tags = [];
    json_response_etag(['error' => '', 'payload' => $tags], 200, 300);
}


function api_developers_index() {
    $q = $_GET;
    $devs = db_read('developers.php');
    if (!is_array($devs)) $devs = [];

    if (!empty($q['query']) && is_scalar($q['query'])) {
        $qq = text_lower($q['query']);
        $devs = array_values(array_filter($devs, function ($d) use ($qq) {
            return is_array($d) && ((strpos(text_lower($d['username'] ?? ''), $qq) !== false) || (strpos(text_lower($d['display_name'] ?? ''), $qq) !== false));
        }));
    }

    $sort = isset($q['sort']) && is_scalar($q['sort']) ? (string)$q['sort'] : 'newest';
    usort($devs, function ($a, $b) use ($sort) {
        $date = function ($v) { $t = !empty($v) ? strtotime((string)$v) : 0; return $t === false ? 0 : $t; };
        if ($sort === 'name') return strcasecmp((string)($a['display_name'] ?? $a['username'] ?? ''), (string)($b['display_name'] ?? $b['username'] ?? ''));
        if ($sort === 'oldest') return $date($a['created_at'] ?? null) <=> $date($b['created_at'] ?? null);
        return $date($b['created_at'] ?? null) <=> $date($a['created_at'] ?? null);
    });
    $page = isset($q['page']) && is_scalar($q['page']) ? max(1, min(100000, (int)$q['page'])) : 1;
    $per_page = isset($q['per_page']) && is_scalar($q['per_page']) ? max(1, min(200, (int)$q['per_page'])) : 50;
    $count = count($devs);
    $data = array_slice($devs, ($page - 1) * $per_page, $per_page);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    $stats = [];
    foreach ($mods as $mod) {
        if (!is_array($mod)) continue;
        foreach ((array)($mod['developers'] ?? []) as $entry) {
            if (!is_array($entry) || empty($entry['username'])) continue;
            $key = strtolower((string)$entry['username']);
            if (!isset($stats[$key])) $stats[$key] = ['mods' => 0, 'downloads' => 0, 'comments' => 0];
            $stats[$key]['mods']++;
            $stats[$key]['downloads'] += (int)($mod['download_count'] ?? 0);
        }
    }
    foreach ($comments as $comment) {
        if (!is_array($comment) || empty($comment['username'])) continue;
        $key = strtolower((string)$comment['username']);
        if (!isset($stats[$key])) $stats[$key] = ['mods' => 0, 'downloads' => 0, 'comments' => 0];
        $stats[$key]['comments']++;
    }
    foreach ($data as &$developer) {
        if (!is_array($developer)) continue;
        $key = strtolower((string)($developer['username'] ?? ''));
        $developer['stats'] = $stats[$key] ?? ['mods' => 0, 'downloads' => 0, 'comments' => 0];
        $developer['legacy'] = empty($developer['created_at']);
    }
    unset($developer);
    json_response(['error' => '', 'payload' => ['data' => $data, 'count' => $count]]);
}


function api_developers_get($id) {
    $devs = db_read('developers.php') ?: [];
    foreach ($devs as $d) if (is_array($d) && (int)($d['id'] ?? 0) === $id) return json_response(['error' => '', 'payload' => $d]);
    json_response(['error' => 'Developer not found', 'payload' => null], 404);
}


function github_public_profile($username) {
    if (!is_string($username) || !preg_match('/^[A-Za-z0-9-]{1,39}$/', $username)) return null;
    $key = strtolower($username);
    $cache = db_read('github_profiles.php');
    if (!is_array($cache)) $cache = [];
    if (isset($cache[$key]['data'], $cache[$key]['fetched_at']) && (time() - (int)$cache[$key]['fetched_at']) < 3600) return $cache[$key]['data'];

    $remote = open_remote_stream('https://api.github.com/users/' . rawurlencode($username), 8, 2, 1024 * 1024, 'GET', [
        'Accept' => 'application/vnd.github+json',
        'X-GitHub-Api-Version' => '2022-11-28',
    ]);
    if ($remote === null || $remote['status'] !== 200) {
        if ($remote !== null) fclose($remote['stream']);
        return isset($cache[$key]['data']) ? $cache[$key]['data'] : null;
    }
    $raw = stream_get_contents($remote['stream'], 1024 * 1024 + 1);
    fclose($remote['stream']);
    if (!is_string($raw) || strlen($raw) > 1024 * 1024) return isset($cache[$key]['data']) ? $cache[$key]['data'] : null;
    $github = json_decode($raw, true);
    if (!is_array($github) || empty($github['login']) || strcasecmp((string)$github['login'], $username) !== 0) return isset($cache[$key]['data']) ? $cache[$key]['data'] : null;

    $fields = ['login', 'name', 'avatar_url', 'html_url', 'bio', 'company', 'location', 'blog', 'twitter_username', 'public_repos', 'public_gists', 'followers', 'following', 'created_at', 'updated_at'];
    $public = [];
    foreach ($fields as $field) if (array_key_exists($field, $github)) $public[$field] = is_string($github[$field]) ? clean_utf8($github[$field]) : $github[$field];
    $cache[$key] = ['fetched_at' => time(), 'data' => $public];
    db_write('github_profiles.php', $cache);
    return $public;
}


function api_users_get($username) {
    if (!is_string($username) || !preg_match('/^[A-Za-z0-9-]{1,39}$/', $username)) return json_response(['error' => 'Invalid GitHub username', 'payload' => null], 400);
    $devs = db_read('developers.php');
    if (!is_array($devs)) $devs = [];
    $developer = null;
    foreach ($devs as $d) if (is_array($d) && strcasecmp((string)($d['username'] ?? ''), $username) === 0) { $developer = $d; break; }
    if (!$developer) return json_response(['error' => 'User profile not found', 'payload' => null], 404);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    $user_mods = [];
    $downloads = 0;
    foreach ($mods as $mod) {
        if (!is_array($mod)) continue;
        $role = null;
        foreach ((array)($mod['developers'] ?? []) as $entry) {
            if (is_array($entry) && strcasecmp((string)($entry['username'] ?? ''), $username) === 0) { $role = $entry['role'] ?? (!empty($entry['is_owner']) ? 'Owner' : 'Developer'); break; }
        }
        if ($role === null) continue;
        $downloads += (int)($mod['download_count'] ?? 0);
        $user_mods[] = [
            'id' => $mod['id'] ?? '',
            'name' => $mod['versions'][0]['name'] ?? ($mod['id'] ?? 'Unknown'),
            'description' => $mod['versions'][0]['description'] ?? '',
            'logo_url' => $mod['logo_url'] ?? null,
            'download_count' => (int)($mod['download_count'] ?? 0),
            'updated_at' => $mod['updated_at'] ?? null,
            'tags' => array_values((array)($mod['tags'] ?? [])),
            'role' => $role,
            'featured' => !empty($mod['featured']),
        ];
    }
    usort($user_mods, function ($a, $b) { return (strtotime((string)($b['updated_at'] ?? '')) ?: 0) <=> (strtotime((string)($a['updated_at'] ?? '')) ?: 0); });

    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    $comment_count = 0;
    $last_comment = null;
    $user_comments = [];
    $mod_names = [];
    foreach ($mods as $candidate) if (is_array($candidate)) $mod_names[(string)($candidate['id'] ?? '')] = (string)($candidate['versions'][0]['name'] ?? $candidate['id'] ?? 'Unknown');
    foreach ($comments as $comment) {
        if (!is_array($comment) || strcasecmp((string)($comment['username'] ?? ''), $username) !== 0) continue;
        $comment_count++;
        $created = strtotime((string)($comment['created_at'] ?? '')) ?: 0;
        if ($last_comment === null || $created > $last_comment) $last_comment = $created;
        $user_comments[] = [
            'id' => (int)($comment['id'] ?? 0),
            'mod_id' => (string)($comment['mod_id'] ?? ''),
            'mod_name' => $mod_names[(string)($comment['mod_id'] ?? '')] ?? (string)($comment['mod_id'] ?? 'Unknown mod'),
            'body' => (string)($comment['body'] ?? ''),
            'body_html' => render_markdown_safe($comment['body'] ?? ''),
            'created_at' => $comment['created_at'] ?? null,
            'updated_at' => $comment['updated_at'] ?? null,
        ];
    }
    usort($user_comments, function ($a, $b) { return (strtotime((string)($b['created_at'] ?? '')) ?: 0) <=> (strtotime((string)($a['created_at'] ?? '')) ?: 0); });

    $github = github_public_profile($username);
    $display = trim((string)($developer['display_name'] ?? ''));
    if ($display === '') $display = !empty($github['name']) ? $github['name'] : $username;
    $payload = [
        'developer' => [
            'id' => $developer['id'] ?? null,
            'username' => $username,
            'display_name' => $display,
            'bio' => $developer['bio'] ?? '',
            'website' => $developer['website'] ?? '',
            'location' => $developer['location'] ?? '',
            'status' => $developer['status'] ?? '',
            'verified' => !empty($developer['verified']),
            'admin' => !empty($developer['admin']),
            'created_at' => $developer['created_at'] ?? null,
        ],
        'github' => $github,
        'stats' => ['mods' => count($user_mods), 'downloads' => $downloads, 'comments' => $comment_count],
        'mods' => array_slice($user_mods, 0, 50),
        'comments' => array_slice($user_comments, 0, 100),
        'last_comment_at' => $last_comment ? iso8601_utc($last_comment) : null,
    ];
    json_response(['error' => '', 'payload' => $payload]);
}


function api_developers_update($id) {
    if (!require_admin()) return;
    $body = json_input();
    if (!is_array($body) || !$body) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);

    $devs = db_read('developers.php');
    if (!is_array($devs)) $devs = [];
    foreach ($devs as $i => $d) {
        if (is_array($d) && (int)($d['id'] ?? 0) === $id) {
            if (array_key_exists('admin', $body))    $devs[$i]['admin'] = bool_value($body['admin']);
            if (array_key_exists('verified', $body)) $devs[$i]['verified'] = bool_value($body['verified']);
            if (!db_write('developers.php', $devs)) return json_response(['error' => 'Could not save developer changes', 'payload' => null], 500);
            api_log('developer.update', ['id' => $id]);
            return json_response(['error' => '', 'payload' => $devs[$i]]);
        }
    }
    json_response(['error' => 'Developer not found', 'payload' => null], 404);
}
