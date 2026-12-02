<?php

/**
 * Open Geode Index
 * Module: Files/GeodePackage
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function compute_remote_sha256($url, $max_bytes = MAX_UPLOAD_BYTES, $timeout = 60, $max_redirects = 8) {
    $tmp = fetch_remote_file_to_temp($url, $max_bytes, $timeout, $max_redirects);
    if ($tmp === null) return null;
    $hash = @hash_file('sha256', $tmp);
    @unlink($tmp);
    return $hash === false ? null : $hash;
}


function ogi_cleanup_stale_download_files($maxAge = 21600) {
    if (!is_dir(DATA_DIR) || !is_writable(DATA_DIR)) return;
    $cutoff = time() - max(3600, (int)$maxAge);
    foreach (glob(DATA_DIR . '/.ogi-download-*') ?: [] as $path) {
        if (!is_file($path) || is_link($path)) continue;
        $modified = @filemtime($path);
        if (is_int($modified) && $modified < $cutoff) @unlink($path);
    }
}


function fetch_remote_file_to_temp($url, $max_bytes = MAX_UPLOAD_BYTES, $timeout = 35, $max_redirects = 8) {
    unset($GLOBALS['OGI_REMOTE_FETCH_ERROR']);
    // A request killed by the shared host may leave a partial archive behind.
    // Remove only our own old download files so they cannot fill the account quota.
    ogi_cleanup_stale_download_files();
    if (PHP_INT_SIZE < 8) {
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The server must use 64-bit PHP to inspect large .geode archives.';
        return null;
    }
    $max_bytes = max(1, (int)$max_bytes);
    // Shared hosting often restricts the system temp directory. Keep the download
    // beside the site's private datasets, where the application already needs write access.
    $tmp = ogi_create_local_temp_file(DATA_DIR, '.ogi-download-');
    if ($tmp === false || realpath(dirname($tmp)) !== realpath(DATA_DIR)) {
        if (is_string($tmp) && $tmp !== '') @unlink($tmp);
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Cannot create a temporary archive in the site data directory. Check that the data directory is writable and has enough disk quota.';
        error_log('[OGI] ' . $GLOBALS['OGI_REMOTE_FETCH_ERROR']);
        return null;
    }
    @chmod($tmp, 0600);
    $out = @fopen($tmp, 'wb');
    if ($out === false) {
        @unlink($tmp);
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Cannot open the temporary archive for writing.';
        return null;
    }

    // The validated HTTP client writes the response directly to this file resource.
    $remote = open_remote_stream($url, $timeout, $max_redirects, $max_bytes, 'GET', [], null, $out);
    if ($remote === null) {
        if (is_resource($out)) @fclose($out);
        @unlink($tmp);
        return null;
    }
    if (is_resource($remote['stream'])) @fclose($remote['stream']);
    clearstatcache(true, $tmp);
    $size = @filesize($tmp);
    $content_length = response_header_value($remote['headers'], 'Content-Length');
    if (!is_int($size) || $size < 1 || $size > $max_bytes ||
        ($content_length !== null && ctype_digit((string)$content_length) && (float)$content_length !== (float)$size)) {
        @unlink($tmp);
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = $size === 0 ? 'The download returned an empty file.' : 'The .geode archive exceeded the configured size limit or the transfer was incomplete.';
        return null;
    }
    return $tmp;
}


function extract_metadata_from_geode_file($file) {
    if (!class_exists('ZipArchive')) return null;
    $zip = new ZipArchive();
    $opened = $zip->open($file, defined('ZipArchive::CHECKCONS') ? ZipArchive::CHECKCONS : 0);
    if ($opened !== true) return null;
    if ($zip->numFiles < 1 || $zip->numFiles > 20000) { $zip->close(); return null; }

    $result = ['modjson' => null, 'about' => null, 'changelog' => null, 'modjson_error' => null];
    $found = ['mod.json' => null, 'about' => null, 'readme' => null, 'changelog' => null];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (!is_string($name)) continue;
        $base = strtolower(basename(str_replace('\\', '/', $name)));
        if ($base === 'mod.json' && $found['mod.json'] === null) $found['mod.json'] = $i;
        elseif (in_array($base, ['about.md', 'about', 'about.txt'], true) && $found['about'] === null) $found['about'] = $i;
        elseif (in_array($base, ['readme.md', 'readme', 'readme.txt'], true) && $found['readme'] === null) $found['readme'] = $i;
        elseif (in_array($base, ['changelog.md', 'changelog', 'change.log', 'changes.md'], true) && $found['changelog'] === null) $found['changelog'] = $i;
    }

    if ($found['mod.json'] !== null) {
        $stat = $zip->statIndex($found['mod.json']);
        if (is_array($stat) && (int)($stat['size'] ?? 0) <= 1024 * 1024) {
            $raw = $zip->getFromIndex($found['mod.json']);
            if ($raw !== false) {
                $raw = preg_replace('/^\\xEF\\xBB\\xBF/', '', $raw);
                $decoded = json_decode($raw, true, 64, JSON_BIGINT_AS_STRING);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) $result['modjson'] = $decoded;
                else $result['modjson_error'] = json_last_error_msg();
            }
        } else {
            $result['modjson_error'] = 'mod.json exceeds the 1 MiB limit';
        }
    }

    $read_entry = function ($index) use ($zip) {
        if ($index === null) return null;
        $stat = $zip->statIndex($index);
        if (!is_array($stat) || (int)($stat['size'] ?? 0) > 2 * 1024 * 1024) return null;
        $raw = $zip->getFromIndex($index);
        return $raw === false ? null : clean_utf8($raw);
    };

    $result['about'] = $read_entry($found['about']);
    if ($result['about'] === null) $result['about'] = $read_entry($found['readme']);
    $result['changelog'] = $read_entry($found['changelog']);

    $zip->close();
    return $result;
}


function extract_metadata_from_geode($download_url) {
    $tmp = fetch_remote_file_to_temp($download_url);
    if ($tmp === null) return null;
    try {
        return extract_metadata_from_geode_file($tmp);
    } finally {
        @unlink($tmp);
    }
}


function github_release_tag_from_download_url($repo, $download_url) {
    if (!is_string($download_url) || $download_url === '') return null;
    $parts = @parse_url($download_url);
    if (!is_array($parts)) return null;
    $host = strtolower((string)($parts['host'] ?? ''));
    if (!in_array($host, ['github.com', 'www.github.com'], true)) return null;

    $path = (string)($parts['path'] ?? '');
    $repo_pattern = preg_quote($repo, '#');
    if (!preg_match('#^/' . $repo_pattern . '/releases/download/([^/]+)/[^/]+$#i', $path, $match)) return null;
    $tag = rawurldecode($match[1]);
    if ($tag === '' || strlen($tag) > 128 || preg_match('/[\x00-\x20\x7f]/', $tag)) return null;
    return $tag;
}


function fetch_github_repo_metadata($repo, $preferred_ref = null) {
    $repo = normalize_github_repo($repo);
    if ($repo === null) return null;

    $refs = [];
    if (is_string($preferred_ref) && $preferred_ref !== '') $refs[] = $preferred_ref;
    $refs[] = 'HEAD';
    $refs = array_values(array_unique($refs));

    foreach ($refs as $ref) {
        $modjson = fetch_github_raw_json($repo, 'mod.json', $ref);
        if (!is_array($modjson)) continue;

        $about = fetch_github_raw_text($repo, 'about.md', $ref);
        if ($about === null || trim($about) === '') $about = fetch_github_raw_text($repo, 'README.md', $ref);
        if ($about === null || trim($about) === '') $about = fetch_github_raw_text($repo, 'readme.md', $ref);
        $changelog = fetch_github_raw_text($repo, 'changelog.md', $ref);
        if ($changelog === null || trim($changelog) === '') $changelog = fetch_github_raw_text($repo, 'CHANGELOG.md', $ref);

        return [
            'modjson' => $modjson,
            'about' => $about !== false ? $about : null,
            'changelog' => $changelog !== false ? $changelog : null,
            'modjson_error' => null,
            'source' => 'github_repository',
            'repository_ref' => $ref,
        ];
    }
    return null;
}


function fetch_github_release_sha256($repo, $download_url) {
    $repo = normalize_github_repo($repo);
    if ($repo === null || !is_string($download_url) || $download_url === '') return null;

    $api_urls = [];
    $tag = github_release_tag_from_download_url($repo, $download_url);
    if ($tag !== null) $api_urls[] = 'https://api.github.com/repos/' . $repo . '/releases/tags/' . rawurlencode($tag);
    $api_urls[] = 'https://api.github.com/repos/' . $repo . '/releases?per_page=100';

    foreach (array_unique($api_urls) as $api_url) {
        $remote = open_remote_stream($api_url, 8, 2, 4 * 1024 * 1024, 'GET', [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ]);
        if ($remote === null || $remote['status'] !== 200) {
            if ($remote !== null) fclose($remote['stream']);
            continue;
        }
        $raw = stream_get_contents($remote['stream'], 4 * 1024 * 1024 + 1);
        fclose($remote['stream']);
        if (!is_string($raw) || strlen($raw) > 4 * 1024 * 1024) continue;
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) continue;
        $releases = isset($decoded['assets']) ? [$decoded] : $decoded;

        foreach ($releases as $release) {
            foreach (($release['assets'] ?? []) as $asset) {
                if ((string)($asset['browser_download_url'] ?? '') !== $download_url) continue;
                $digest = (string)($asset['digest'] ?? '');
                if (preg_match('/^sha256:([a-f0-9]{64})$/i', $digest, $match)) return strtolower($match[1]);
            }
        }
    }
    return null;
}


function inspect_remote_geode_with_repo_fallback($download_url, $repo) {
    // One download is used for both ZIP metadata extraction and the required SHA-256.
    $inspection = inspect_remote_geode($download_url);
    if (empty($inspection['error'])) {
        $inspection['metadata_source'] = 'geode_archive';
        $inspection['metadata_warning'] = null;
        return $inspection;
    }

    $repo = normalize_github_repo($repo);
    if ($repo !== null) {
        $release_tag = github_release_tag_from_download_url($repo, $download_url);
        $repo_metadata = fetch_github_repo_metadata($repo, $release_tag);
        if (is_array($repo_metadata) && !empty($repo_metadata['modjson']) &&
            !empty($repo_metadata['modjson']['id']) && is_scalar($repo_metadata['modjson']['id'])) {
            $release_hash = fetch_github_release_sha256($repo, $download_url);
            if ($release_hash !== null) {
                return [
                    'metadata' => $repo_metadata,
                    'hash' => $release_hash,
                    'metadata_source' => 'github_repository',
                    'metadata_warning' => 'The archive could not be inspected directly. Metadata and the asset SHA-256 were recovered from GitHub.',
                    'inspection_warning' => $inspection['error'],
                ];
            }

            return [
                'error' => 'The .geode archive could not be inspected: ' . $inspection['error'] . ' The repository metadata was found, but GitHub does not provide a SHA-256 digest for this release asset. The index cannot publish a usable Geode version without the archive checksum. The .geode file must be downloadable by the site and writable to the application data directory so PHP can inspect it.',
            ];
        }
    }

    $reason = $inspection['error'];
    if ($repo !== null) $reason .= ' Also could not read a valid mod.json from the GitHub release tag or repository root.';
    return ['error' => $reason];
}


function inspect_remote_geode($download_url) {
    if (!class_exists('ZipArchive')) return ['error' => 'PHP ZipArchive extension is not installed'];
    $tmp = fetch_remote_file_to_temp($download_url);
    if ($tmp === null) {
        $reason = $GLOBALS['OGI_REMOTE_FETCH_ERROR'] ?? 'The remote archive could not be downloaded.';
        return ['error' => 'Could not download the .geode file: ' . $reason];
    }

    try {
        $hash = @hash_file('sha256', $tmp);
        if ($hash === false) return ['error' => 'Could not calculate SHA-256 for the .geode file'];
        $metadata = extract_metadata_from_geode_file($tmp);
        if ($metadata === null) return ['error' => 'The download is not a readable .geode ZIP archive'];
        if (empty($metadata['modjson']) || !is_array($metadata['modjson'])) {
            $detail = !empty($metadata['modjson_error']) ? ': ' . $metadata['modjson_error'] : '';
            return ['error' => 'mod.json was not found or is invalid inside the .geode archive' . $detail];
        }
        return ['metadata' => $metadata, 'hash' => $hash];
    } finally {
        @unlink($tmp);
    }
}
