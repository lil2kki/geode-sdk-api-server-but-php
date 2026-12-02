<?php

/**
 * Open Geode Index
 * Module: Upstream/Client
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function fetch_upstream_json($path, $query = [], $ttl = UPSTREAM_CACHE_TTL) {
    $base = defined('UPSTREAM_URL') ? rtrim((string)UPSTREAM_URL, '/') : 'https://api.geode-sdk.org';
    if (!is_safe_url($base)) return null;
    $url = $base . '/' . ltrim((string)$path, '/');
    if (!empty($query)) $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);

    $cache_dir = DATA_DIR . '/cache';
    $use_cache = (int)$ttl > 0 && is_dir($cache_dir) && is_writable($cache_dir);
    $cache_file = $cache_dir . '/' . md5($url) . '.php';
    if ($use_cache && is_file($cache_file) && (time() - filemtime($cache_file)) < (int)$ttl) {
        $cacheLockPath = $cache_file . '.lock';
        $cache_lock = is_link($cacheLockPath) ? false : @fopen($cacheLockPath, 'c');
        if ($cache_lock !== false) {
            if (@flock($cache_lock, LOCK_SH)) {
                try {
                    $cached = ogi_data_normalize_for_api(ogi_data_load_php($cache_file));
                    if (is_array($cached)) {
                        @flock($cache_lock, LOCK_UN);
                        fclose($cache_lock);
                        return $cached;
                    }
                } catch (Throwable $e) {
                    error_log('[OGI] Ignoring invalid upstream PHP cache: ' . $e->getMessage());
                }
                @flock($cache_lock, LOCK_UN);
            }
            fclose($cache_lock);
        }
    }

    $remote = open_remote_stream($url, 20, 5, 8 * 1024 * 1024);
    if ($remote === null) return null;
    $res = @stream_get_contents($remote['stream'], 8 * 1024 * 1024 + 1);
    fclose($remote['stream']);
    if (!is_string($res) || strlen($res) > 8 * 1024 * 1024) return null;

    $decoded = json_decode($res, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) return null;
    if ($use_cache && (!isset($decoded['error']) || $decoded['error'] === '')) {
        if (ogi_data_write_php_file($cache_file, $decoded, '.ogi-cache-') === false) {
            error_log('[OGI] Could not write upstream PHP cache');
        }
    }
    return $decoded;
}


function resolve_final_url($url, $max_redirects = 8, $timeout = 8) {
    if (!is_safe_url($url)) return ['url' => null, 'code' => null];
    $remote = open_remote_stream($url, $timeout, $max_redirects, 1024, 'HEAD');
    if ($remote !== null && in_array((int)$remote['status'], [405, 501], true)) {
        fclose($remote['stream']);
        $remote = open_remote_stream($url, $timeout, $max_redirects, 65536, 'GET', ['Range' => 'bytes=0-0']);
    }
    if ($remote === null) return ['url' => null, 'code' => null];
    $result = ['url' => $remote['url'], 'code' => $remote['status']];
    fclose($remote['stream']);
    return $result;
}


function iso8601_utc($ts = null) {
    if ($ts === null) $ts = time();
    return gmdate('Y-m-d\TH:i:s\Z', (int)$ts);
}


function fetch_github_raw_json($repo, $path, $ref = 'HEAD') {
    $ref = trim((string)$ref);
    if ($ref === '' || preg_match('/[\\x00-\\x20\\x7f]/', $ref)) return null;
    $url = "https://raw.githubusercontent.com/{$repo}/" . rawurlencode($ref) . "/{$path}";
    $remote = open_remote_stream($url, 8, 2, 2 * 1024 * 1024);
    if ($remote === null) return null;
    $res = stream_get_contents($remote['stream'], 2 * 1024 * 1024 + 1);
    fclose($remote['stream']);
    if (!is_string($res) || strlen($res) > 2 * 1024 * 1024) return null;
    $decoded = json_decode($res, true);
    return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
}


function fetch_github_raw_text($repo, $path, $ref = 'HEAD') {
    $ref = trim((string)$ref);
    if ($ref === '' || preg_match('/[\\x00-\\x20\\x7f]/', $ref)) return null;
    $url = "https://raw.githubusercontent.com/{$repo}/" . rawurlencode($ref) . "/{$path}";
    $remote = open_remote_stream($url, 8, 2, 2 * 1024 * 1024);
    if ($remote === null) return null;
    $res = stream_get_contents($remote['stream'], 2 * 1024 * 1024 + 1);
    fclose($remote['stream']);
    return is_string($res) && strlen($res) <= 2 * 1024 * 1024 ? $res : null;
}
