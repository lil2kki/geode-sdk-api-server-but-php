<?php

/**
 * Open Geode Index
 * Module: Api/Catalog
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function api_markdown_preview() {
    rate_limit('markdown-preview', 90, 60);
    $body = json_input();
    if (!is_array($body) || !isset($body['body']) || !is_string($body['body'])) return json_response(['error' => 'Markdown body is required', 'payload' => null], 400);
    if (strlen($body['body']) > 12000) return json_response(['error' => 'Markdown preview is limited to 12000 bytes', 'payload' => null], 400);
    json_response(['error' => '', 'payload' => ['html' => render_markdown_safe($body['body'])]]);
}


function api_loader_versions_index() {
    $q = $_GET;
    $all = db_read('loader_versions.php');
    if (!is_array($all)) $all = [];

    if (isset($q['prerelease']) && is_scalar($q['prerelease'])) {
        $pr = filter_var($q['prerelease'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($pr !== null) $all = array_values(array_filter($all, fn($v) => is_array($v) && bool_value($v['prerelease'] ?? false) === $pr));
    }
    if (!empty($q['gd']) && is_scalar($q['gd'])) {
        $gd = (string)$q['gd'];
        $all = array_values(array_filter($all, fn($v) => is_array($v) && !empty($v['gd']) && (is_string($v['gd']) ? strpos($v['gd'], $gd) !== false : (is_array($v['gd']) && in_array($gd, $v['gd'], true)))));
    }

    $page = isset($q['page']) && is_scalar($q['page']) ? max(1, min(100000, (int)$q['page'])) : 1;
    $per_page = isset($q['per_page']) && is_scalar($q['per_page']) ? max(1, min(200, (int)$q['per_page'])) : 50;
    $count = count($all);
    json_response(['error' => '', 'payload' => ['data' => array_slice($all, ($page - 1) * $per_page, $per_page), 'count' => $count]]);
}


function api_loader_versions_create() {
    if (!require_admin()) return;
    $body = json_input();
    if (!is_array($body) || !isset($body['tag'], $body['commit_hash'], $body['gd']) || !is_scalar($body['tag']) || !is_scalar($body['commit_hash']) || !is_scalar($body['gd'])) {
        return json_response(['error' => request_input_error('tag, commit_hash and gd are required'), 'payload' => null], 400);
    }
    $tag = trim((string)$body['tag']);
    $commit = trim((string)$body['commit_hash']);
    $gd = trim((string)$body['gd']);
    if ($tag === '' || strlen($tag) > 100 || !preg_match('/^[A-Za-z0-9.+_-]+$/', $tag)) return json_response(['error' => 'Invalid loader tag', 'payload' => null], 400);
    if (!preg_match('/^[a-fA-F0-9]{7,64}$/', $commit)) return json_response(['error' => 'commit_hash must be a 7-64 character hexadecimal SHA', 'payload' => null], 400);
    if ($gd === '' || strlen($gd) > 64) return json_response(['error' => 'Invalid GD version', 'payload' => null], 400);

    $all = db_read('loader_versions.php');
    if (!is_array($all)) $all = [];
    foreach ($all as $existing) if (is_array($existing) && (($existing['tag'] ?? null) === $tag || ($existing['version'] ?? null) === $tag)) return json_response(['error' => 'loader version already exists', 'payload' => null], 409);
    $v = [
        'version'     => $tag,
        'tag'         => $tag,
        'gd'          => $gd,
        'prerelease'  => bool_value($body['prerelease'] ?? false),
        'commit_hash' => strtolower($commit),
        'created_at'  => iso8601_utc(),
    ];
    array_unshift($all, $v);
    if (!db_write('loader_versions.php', $all)) return json_response(['error' => 'Could not save loader version', 'payload' => null], 500);
    api_log('loader.create', ['tag' => $body['tag']]);
    json_response(['error' => '', 'payload' => $v], 201);
}


function api_loader_versions_get($version) {
    $all = db_read('loader_versions.php');
    if (!is_array($all)) $all = [];
    foreach ($all as $v) if (is_array($v) && (($v['version'] ?? null) === $version || ($v['tag'] ?? null) === $version)) return json_response(['error' => '', 'payload' => $v]);
    json_response(['error' => 'not found', 'payload' => null], 404);
}


function api_mods_index() {
    $q = $_GET;
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    $mods = array_values(array_filter($mods, 'is_array'));

    $client_gd = isset($q['gd']) && is_scalar($q['gd']) && trim((string)$q['gd']) !== '' ? trim((string)$q['gd']) : null;
    $client_platform = isset($q['platform']) && is_scalar($q['platform']) ? (string)$q['platform'] : null;
    if ($client_gd !== null) {
        $mods = array_values(array_filter(array_map(function ($mod) use ($client_gd, $client_platform) {
            return filter_mod_for_client_gd($mod, $client_gd, $client_platform);
        }, $mods)));
    } elseif ($client_platform !== null && trim($client_platform) !== '') {
        $platform = strtolower(trim($client_platform));
        $platform_keys = [
            'windows' => ['windows', 'win'], 'win' => ['win', 'windows'],
            'mac' => ['mac', 'mac-intel', 'mac-arm', 'macos'], 'macos' => ['macos', 'mac', 'mac-intel', 'mac-arm'],
            'ios' => ['ios'], 'android32' => ['android32', 'android'], 'android64' => ['android64', 'android'],
        ];
        $keys = $platform_keys[$platform] ?? [$platform];
        $mods = array_values(array_filter($mods, function ($mod) use ($keys) {
            $versions = is_array($mod['versions'] ?? null) ? $mod['versions'] : [];
            foreach ($versions as $version) {
                if (!is_array($version)) continue;
                $gd = $version['gd'] ?? ($mod['gd'] ?? null);
                if (!is_array($gd) || !$gd) return true; // Legacy/scalar metadata is platform-agnostic.
                foreach ($keys as $key) if (array_key_exists($key, $gd)) return true;
            }
            return false;
        }));
    }

    if (!empty($q['query']) && is_scalar($q['query'])) {
        $needle = text_lower(trim((string)$q['query']));
        if ($needle !== '') {
            $mods = array_values(array_filter($mods, function ($mod) use ($needle) {
                $tags = is_array($mod['tags'] ?? null) ? array_filter($mod['tags'], 'is_scalar') : [];
                $developers = [];
                foreach ((array)($mod['developers'] ?? []) as $d) if (is_array($d)) $developers[] = (string)($d['username'] ?? '') . ' ' . (string)($d['display_name'] ?? '');
                $versions = [];
                foreach ((array)($mod['versions'] ?? []) as $v) if (is_array($v)) $versions[] = implode(' ', [(string)($v['version'] ?? ''), (string)($v['name'] ?? ''), (string)($v['description'] ?? ''), (string)($v['geode'] ?? ''), is_scalar($v['gd'] ?? null) ? (string)$v['gd'] : json_encode($v['gd'] ?? '')]);
                $haystack = text_lower(implode(' ', [
                    (string)($mod['id'] ?? ''), (string)($mod['versions'][0]['name'] ?? ''),
                    (string)($mod['versions'][0]['description'] ?? ''), (string)($mod['about'] ?? ''),
                    (string)($mod['repo'] ?? ''), (string)($mod['repository'] ?? ($mod['repo'] ?? '')),
                    implode(' ', array_map('strval', $tags)), implode(' ', $developers), implode(' ', $versions),
                ]));
                return strpos($haystack, $needle) !== false;
            }));
        }
    }

    if (!empty($q['tags']) && is_scalar($q['tags'])) {
        $wanted = array_values(array_filter(array_map('trim', explode(',', (string)$q['tags'])), function ($tag) { return $tag !== ''; }));
        $tag_mode = isset($q['tag_mode']) && $q['tag_mode'] === 'any' ? 'any' : 'all';
        if ($wanted) $mods = array_values(array_filter($mods, function ($mod) use ($wanted, $tag_mode) {
            $tags = is_array($mod['tags'] ?? null) ? $mod['tags'] : [];
            if ($tag_mode === 'any') return (bool)array_intersect($wanted, $tags);
            foreach ($wanted as $tag) if (!in_array($tag, $tags, true)) return false;
            return true;
        }));
    }

    if (isset($q['version']) && is_scalar($q['version']) && trim((string)$q['version']) !== '') {
        $version_query = text_lower(trim((string)$q['version']));
        $mods = array_values(array_filter($mods, function ($mod) use ($version_query) {
            foreach ((array)($mod['versions'] ?? []) as $version) {
                if (!is_array($version)) continue;
                if (strpos(text_lower((string)($version['version'] ?? '')), $version_query) !== false || strpos(text_lower((string)($version['name'] ?? '')), $version_query) !== false) return true;
            }
            return false;
        }));
    }

    foreach (['featured', 'api', 'early_load', 'requires_patching'] as $flag) {
        if (!isset($q[$flag]) || !is_scalar($q[$flag]) || (string)$q[$flag] === '') continue;
        $wanted = filter_var($q[$flag], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($wanted === null) continue;
        $mods = array_values(array_filter($mods, function ($mod) use ($flag, $wanted) {
            if ($flag === 'featured') return !empty($mod['featured']) === $wanted;
            $versions = is_array($mod['versions'] ?? null) ? $mod['versions'] : [];
            foreach ($versions as $version) if (is_array($version) && !empty($version[$flag]) === $wanted) return true;
            return false;
        }));
    }

    if (isset($q['developer']) && is_scalar($q['developer']) && trim((string)$q['developer']) !== '') {
        $developer = text_lower(trim((string)$q['developer']));
        $mods = array_values(array_filter($mods, function ($mod) use ($developer) {
            foreach ((array)($mod['developers'] ?? []) as $d) {
                if (!is_array($d)) continue;
                if (strpos(text_lower((string)($d['username'] ?? '')), $developer) !== false || strpos(text_lower((string)($d['display_name'] ?? '')), $developer) !== false) return true;
            }
            return false;
        }));
    }

    if (isset($q['geode']) && is_scalar($q['geode']) && trim((string)$q['geode']) !== '') {
        $geode = text_lower(trim((string)$q['geode']));
        $mods = array_values(array_filter($mods, function ($mod) use ($geode) {
            foreach ((array)($mod['versions'] ?? []) as $v) if (is_array($v) && strpos(text_lower((string)($v['geode'] ?? '')), $geode) !== false) return true;
            return false;
        }));
    }

    $min_downloads = isset($q['min_downloads']) && is_scalar($q['min_downloads']) ? max(0, (int)$q['min_downloads']) : null;
    $max_downloads = isset($q['max_downloads']) && is_scalar($q['max_downloads']) && (string)$q['max_downloads'] !== '' ? max(0, (int)$q['max_downloads']) : null;
    if ($min_downloads !== null) $mods = array_values(array_filter($mods, function ($m) use ($min_downloads) { return (int)($m['download_count'] ?? 0) >= $min_downloads; }));
    if ($max_downloads !== null) $mods = array_values(array_filter($mods, function ($m) use ($max_downloads) { return (int)($m['download_count'] ?? 0) <= $max_downloads; }));

    $sort = isset($q['sort']) && is_scalar($q['sort']) ? (string)$q['sort'] : 'recently_updated';
    $timestamp = function ($value) { $time = empty($value) ? 0 : @strtotime((string)$value); return $time === false ? 0 : $time; };
    usort($mods, function ($a, $b) use ($sort, $timestamp) {
        $tie = function () use ($a, $b, $timestamp) {
            $updated = $timestamp($b['updated_at'] ?? null) <=> $timestamp($a['updated_at'] ?? null);
            return $updated !== 0 ? $updated : strcasecmp((string)($a['id'] ?? ''), (string)($b['id'] ?? ''));
        };
        switch ($sort) {
            case 'recently_updated': return $timestamp($b['updated_at'] ?? null) <=> $timestamp($a['updated_at'] ?? null) ?: $tie();
            case 'recently_published':
            case 'newest': return $timestamp($b['created_at'] ?? null) <=> $timestamp($a['created_at'] ?? null) ?: $tie();
            case 'oldest': return $timestamp($a['created_at'] ?? null) <=> $timestamp($b['created_at'] ?? null) ?: $tie();
            case 'name': return strcasecmp((string)($a['versions'][0]['name'] ?? $a['id'] ?? ''), (string)($b['versions'][0]['name'] ?? $b['id'] ?? '')) ?: $tie();
            case 'name_reverse': return strcasecmp((string)($b['versions'][0]['name'] ?? $b['id'] ?? ''), (string)($a['versions'][0]['name'] ?? $a['id'] ?? '')) ?: $tie();
            case 'downloads_asc': return ((int)($a['download_count'] ?? 0) <=> (int)($b['download_count'] ?? 0)) ?: $tie();
            case 'downloads': return ((int)($b['download_count'] ?? 0) <=> (int)($a['download_count'] ?? 0)) ?: $tie();
            default: return $timestamp($b['updated_at'] ?? null) <=> $timestamp($a['updated_at'] ?? null) ?: $tie();
        }
    });

    $page = isset($q['page']) && is_scalar($q['page']) ? max(1, min(100000, (int)$q['page'])) : 1;
    $per_page = isset($q['per_page']) && is_scalar($q['per_page']) ? max(1, min(200, (int)$q['per_page'])) : 50;
    $count = count($mods);
    $slice = array_slice($mods, ($page - 1) * $per_page, $per_page);
    $public = [];
    foreach ($slice as $mod) $public[] = mod_for_public($mod);
    json_response(['error' => '', 'payload' => ['data' => $public, 'count' => $count, 'page' => $page, 'per_page' => $per_page]]);
}


function is_browser_form_request() {
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') return false;
    $mode = strtolower((string)($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
    $dest = strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
    if ($mode === 'navigate' || $dest === 'document') return true;
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    return strpos($accept, 'text/html') !== false && strpos($accept, 'application/json') === false;
}


function publish_form_response($response, $status = 200) {
    if (is_browser_form_request()) {
        $error = is_array($response) ? (string)($response['error'] ?? '') : 'Unknown publishing response';
        $payload = is_array($response['payload'] ?? null) ? $response['payload'] : [];
        if ($error !== '') {
            $flash = ['type' => 'danger', 'message' => $error];
        } elseif (($payload['metadata_source'] ?? '') === 'github_repository') {
            $flash = ['type' => 'warning', 'message' => 'Mod published. Metadata and SHA-256 were recovered from GitHub release information.'];
        } else {
            $flash = ['type' => 'success', 'message' => 'Mod published successfully. The .geode archive was inspected and its SHA-256 was calculated.'];
        }
        $_SESSION['ogi_publish_flash'] = $flash;
        header('Location: /submit', true, 303);
        exit;
    }
    return json_response($response, $status);
}


function api_mods_create() {
    if (!require_auth()) return;
    $user = current_user();
    $body = json_input();
    if (!is_array($body) || !$body) return publish_form_response(['error' => request_input_error('bad request - empty body'), 'payload' => null], 400);

    if (!isset($body['download_link']) || !is_scalar($body['download_link'])) return publish_form_response(['error' => 'download_link is required and must be text', 'payload' => null], 400);
    $download_link = trim((string)$body['download_link']);
    if ($download_link === '') return publish_form_response(['error' => 'download_link is required', 'payload' => null], 400);
    if (!is_safe_url($download_link)) return publish_form_response(['error' => 'download_link must be a public HTTP(S) URL', 'payload' => null], 400);

    $repo = normalize_github_repo($body['repo'] ?? '');
    if (!empty($body['repo']) && $repo === null) return publish_form_response(['error' => 'repo must be a valid GitHub owner/repository path', 'payload' => null], 400);

    $inspection = inspect_remote_geode_with_repo_fallback($download_link, $repo);
    if (!empty($inspection['error'])) {
        $status = strpos($inspection['error'], 'ZipArchive') !== false ? 503 : 400;
        return publish_form_response(['error' => $inspection['error'], 'payload' => null], $status);
    }
    $metadata = $inspection['metadata'];
    $modjson = $metadata['modjson'];

    $mod_id = !empty($modjson['id']) && is_scalar($modjson['id']) ? (string)$modjson['id'] : $repo;
    if (!valid_mod_id($mod_id)) return publish_form_response(['error' => 'The mod.json id is missing or invalid', 'payload' => null], 400);

    $mod_name = !empty($modjson['name']) && is_scalar($modjson['name']) ? clean_utf8((string)$modjson['name']) : $mod_id;
    $mod_tags = [];
    if (isset($modjson['tags']) && is_array($modjson['tags'])) {
        foreach ($modjson['tags'] as $tag) if (is_string($tag) && trim($tag) !== '') $mod_tags[] = text_width(trim($tag), 48, '');
    }
    $initial_version = normalize_version($body['version'] ?? ($modjson['version'] ?? null)) ?: '1.0.0';
    if (!valid_version_string($initial_version)) return publish_form_response(['error' => 'Invalid version string in request or mod.json', 'payload' => null], 400);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $existing) if (is_array($existing) && ($existing['id'] ?? null) === $mod_id) {
        return publish_form_response(['error' => 'mod already exists (by id)', 'payload' => null], 409);
    }

    $now = iso8601_utc();
    $geode_value = isset($modjson['geode']) ? normalize_geode($modjson['geode']) : null;
    $gd_value = isset($modjson['gd']) ? normalize_gd($modjson['gd']) : null;
    $version_entry = [
        'name' => $mod_name,
        'version' => $initial_version,
        'download_link' => $download_link,
        'hash' => $inspection['hash'] ?? null,
        'metadata_source' => $inspection['metadata_source'] ?? 'geode_archive',
        'metadata_warning' => $inspection['metadata_warning'] ?? null,
        'geode' => $geode_value,
        'download_count' => 0,
        'early_load' => bool_value($body['early_load'] ?? null),
        'requires_patching' => bool_value($body['requires_patching'] ?? null),
        'api' => bool_value($modjson['api'] ?? ($body['api'] ?? false)),
        'mod_id' => $mod_id,
        'gd' => expand_gd_platforms($gd_value),
        'status' => 'accepted',
        'description' => isset($modjson['description']) && is_scalar($modjson['description']) ? clean_utf8((string)$modjson['description']) : null,
        'created_at' => $now,
        'updated_at' => $now,
    ];

    $repository_url = $repo ? 'https://github.com/' . $repo : null;
    $logo_url = null;
    if (!empty($modjson['logo_url']) && is_string($modjson['logo_url']) && is_safe_url($modjson['logo_url'])) $logo_url = $modjson['logo_url'];
    elseif ($repo) $logo_url = 'https://raw.githubusercontent.com/' . $repo . '/HEAD/logo.png';

    $developers = !empty($modjson['developers']) && is_array($modjson['developers'])
        ? map_modjson_developers($modjson['developers'], $user)
        : map_modjson_developers([], $user);

    $mod = [
        'id' => $mod_id,
        'about' => $metadata['about'] ?? null,
        'changelog' => $metadata['changelog'] ?? null,
        'metadata_source' => $inspection['metadata_source'] ?? 'geode_archive',
        'metadata_warning' => $inspection['metadata_warning'] ?? null,
        'created_at' => $now,
        'updated_at' => $now,
        'developers' => $developers,
        'download_count' => 0,
        'featured' => bool_value($body['featured'] ?? false) && is_admin(),
        'tags' => array_values(array_unique($mod_tags)),
        'versions' => [$version_entry],
        'repo' => $repo,
        'repository' => $repository_url,
        'logo_url' => $logo_url,
        'links' => isset($modjson['links']) && is_array($modjson['links']) ? $modjson['links'] : null,
        'submitted_by' => $user,
    ];

    $mods[] = $mod;
    if (!db_write('mods.php', $mods)) return publish_form_response(['error' => 'Could not save mod: data directory is not writable', 'payload' => null], 500);
    api_log('mod.create', ['id' => $mod_id, 'version' => $initial_version]);
    publish_form_response(['error' => '', 'payload' => mod_for_public($mod)], 201);
}


function api_mods_get($id) {
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $m) {
        if (!is_array($m) || ($m['id'] ?? null) !== $id) continue;
        $client_gd = isset($_GET['gd']) && is_scalar($_GET['gd']) && $_GET['gd'] !== '' ? (string)$_GET['gd'] : null;
        $client_platform = isset($_GET['platform']) && is_scalar($_GET['platform']) ? (string)$_GET['platform'] : (isset($_GET['platforms']) && is_scalar($_GET['platforms']) ? (string)$_GET['platforms'] : null);
        $filtered = filter_mod_for_client_gd($m, $client_gd, $client_platform);
        if ($filtered === null) return json_response(['error' => 'mod not found for this GD version', 'payload' => null], 404);
        $m = $filtered;

        if ((empty($m['about']) || !empty($m['prefer_github_info'])) && !empty($m['repo'])) {
            $text = fetch_github_raw_text($m['repo'], 'about.md');
            if ($text === null) $text = fetch_github_raw_text($m['repo'], 'README.md');
            if ($text !== null) $m['about'] = $text;
        }
        if ((empty($m['changelog']) || !empty($m['prefer_github_info'])) && !empty($m['repo'])) {
            $text = fetch_github_raw_text($m['repo'], 'changelog.md');
            if ($text === null) $text = fetch_github_raw_text($m['repo'], 'CHANGELOG.md');
            if ($text !== null) $m['changelog'] = $text;
        }
        return json_response(['error' => '', 'payload' => mod_for_public($m)]);
    }

    if (defined('UPSTREAM_URL') && UPSTREAM_URL) {
        $up = fetch_upstream_json("/v1/mods/" . rawurlencode($id));
        if ($up && isset($up['error']) && $up['error'] === '' && isset($up['payload']) && is_array($up['payload'])) {
            $client_gd = isset($_GET['gd']) && is_scalar($_GET['gd']) && $_GET['gd'] !== '' ? (string)$_GET['gd'] : null;
            $client_platform = isset($_GET['platform']) && is_scalar($_GET['platform']) ? (string)$_GET['platform'] : (isset($_GET['platforms']) && is_scalar($_GET['platforms']) ? (string)$_GET['platforms'] : null);
            $filtered = filter_mod_for_client_gd($up['payload'], $client_gd, $client_platform);
            if ($filtered === null) return json_response(['error' => 'mod not found for this GD version', 'payload' => null], 404);
            return json_response(['error' => '', 'payload' => $filtered]);
        }
        if ($up === null) return json_response(['error' => 'upstream unavailable', 'payload' => null], 502);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mods_update_admin($id) {
    if (!require_admin()) return;
    $body = json_input();
    if (!is_array($body) || !$body) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $i => $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $id) continue;
        if (array_key_exists('featured', $body)) $mods[$i]['featured'] = bool_value($body['featured']);
        if (array_key_exists('about', $body)) {
            if (!is_scalar($body['about'])) return json_response(['error' => 'about must be text', 'payload' => null], 400);
            $mods[$i]['about'] = clean_utf8((string)$body['about']);
        }
        $mods[$i]['updated_at'] = iso8601_utc();
        if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not save mod changes', 'payload' => null], 500);
        return json_response(['error' => '', 'payload' => mod_for_public($mods[$i])], 200);
    }
    json_response(['error' => 'not found', 'payload' => null], 404);
}


function api_mods_update_owner($id) {
    if (!require_auth()) return;
    $user = current_user();
    $body = json_input();
    if (!is_array($body) || !$body) return json_response(['error' => request_input_error('bad request - empty body'), 'payload' => null], 400);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $i => $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $id) continue;
        if (!mod_user_can_manage($mod, $user)) return json_response(['error' => 'forbidden - only owner or admin can update', 'payload' => null], 403);

        if (array_key_exists('tags', $body)) {
            $tags = $body['tags'];
            if (is_string($tags)) $tags = explode(',', $tags);
            if (!is_array($tags)) return json_response(['error' => 'tags must be an array or comma-separated string', 'payload' => null], 400);
            $clean_tags = [];
            foreach ($tags as $tag) if (is_scalar($tag) && trim((string)$tag) !== '') $clean_tags[] = text_width(trim((string)$tag), 48, '');
            $mods[$i]['tags'] = array_values(array_unique($clean_tags));
        }

        if (isset($body['owner_display_name'])) {
            if (!is_scalar($body['owner_display_name'])) return json_response(['error' => 'owner_display_name must be text', 'payload' => null], 400);
            $new_name = trim((string)$body['owner_display_name']);
            if (strlen($new_name) > 128) return json_response(['error' => 'owner display name is too long', 'payload' => null], 400);
            if ($new_name !== '' && !empty($mods[$i]['developers']) && is_array($mods[$i]['developers'])) {
                $updated = false;
                foreach ($mods[$i]['developers'] as $developer_index => $developer) {
                    if (!empty($developer['is_owner'])) {
                        $mods[$i]['developers'][$developer_index]['display_name'] = clean_utf8($new_name);
                        $updated = true;
                        break;
                    }
                }
                if (!$updated && count($mods[$i]['developers']) > 0) $mods[$i]['developers'][0]['display_name'] = clean_utf8($new_name);
            }
        }

        if (array_key_exists('prefer_github_info', $body)) $mods[$i]['prefer_github_info'] = bool_value($body['prefer_github_info']);
        if (array_key_exists('about', $body)) {
            if (!is_scalar($body['about'])) return json_response(['error' => 'about must be text', 'payload' => null], 400);
            $mods[$i]['about'] = clean_utf8((string)$body['about']);
        }
        if (array_key_exists('changelog', $body)) {
            if (!is_scalar($body['changelog'])) return json_response(['error' => 'changelog must be text', 'payload' => null], 400);
            $mods[$i]['changelog'] = clean_utf8((string)$body['changelog']);
        }
        if (array_key_exists('logo_url', $body)) {
            if (!is_scalar($body['logo_url'])) return json_response(['error' => 'logo_url must be text', 'payload' => null], 400);
            $logo = trim((string)$body['logo_url']);
            if ($logo !== '' && !is_safe_url($logo)) return json_response(['error' => 'logo_url must be a public HTTP(S) URL', 'payload' => null], 400);
            $mods[$i]['logo_url'] = $logo !== '' ? $logo : null;
        }
        if (isset($body['links'])) {
            if (!is_array($body['links'])) return json_response(['error' => 'links must be an object or array', 'payload' => null], 400);
            $mods[$i]['links'] = $body['links'];
        }

        $new_metadata = null;
        if (isset($body['download_link']) && !is_scalar($body['download_link'])) return json_response(['error' => 'download_link must be text', 'payload' => null], 400);
        $download_link = trim((string)($body['download_link'] ?? ''));
        if ($download_link !== '') {
            if (!is_safe_url($download_link)) return json_response(['error' => 'download_link must be a public HTTP(S) URL', 'payload' => null], 400);
            $inspection = inspect_remote_geode_with_repo_fallback($download_link, $mods[$i]['repo'] ?? null);
            if (!empty($inspection['error'])) {
                $status = strpos($inspection['error'], 'ZipArchive') !== false ? 503 : 400;
                return json_response(['error' => $inspection['error'], 'payload' => null], $status);
            }
            $new_metadata = $inspection['metadata'];
            $inner = $new_metadata['modjson'];
            if (!empty($inner['id']) && (string)$inner['id'] !== (string)$id) {
                return json_response(['error' => 'mod id inside .geode does not match existing mod id', 'payload' => null], 400);
            }

            $version = normalize_version($body['version'] ?? ($inner['version'] ?? null)) ?: date('YmdHis');
            if (!valid_version_string($version)) return json_response(['error' => 'Invalid version string', 'payload' => null], 400);
            $now = iso8601_utc();
            $new_version = [
                'name' => isset($inner['name']) && is_scalar($inner['name']) ? clean_utf8((string)$inner['name']) : (string)($body['name'] ?? ($mods[$i]['repo'] ?? $id)),
                'version' => $version,
                'download_link' => $download_link,
                'hash' => $inspection['hash'] ?? null,
                'metadata_source' => $inspection['metadata_source'] ?? 'geode_archive',
                'metadata_warning' => $inspection['metadata_warning'] ?? null,
                'geode' => isset($inner['geode']) ? normalize_geode($inner['geode']) : (isset($body['geode']) ? normalize_geode($body['geode']) : null),
                'download_count' => 0,
                'early_load' => bool_value($body['early_load'] ?? false),
                'requires_patching' => bool_value($body['requires_patching'] ?? false),
                'api' => bool_value($inner['api'] ?? ($body['api'] ?? false)),
                'mod_id' => $id,
                'gd' => isset($inner['gd']) ? normalize_gd($inner['gd']) : (isset($body['gd']) ? normalize_gd($body['gd']) : null),
                'status' => 'accepted',
                'description' => isset($inner['description']) && is_scalar($inner['description']) ? clean_utf8((string)$inner['description']) : (isset($body['description']) ? clean_utf8((string)$body['description']) : (!empty($new_metadata['about']) ? text_width($new_metadata['about'], 1000, '...') : null)),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (!isset($mods[$i]['versions']) || !is_array($mods[$i]['versions'])) $mods[$i]['versions'] = [];
            $replaced = false;
            foreach ($mods[$i]['versions'] as $version_index => $old_version) {
                if (($old_version['version'] ?? null) === $version) {
                    $new_version['download_count'] = (int)($old_version['download_count'] ?? 0);
                    $new_version['created_at'] = $old_version['created_at'] ?? $now;
                    $mods[$i]['versions'][$version_index] = $new_version;
                    $replaced = true;
                    break;
                }
            }
            if (!$replaced) array_unshift($mods[$i]['versions'], $new_version);
            api_log('mod.update.owner', ['id' => $id, 'version' => $version, 'replaced' => $replaced]);
        }

        if ($new_metadata !== null) {
            if (!empty($new_metadata['about'])) $mods[$i]['about'] = $new_metadata['about'];
            if (!empty($new_metadata['changelog'])) $mods[$i]['changelog'] = $new_metadata['changelog'];
        } elseif (bool_value($body['refresh_metadata'] ?? false) && !empty($mods[$i]['versions'][0]['download_link'])) {
            $refresh = extract_metadata_from_geode($mods[$i]['versions'][0]['download_link']);
            if (is_array($refresh)) {
                if (!empty($refresh['about'])) $mods[$i]['about'] = $refresh['about'];
                if (!empty($refresh['changelog'])) $mods[$i]['changelog'] = $refresh['changelog'];
            }
        }

        $mods[$i]['updated_at'] = iso8601_utc();
        if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not save mod changes', 'payload' => null], 500);
        return json_response(['error' => '', 'payload' => mod_for_public($mods[$i])], 200);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mods_delete($id) {
    if (!require_auth()) return;
    $u = current_user();

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $i => $m) {
        if (!is_array($m) || ($m['id'] ?? null) !== $id) continue;
        if (!mod_user_can_manage($m, $u)) return json_response(['error' => 'forbidden - only owner or admin can delete', 'payload' => null], 403);

        array_splice($mods, $i, 1);
        if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not delete mod', 'payload' => null], 500);

        $deprec = db_read('deprecations.php');
        if (!is_array($deprec)) $deprec = [];
        $deprec = array_values(array_filter($deprec, fn($d) => !is_array($d) || !isset($d['mod_id']) || $d['mod_id'] !== $id));
        db_write('deprecations.php', $deprec);

        api_log('mod.delete', ['id' => $id]);
        return json_response(['error' => '', 'payload' => null], 204);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mods_updates() {
    $q = $_GET;
    if (!isset($q['ids']) || !is_scalar($q['ids']) || trim((string)$q['ids']) === '') return json_response(['error' => 'bad request - ids required', 'payload' => null], 400);

    // Bound the comma-separated request before parsing it.
    $raw = trim((string)$q['ids']);
    if (strlen($raw) > 20000) return json_response(['error' => 'ids too long', 'payload' => null], 400);

    $up = fetch_upstream_json('/v1/mods/updates', $q);
    $up_payload = ['deprecations' => [], 'updates' => []];
    if ($up && isset($up['error']) && $up['error'] === '' && isset($up['payload']) && is_array($up['payload'])) {
        $up_payload = $up['payload'];
        if (!is_array($up_payload['deprecations'] ?? null)) $up_payload['deprecations'] = [];
        if (!is_array($up_payload['updates'] ?? null)) $up_payload['updates'] = [];
    }

    $ids = array_values(array_unique(array_filter(array_map('trim', preg_split('/[;,]+/', $raw)), function ($id) { return $id !== ''; })));
    if (count($ids) > 500) return json_response(['error' => 'Too many mod IDs (maximum 500)', 'payload' => null], 400);
    $client_geode = isset($q['geode']) && is_scalar($q['geode']) ? (string)$q['geode'] : null;
    $client_gd = isset($q['gd']) && is_scalar($q['gd']) ? (string)$q['gd'] : null;
    $platform = isset($q['platform']) && is_scalar($q['platform']) ? (string)$q['platform'] : (isset($q['platforms']) && is_scalar($q['platforms']) ? (string)$q['platforms'] : null);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    $deprec = db_read('deprecations.php');
    if (!is_array($deprec)) $deprec = [];

    $mods_index = [];
    foreach ($mods as $m) if (is_array($m) && !empty($m['id'])) $mods_index[(string)$m['id']] = $m;

    $local_deprec = array_values(array_filter($deprec, fn($d) => is_array($d) && isset($d['mod_id']) && in_array($d['mod_id'], $ids, true)));

    $local_updates = [];
    foreach ($ids as $id) {
        if (!isset($mods_index[$id])) continue;
        $mod = $mods_index[$id];
        $chosen = null;

        if (!empty($mod['versions']) && is_array($mod['versions'])) {
            foreach ($mod['versions'] as $v) {
                if (!is_array($v)) continue;
                if (!empty($v['status']) && strtolower((string)$v['status']) !== 'accepted') continue;
                $v_geode = isset($v['geode']) ? normalize_geode($v['geode']) : null;
                if ($v_geode !== null && $client_geode !== null && version_compare($v_geode, $client_geode, '>')) continue;

                $v_gd = $v['gd'] ?? ($mod['gd'] ?? null);
                if (!empty($client_gd) && !gd_target_is_compatible($v_gd, $client_gd, $platform)) continue;
                $chosen = $v;
                break;
            }
        }
        if ($chosen === null) continue;

        $local_updates[] = [
            'id' => $mod['id'], 'version' => $chosen['version'] ?? '',
            'download_link' => $chosen['download_link'] ?? '',
            'dependencies' => $chosen['dependencies'] ?? [],
            'incompatibilities' => $chosen['incompatibilities'] ?? [],
            'gd' => $chosen['gd'] ?? null, 'replacement' => null,
        ];
    }

    if (!empty($client_gd)) {
        $up_payload['updates'] = array_values(array_filter($up_payload['updates'], function ($u) use ($client_gd, $platform) {
            return is_array($u) && gd_target_is_compatible($u['gd'] ?? null, $client_gd, $platform);
        }));
    }

    $upstream_updates = array_values(array_filter($up_payload['updates'], fn($u) => is_array($u) && !empty($u['id'])));
    $merged_updates = [];
    foreach ($upstream_updates as $u) $merged_updates[(string)$u['id']] = $u;
    foreach ($local_updates as $lu) $merged_updates[(string)$lu['id']] = $lu;

    $final_updates = [];
    foreach ($upstream_updates as $u) {
        $key = (string)$u['id'];
        if (isset($merged_updates[$key])) { $final_updates[] = $merged_updates[$key]; unset($merged_updates[$key]); }
    }
    foreach ($merged_updates as $rem) $final_updates[] = $rem;

    $upstream_deprecations = array_values(array_filter($up_payload['deprecations'], 'is_array'));
    $all_deprec = array_merge($upstream_deprecations, $local_deprec);
    $seen = [];
    $final_deprec = [];
    foreach ($all_deprec as $d) {
        $key = ($d['mod_id'] ?? '') . '|' . ($d['id'] ?? md5(json_encode_safe($d, false)));
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $final_deprec[] = $d;
    }

    json_response(['error' => '', 'payload' => ['deprecations' => $final_deprec, 'updates' => array_values($final_updates)]], 200);
}


function api_mod_add_developer($modid) {
    if (!require_auth()) return;
    $body = json_input();
    if (!is_array($body) || !isset($body['username']) || !is_scalar($body['username']) || trim((string)$body['username']) === '') return json_response(['error' => request_input_error('username is required'), 'payload' => null], 400);

    $mods = db_read('mods.php') ?: [];
    foreach ($mods as $i => $m) {
        if (!is_array($m) || ($m['id'] ?? null) !== $modid) continue;

        $u = current_user();
        if (!mod_user_can_manage($m, $u)) return json_response(['error' => 'forbidden', 'payload' => null], 403);
        if (!isset($mods[$i]['developers']) || !is_array($mods[$i]['developers'])) $mods[$i]['developers'] = [];

        $username = trim((string)$body['username']);
        if (!preg_match('/^(?!-)[A-Za-z0-9-]{1,39}(?<!-)$/', $username)) return json_response(['error' => 'Invalid GitHub username', 'payload' => null], 400);
        if (isset($body['role']) && !is_scalar($body['role'])) return json_response(['error' => 'Invalid developer role', 'payload' => null], 400);
        $role = !empty($body['role']) ? trim((string)$body['role']) : null;
        $allowed_roles = ['Owner', 'Developer', 'Porter', 'Contributor'];
        if ($role !== null && !in_array($role, $allowed_roles, true)) return json_response(['error' => 'Invalid developer role', 'payload' => null], 400);
        $is_owner = array_key_exists('is_owner', $body) ? bool_value($body['is_owner']) : (strtolower((string)$role) === 'owner');
        if ($role === null) $role = default_developer_role($is_owner);

        $found = false;
        foreach ($mods[$i]['developers'] as $j => $d) {
            if (is_array($d) && !empty($d['username']) && $d['username'] === $username) {
                $mods[$i]['developers'][$j]['is_owner'] = $is_owner;
                $mods[$i]['developers'][$j]['role'] = $role;
                $found = true;
                break;
            }
        }
        if (!$found) $mods[$i]['developers'][] = ['id' => null, 'username' => $username, 'display_name' => $username, 'is_owner' => $is_owner, 'role' => $role];

        $mods[$i]['updated_at'] = iso8601_utc();
        if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not save developer changes', 'payload' => null], 500);
        return json_response(['error' => '', 'payload' => null], 204);
    }
    json_response(['error' => 'not found', 'payload' => null], 404);
}


function api_mod_remove_developer($modid, $username) {
    if (!require_auth()) return;
    $mods = db_read('mods.php') ?: [];
    foreach ($mods as $i => $m) {
        if (!is_array($m) || ($m['id'] ?? null) !== $modid) continue;

        $u = current_user();
        if (!mod_user_can_manage($m, $u)) return json_response(['error' => 'forbidden', 'payload' => null], 403);
        if (!isset($mods[$i]['developers']) || !is_array($mods[$i]['developers'])) $mods[$i]['developers'] = [];

        $target_index = null;
        $remaining_owners = 0;
        foreach ($mods[$i]['developers'] as $j => $developer) {
            if (!is_array($developer)) continue;
            if (!empty($developer['is_owner']) && strcasecmp((string)($developer['username'] ?? ''), (string)$username) !== 0) $remaining_owners++;
            if (strcasecmp((string)($developer['username'] ?? ''), (string)$username) === 0) $target_index = $j;
        }
        if ($target_index !== null) {
            if (!empty($mods[$i]['developers'][$target_index]['is_owner']) && $remaining_owners === 0 && !is_admin()) return json_response(['error' => 'Cannot remove the last owner; assign another owner first', 'payload' => null], 409);
            array_splice($mods[$i]['developers'], $target_index, 1);
            $mods[$i]['updated_at'] = iso8601_utc();
            if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not remove developer', 'payload' => null], 500);
            return json_response(['error' => '', 'payload' => null], 204);
        }
        return json_response(['error' => 'developer not found', 'payload' => null], 404);
    }
    json_response(['error' => 'not found', 'payload' => null], 404);
}


function api_mod_logo($modid) {
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $m) {
        if (!is_array($m) || ($m['id'] ?? null) !== $modid) continue;
        if (!empty($m['logo_url']) && is_string($m['logo_url']) && is_safe_url($m['logo_url'])) { header('Location: ' . $m['logo_url'], true, 302); exit; }
        $repo = normalize_github_repo($m['repo'] ?? null);
        if ($repo !== null) { header('Location: https://raw.githubusercontent.com/' . $repo . '/HEAD/logo.png', true, 302); exit; }
        json_response(['error' => 'not found', 'payload' => null], 404);
    }

    if (defined('UPSTREAM_URL') && is_string(UPSTREAM_URL) && is_safe_url(rtrim(UPSTREAM_URL, '/'))) {
        $url = rtrim(UPSTREAM_URL, '/') . '/v1/mods/' . rawurlencode($modid) . '/logo';
        header('Location: ' . $url, true, 302);
        exit;
    }
    json_response(['error' => 'not found', 'payload' => null], 404);
}


function api_stats() {
    // stats changes often (counters), but a 30s etag is still useful
    json_response_etag(['error' => '', 'payload' => api_stats_payload()], 200, 30);
}


function api_stats_payload() {
    $mods = db_read('mods.php');
    $devs = db_read('developers.php');
    if (!is_array($mods)) $mods = [];
    if (!is_array($devs)) $devs = [];
    $mods = array_values(array_filter($mods, 'is_array'));
    $devs = array_values(array_filter($devs, 'is_array'));
    $featured = 0;
    foreach ($mods as $m) if (!empty($m['featured'])) $featured++;
    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    return [
        'total_mod_count' => count($mods),
        'total_registered_developers' => count($devs),
        'featured_count' => $featured,
        'total_comments' => count($comments),
    ];
}
