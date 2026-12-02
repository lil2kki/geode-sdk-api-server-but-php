<?php

/**
 * Open Geode Index
 * Module: Api/Versions
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function api_mod_versions_index($modid) {
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $modid) continue;
        $client_gd = isset($_GET['gd']) && is_scalar($_GET['gd']) && $_GET['gd'] !== '' ? (string)$_GET['gd'] : null;
        $client_platform = isset($_GET['platform']) && is_scalar($_GET['platform']) ? (string)$_GET['platform'] : (isset($_GET['platforms']) && is_scalar($_GET['platforms']) ? (string)$_GET['platforms'] : null);
        $filtered = filter_mod_for_client_gd($mod, $client_gd, $client_platform);
        if ($filtered === null) return json_response(['error' => 'mod not found for this GD version', 'payload' => null], 404);
        $out = [];
        $versions = is_array($filtered['versions'] ?? null) ? $filtered['versions'] : [];
        foreach ($versions as $version_entry) if (is_array($version_entry)) $out[] = version_for_public($modid, $version_entry);
        return json_response(['error' => '', 'payload' => $out]);
    }

    if (defined('UPSTREAM_URL') && UPSTREAM_URL) {
        $up = fetch_upstream_json('/v1/mods/' . rawurlencode($modid) . '/versions');
        if (is_array($up) && ($up['error'] ?? null) === '' && is_array($up['payload'] ?? null)) {
            $client_gd = isset($_GET['gd']) && is_scalar($_GET['gd']) && $_GET['gd'] !== '' ? (string)$_GET['gd'] : null;
            $client_platform = isset($_GET['platform']) && is_scalar($_GET['platform']) ? (string)$_GET['platform'] : (isset($_GET['platforms']) && is_scalar($_GET['platforms']) ? (string)$_GET['platforms'] : null);
            $payload = array_values(array_filter($up['payload'], function ($version_entry) use ($client_gd, $client_platform) {
                return is_array($version_entry) && ($client_gd === null || gd_target_is_compatible($version_entry['gd'] ?? null, $client_gd, $client_platform));
            }));
            if ($client_gd !== null) {
                $payload = array_slice($payload, 0, 1);
            }
            return json_response(['error' => '', 'payload' => $payload]);
        }
        if ($up === null) return json_response(['error' => 'upstream unavailable', 'payload' => null], 502);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mod_versions_create($modid) {
    if (!require_auth()) return;
    $body = json_input();
    if (!is_array($body) || !isset($body['download_link']) || !is_scalar($body['download_link']) || trim((string)$body['download_link']) === '') return json_response(['error' => request_input_error('download_link is required and must be text'), 'payload' => null], 400);

    $download_link = trim((string)$body['download_link']);
    if (!is_safe_url($download_link)) return json_response(['error' => 'download_link must be a public HTTP(S) URL', 'payload' => null], 400);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $i => $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $modid) continue;
        if (!mod_user_can_manage($mod)) return json_response(['error' => 'forbidden - only owner or admin can publish versions', 'payload' => null], 403);

        $inspection = inspect_remote_geode_with_repo_fallback($download_link, $mod['repo'] ?? null);
        if (!empty($inspection['error'])) {
            $status = strpos($inspection['error'], 'ZipArchive') !== false ? 503 : 400;
            return json_response(['error' => $inspection['error'], 'payload' => null], $status);
        }
        $metadata = $inspection['metadata'];
        $inner = $metadata['modjson'];
        if (!empty($inner['id']) && (string)$inner['id'] !== (string)$modid) {
            return json_response(['error' => 'mod id inside .geode does not match the target mod id', 'payload' => null], 400);
        }

        $version = normalize_version($body['version'] ?? ($inner['version'] ?? null)) ?: date('YmdHis');
        if (!valid_version_string($version)) return json_response(['error' => 'Invalid version string', 'payload' => null], 400);
        $now = iso8601_utc();
        $new_version = [
            'name' => isset($inner['name']) && is_scalar($inner['name']) ? clean_utf8((string)$inner['name']) : (isset($body['name']) && is_scalar($body['name']) ? clean_utf8((string)$body['name']) : $modid),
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
            'mod_id' => $modid,
            'gd' => isset($inner['gd']) ? normalize_gd($inner['gd']) : (isset($body['gd']) ? normalize_gd($body['gd']) : null),
            'status' => 'accepted',
            'description' => isset($inner['description']) && is_scalar($inner['description']) ? clean_utf8((string)$inner['description']) : (!empty($metadata['about']) ? text_width($metadata['about'], 1000, '...') : null),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (!isset($mods[$i]['versions']) || !is_array($mods[$i]['versions'])) $mods[$i]['versions'] = [];
        $replaced = false;
        foreach ($mods[$i]['versions'] as $version_index => $old_version) {
            if (!is_array($old_version)) continue;
            if (($old_version['version'] ?? null) === $version) {
                $new_version['download_count'] = (int)($old_version['download_count'] ?? 0);
                $new_version['created_at'] = $old_version['created_at'] ?? $now;
                $mods[$i]['versions'][$version_index] = $new_version;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) array_unshift($mods[$i]['versions'], $new_version);
        if (!empty($metadata['about'])) $mods[$i]['about'] = $metadata['about'];
        if (!empty($metadata['changelog'])) $mods[$i]['changelog'] = $metadata['changelog'];
        $mods[$i]['updated_at'] = $now;

        if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not save the new version', 'payload' => null], 500);
        api_log('mod.version.create', ['id' => $modid, 'version' => $version, 'replaced' => $replaced]);
        json_response(['error' => '', 'payload' => version_for_public($modid, $new_version)], $replaced ? 200 : 201);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mod_versions_get($modid, $version) {
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $modid) continue;
        $client_gd = isset($_GET['gd']) && is_scalar($_GET['gd']) && $_GET['gd'] !== '' ? (string)$_GET['gd'] : null;
        $client_platform = isset($_GET['platform']) && is_scalar($_GET['platform']) ? (string)$_GET['platform'] : (isset($_GET['platforms']) && is_scalar($_GET['platforms']) ? (string)$_GET['platforms'] : null);
        $filtered = filter_mod_for_client_gd($mod, $client_gd, $client_platform);
        if ($filtered === null) return json_response(['error' => 'mod not found for this GD version', 'payload' => null], 404);
        foreach ((is_array($filtered['versions'] ?? null) ? $filtered['versions'] : []) as $entry) {
            if (is_array($entry) && ($entry['version'] ?? null) === $version) return json_response(['error' => '', 'payload' => version_for_public($modid, $entry)]);
        }
        return json_response(['error' => 'version not found for this GD version', 'payload' => null], 404);
    }

    if (defined('UPSTREAM_URL') && UPSTREAM_URL) {
        $up = fetch_upstream_json('/v1/mods/' . rawurlencode($modid) . '/versions/' . rawurlencode($version));
        if (is_array($up) && ($up['error'] ?? null) === '' && is_array($up['payload'] ?? null)) {
            $client_gd = isset($_GET['gd']) && is_scalar($_GET['gd']) && $_GET['gd'] !== '' ? (string)$_GET['gd'] : null;
            $client_platform = isset($_GET['platform']) && is_scalar($_GET['platform']) ? (string)$_GET['platform'] : (isset($_GET['platforms']) && is_scalar($_GET['platforms']) ? (string)$_GET['platforms'] : null);
            if ($client_gd !== null && !gd_target_is_compatible($up['payload']['gd'] ?? null, $client_gd, $client_platform)) {
                return json_response(['error' => 'version not found for this GD version', 'payload' => null], 404);
            }
            return json_response(['error' => '', 'payload' => $up['payload']]);
        }
        if ($up === null) return json_response(['error' => 'upstream unavailable', 'payload' => null], 502);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mod_versions_update($modid, $version) {
    if (!require_admin()) return;
    $body = json_input();
    if (!is_array($body) || !$body) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);

    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $i => $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $modid) continue;
        foreach ((is_array($mod['versions'] ?? null) ? $mod['versions'] : []) as $j => $entry) {
            if (!is_array($entry) || ($entry['version'] ?? null) !== $version) continue;

            if (isset($body['status'])) {
                if (!is_scalar($body['status'])) return json_response(['error' => 'Invalid version status', 'payload' => null], 400);
                $status = strtolower(trim((string)$body['status']));
                if (!in_array($status, ['accepted', 'rejected', 'pending', 'deprecated'], true)) return json_response(['error' => 'Invalid version status', 'payload' => null], 400);
                $mods[$i]['versions'][$j]['status'] = $status;
            }
            if (isset($body['info'])) {
                if (!is_scalar($body['info'])) return json_response(['error' => 'info must be text', 'payload' => null], 400);
                $mods[$i]['versions'][$j]['info'] = clean_utf8((string)$body['info']);
            }
            if (isset($body['download_link']) && !is_scalar($body['download_link'])) return json_response(['error' => 'download_link must be text', 'payload' => null], 400);
            if (!empty($body['download_link'])) {
                $download_link = trim((string)$body['download_link']);
                if (!is_safe_url($download_link)) return json_response(['error' => 'download_link must be a public HTTP(S) URL', 'payload' => null], 400);
                $hash = compute_remote_sha256($download_link);
                if ($hash === null) return json_response(['error' => 'Could not download file or calculate SHA-256; version was not changed', 'payload' => null], 400);
                $mods[$i]['versions'][$j]['download_link'] = $download_link;
                $mods[$i]['versions'][$j]['hash'] = $hash;
            }

            $mods[$i]['versions'][$j]['updated_at'] = iso8601_utc();
            $mods[$i]['updated_at'] = iso8601_utc();
            if (!db_write('mods.php', $mods)) return json_response(['error' => 'Could not save version changes', 'payload' => null], 500);
            return json_response(['error' => '', 'payload' => $mods[$i]['versions'][$j]], 200);
        }
        return json_response(['error' => 'version not found', 'payload' => null], 404);
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}


function api_mod_versions_download($modid, $version) {
    $mods = db_read('mods.php');
    if (!is_array($mods)) $mods = [];
    foreach ($mods as $i => $mod) {
        if (!is_array($mod) || ($mod['id'] ?? null) !== $modid) continue;
        foreach ((is_array($mod['versions'] ?? null) ? $mod['versions'] : []) as $j => $entry) {
            if (!is_array($entry) || ($entry['version'] ?? null) !== $version) continue;
            $download_link = trim((string)($entry['download_link'] ?? ''));
            if ($download_link !== '' && is_safe_url($download_link)) {
                $resolved = resolve_final_url($download_link);
                $target = !empty($resolved['url']) ? $resolved['url'] : $download_link;
                if (!empty($resolved['url']) && $resolved['code'] >= 200 && $resolved['code'] < 400) {
                    $mods[$i]['versions'][$j]['download_count'] = (int)($mods[$i]['versions'][$j]['download_count'] ?? 0) + 1;
                    $mods[$i]['download_count'] = (int)($mods[$i]['download_count'] ?? 0) + 1;
                    db_write('mods.php', $mods);
                }
                header('Location: ' . $target, true, 302);
                exit;
            }
            return json_response(['error' => 'version download link is missing or unsafe', 'payload' => null], 502);
        }
        return json_response(['error' => 'version not found', 'payload' => null], 404);
    }

    if (defined('UPSTREAM_URL') && UPSTREAM_URL && is_safe_url(rtrim((string)UPSTREAM_URL, '/'))) {
        $url = rtrim((string)UPSTREAM_URL, '/') . '/v1/mods/' . rawurlencode($modid) . '/versions/' . rawurlencode($version) . '/download';
        header('Location: ' . $url, true, 302);
        exit;
    }
    json_response(['error' => 'mod not found', 'payload' => null], 404);
}
