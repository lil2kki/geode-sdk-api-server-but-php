<?php

/**
 * Open Geode Index
 * Module: Storage/Datasets
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function ogi_data_is_list_array($value) {
    if (!is_array($value)) return false;
    if ($value === []) return true;
    return array_keys($value) === range(0, count($value) - 1);
}


function ogi_data_normalize_for_api($value) {
    if ($value instanceof stdClass) {
        $out = [];
        foreach (get_object_vars($value) as $key => $item) $out[$key] = ogi_data_normalize_for_api($item);
        return $out;
    }
    if (is_array($value)) {
        foreach ($value as $key => $item) $value[$key] = ogi_data_normalize_for_api($item);
    }
    return $value;
}


function ogi_data_prepare_for_php($value) {
    if ($value instanceof stdClass) {
        $out = new stdClass();
        foreach (get_object_vars($value) as $key => $item) $out->{$key} = ogi_data_prepare_for_php($item);
        return $out;
    }
    if (is_array($value)) {
        $out = [];
        foreach ($value as $key => $item) $out[$key] = ogi_data_prepare_for_php($item);
        return ogi_data_is_list_array($out) ? $out : (object)$out;
    }
    return $value;
}


function ogi_data_php_code($value) {
    return "<?php\n/* OGI PHP DATASET v1 */\nif (!defined('OGI_DATA_ACCESS')) { http_response_code(404); exit; }\nreturn " . var_export($value, true) . ";\n";
}


function ogi_data_json_flags() {
    return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
}


function ogi_data_load_php($path) {
    if (!is_string($path) || !is_file($path) || is_link($path)) throw new RuntimeException('Dataset file is missing or is not a regular file');
    $head = @file_get_contents($path, false, null, 0, 256);
    if (!is_string($head) || strpos($head, '/* OGI PHP DATASET v1 */') === false) throw new RuntimeException('Unrecognized PHP dataset format');
    if (!defined('OGI_DATA_ACCESS')) throw new RuntimeException('PHP dataset access is not enabled');
    return (static function ($datasetPath) { return require $datasetPath; })($path);
}


function db_read_unlocked($path) {
    if (!is_file($path) || is_link($path)) return null;
    return ogi_data_normalize_for_api(ogi_data_load_php($path));
}


function db_read($file) {
    if (!is_string($file) || !preg_match('/^[a-zA-Z0-9_.-]+\\.php$/', $file)) return null;
    $path = DATA_DIR . '/' . $file;
    if (!is_file($path) || is_link($path)) {
        $GLOBALS['OGI_DB_READ_VERSIONS'][$file] = '__MISSING__';
        return null;
    }
    $lockPath = $path . '.lock';
    if (is_link($lockPath)) return null;
    $lock = @fopen($lockPath, 'c');
    if ($lock === false) return null;
    @chmod($path . '.lock', 0600);
    if (!@flock($lock, LOCK_SH)) { fclose($lock); return null; }
    try {
        clearstatcache(true, $path);
        $rawVersion = @hash_file('sha256', $path);
        $value = db_read_unlocked($path);
        if (is_string($rawVersion)) $GLOBALS['OGI_DB_READ_VERSIONS'][$file] = $rawVersion;
    } catch (Throwable $e) {
        error_log('[OGI] Could not load PHP dataset ' . $file . ': ' . $e->getMessage());
        $value = null;
    }
    @flock($lock, LOCK_UN);
    fclose($lock);
    return $value;
}


function db_update($file, $callback, $default = [], $expectedVersion = null) {
    if (!is_string($file) || !preg_match('/^[a-zA-Z0-9_.-]+\\.php$/', $file) || !is_callable($callback) || !is_dir(DATA_DIR)) return false;
    $path = DATA_DIR . '/' . $file;
    if (is_link($path)) return false;
    $lockPath = $path . '.lock';
    if (is_link($lockPath)) return false;
    $lock = @fopen($lockPath, 'c');
    if ($lock === false) return false;
    @chmod($lockPath, 0600);
    if (!@flock($lock, LOCK_EX)) { fclose($lock); return false; }
    $ok = false;
    try {
        clearstatcache(true, $path);
        $exists = is_file($path);
        if ($expectedVersion === '__MISSING__' && $exists) throw new RuntimeException('Dataset changed during update; reload and retry');
        if (is_string($expectedVersion) && $expectedVersion !== '__MISSING__') {
            $actualVersion = $exists ? @hash_file('sha256', $path) : false;
            if (!is_string($actualVersion) || !hash_equals($expectedVersion, $actualVersion)) throw new RuntimeException('Dataset changed during update; reload and retry');
        }
        if ($exists) {
            $current = db_read_unlocked($path);
            if ($current === null) throw new RuntimeException('Current dataset could not be read');
        } else $current = $default;
        $next = call_user_func($callback, $current);
        $prepared = ogi_data_prepare_for_php($next);
        $code = ogi_data_php_code($prepared);
        $tmp = ogi_create_local_temp_file(DATA_DIR, '.ogi-dataset-');
        if ($tmp === false) throw new RuntimeException('Cannot create temporary dataset');
        if (@file_put_contents($tmp, $code, LOCK_EX) !== strlen($code)) { @unlink($tmp); throw new RuntimeException('Cannot write temporary dataset'); }
        @chmod($tmp, 0600);
        $tempValue = ogi_data_normalize_for_api(ogi_data_load_php($tmp));
        $expectedValue = json_encode($next, ogi_data_json_flags());
        $tempJson = json_encode($tempValue, ogi_data_json_flags());
        if ($expectedValue === false || $tempJson === false || !hash_equals($expectedValue, $tempJson)) { @unlink($tmp); throw new RuntimeException('Temporary PHP dataset failed verification'); }
        if (!@rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException('Cannot atomically replace dataset'); }
        @chmod($path, 0600);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
        $verify = db_read_unlocked($path);
        if ($verify === null && $next !== null) throw new RuntimeException('Written dataset failed verification');
        $ok = true;
    } catch (Throwable $e) {
        error_log('[OGI] Dataset transaction failed for ' . $file . ': ' . $e->getMessage());
    }
    @flock($lock, LOCK_UN);
    fclose($lock);
    return $ok;
}


function db_write($file, $data) {
    if (!array_key_exists($file, $GLOBALS['OGI_DB_READ_VERSIONS'] ?? [])) return false;
    $expected = $GLOBALS['OGI_DB_READ_VERSIONS'][$file];
    $ok = db_update($file, function () use ($data) { return $data; }, [], $expected);
    if ($ok) {
        $path = DATA_DIR . '/' . $file;
        $version = @hash_file('sha256', $path);
        if (is_string($version)) $GLOBALS['OGI_DB_READ_VERSIONS'][$file] = $version;
    }
    return $ok;
}


function ogi_data_write_php_file($path, $data, $tempPrefix = '.ogi-dataset-') {
    $directory = dirname($path);
    if (!is_dir($directory) || !is_writable($directory) || is_link($path)) return false;
    $lockPath = $path . '.lock';
    if (is_link($lockPath)) return false;
    $lock = @fopen($lockPath, 'c');
    if ($lock === false) return false;
    @chmod($lockPath, 0600);
    if (!@flock($lock, LOCK_EX)) { fclose($lock); return false; }
    $ok = false;
    try {
        $code = ogi_data_php_code(ogi_data_prepare_for_php($data));
        $temp = ogi_create_local_temp_file($directory, $tempPrefix);
        if ($temp === false) throw new RuntimeException('Cannot create temporary PHP dataset');
        if (@file_put_contents($temp, $code, LOCK_EX) !== strlen($code)) { @unlink($temp); throw new RuntimeException('Cannot write temporary PHP dataset'); }
        @chmod($temp, 0600);
        $tempSaved = ogi_data_normalize_for_api(ogi_data_load_php($temp));
        $tempExpected = json_encode($data, ogi_data_json_flags());
        $tempActual = json_encode($tempSaved, ogi_data_json_flags());
        if ($tempExpected === false || $tempActual === false || !hash_equals($tempExpected, $tempActual)) { @unlink($temp); throw new RuntimeException('Temporary PHP dataset failed verification'); }
        if (!@rename($temp, $path)) { @unlink($temp); throw new RuntimeException('Cannot atomically install PHP dataset'); }
        @chmod($path, 0600);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
        $saved = ogi_data_load_php($path);
        $expected = json_encode($data, ogi_data_json_flags());
        $actual = json_encode(ogi_data_normalize_for_api($saved), ogi_data_json_flags());
        if ($expected === false || $actual === false || !hash_equals($expected, $actual)) throw new RuntimeException('Written PHP dataset failed verification');
        $ok = true;
    } catch (Throwable $e) {
        error_log('[OGI] PHP dataset write failed for ' . basename($path) . ': ' . $e->getMessage());
    }
    @flock($lock, LOCK_UN);
    fclose($lock);
    return $ok;
}


function ogi_migrate_access_log($directory) {
    $source = rtrim($directory, DIRECTORY_SEPARATOR) . '/access.log';
    if (!is_file($source) || is_link($source)) return false;
    $handle = @fopen($source, 'rb');
    if ($handle === false) return false;
    if (!@flock($handle, LOCK_EX)) { fclose($handle); return false; }
    $rows = [];
    while (($line = fgets($handle)) !== false) {
        $line = trim($line);
        if ($line === '') continue;
        $row = json_decode($line, true, 512, JSON_BIGINT_AS_STRING);
        $rows[] = json_last_error() === JSON_ERROR_NONE && is_array($row) ? $row : ['raw' => preg_replace('/([?&](?:code|state|access_token|refresh_token|token|client_secret)=)[^&\s\"<>]*/i', '$1[redacted]', clean_utf8($line)), 'legacy_unparsed' => true];
    }
    $merged = null;
    $ok = db_update('access.php', function ($current) use ($rows, &$merged) {
        if (!is_array($current)) throw new RuntimeException('Existing access.php is not a log array');
        $counts = [];
        foreach ($current as &$entry) {
            if (is_array($entry) && isset($entry['uri'])) $entry['uri'] = parse_url((string)$entry['uri'], PHP_URL_PATH) ?: '/';
        }
        unset($entry);
        foreach ($current as $entry) {
            $encoded = json_encode($entry, ogi_data_json_flags());
            if ($encoded !== false) { $key = hash('sha256', $encoded); $counts[$key] = ($counts[$key] ?? 0) + 1; }
        }
        foreach ($rows as &$entry) {
            if (is_array($entry) && isset($entry['uri'])) $entry['uri'] = parse_url((string)$entry['uri'], PHP_URL_PATH) ?: '/';
        }
        unset($entry);
        foreach ($rows as $entry) {
            $encoded = json_encode($entry, ogi_data_json_flags());
            $key = $encoded === false ? null : hash('sha256', $encoded);
            if ($key !== null && !empty($counts[$key])) { $counts[$key]--; continue; }
            $current[] = $entry;
        }
        $merged = $current;
        return $current;
    }, []);
    if ($ok && is_array($merged)) {
        $saved = db_read('access.php');
        $expected = json_encode($merged, ogi_data_json_flags());
        $actual = json_encode($saved, ogi_data_json_flags());
        $ok = $expected !== false && $actual !== false && hash_equals($expected, $actual);
    } else $ok = false;
    if ($ok) {
        if (!@unlink($source)) error_log('[OGI] access.php was verified but access.log could not be removed.');
        else @chmod(DATA_DIR . '/access.php', 0600);
    } else error_log('[OGI] access.log migration failed; original log was preserved.');
    @flock($handle, LOCK_UN);
    fclose($handle);
    return $ok;
}
