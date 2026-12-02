<?php
/*
 * PHP Data Manager — PHP dataset editor
 * PHP 7.4+ recommended.
 */

define('DATA_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'data');
if (!defined('OGI_DATA_ACCESS')) define('OGI_DATA_ACCESS', true);

// Basic Auth is checked on every request. Failed attempts are throttled by IP.
$users = [
    'asd'  => 'h',
];

function jsondb_response($payload, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function phpdb_json_flags() {
    return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
}

function phpdb_dataset_code($data) {
    return "<?php\n/* OGI PHP DATASET v1 */\nif (!defined('OGI_DATA_ACCESS')) { http_response_code(404); exit; }\nreturn " . var_export($data, true) . ";\n";
}

function phpdb_normalize($value) {
    if ($value instanceof stdClass) {
        $out = [];
        foreach (get_object_vars($value) as $key => $item) $out[$key] = phpdb_normalize($item);
        return $out;
    }
    if (is_array($value)) foreach ($value as $key => $item) $value[$key] = phpdb_normalize($item);
    return $value;
}

function phpdb_load_dataset($path) {
    if (!is_file($path) || is_link($path)) throw new Exception('Dataset file not found or is not a regular file');
    $head = @file_get_contents($path, false, null, 0, 256);
    if (!is_string($head) || strpos($head, '/* OGI PHP DATASET v1 */') === false) throw new Exception('Unrecognized PHP dataset format');
    if (!defined('OGI_DATA_ACCESS')) throw new Exception('PHP dataset access is not enabled');
    return (static function ($datasetPath) { return require $datasetPath; })($path);
}

function phpdb_write_dataset_unlocked($path, $data) {
    $directory = dirname($path);
    if (!is_dir($directory) || !is_writable($directory) || is_link($path)) return false;
    $temp = @tempnam($directory, '.phpdb-');
    if ($temp === false) return false;
    $code = phpdb_dataset_code($data);
    if (@file_put_contents($temp, $code, LOCK_EX) !== strlen($code)) { @unlink($temp); return false; }
    @chmod($temp, 0600);
    try {
        $savedTemp = phpdb_normalize(phpdb_load_dataset($temp));
        $expected = json_encode(phpdb_normalize($data), phpdb_json_flags());
        $actual = json_encode($savedTemp, phpdb_json_flags());
        if ($expected === false || $actual === false || !hash_equals($expected, $actual)) { @unlink($temp); return false; }
    } catch (Throwable $e) { @unlink($temp); return false; }
    if (!@rename($temp, $path)) { @unlink($temp); return false; }
    @chmod($path, 0600);
    if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
    return true;
}

// Lockout data shares the existing ratelimit.php dataset; no new config or directory is created.
function phpdb_auth_rate($mode = 'check') {
    $path = DATA_DIR . DIRECTORY_SEPARATOR . 'ratelimit.php';
    $lockPath = $path . '.lock';
    if (is_link($lockPath)) return ['blocked' => true, 'retry' => 300];
    $lock = @fopen($lockPath, 'c');
    if ($lock === false || !@flock($lock, LOCK_EX)) { if (is_resource($lock)) fclose($lock); return ['blocked' => true, 'retry' => 60]; }
    $data = [];
    if (is_file($path)) {
        try { $data = phpdb_normalize(phpdb_load_dataset($path)); }
        catch (Throwable $e) { @flock($lock, LOCK_UN); fclose($lock); return ['blocked' => true, 'retry' => 300]; }
        if (!is_array($data)) { @flock($lock, LOCK_UN); fclose($lock); return ['blocked' => true, 'retry' => 300]; }
    }
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $key = 'dbmanager:' . hash('sha256', $ip);
    $now = time();
    $entry = isset($data[$key]) && is_array($data[$key]) ? $data[$key] : ['count' => 0, 'reset' => $now + 900];
    if ((int)($entry['reset'] ?? 0) <= $now) $entry = ['count' => 0, 'reset' => $now + 900];
    $blocked = (int)$entry['count'] >= 10;
    $retry = max(1, (int)$entry['reset'] - $now);
    if ($mode === 'success') {
        unset($data[$key]);
        if (is_file($path)) phpdb_write_dataset_unlocked($path, $data);
    } elseif ($mode === 'failure') {
        $entry['count'] = (int)$entry['count'] + 1;
        $data[$key] = $entry;
        $blocked = $entry['count'] >= 10;
        $retry = max(1, (int)$entry['reset'] - $now);
        if (!phpdb_write_dataset_unlocked($path, $data)) $blocked = true;
    }
    @flock($lock, LOCK_UN);
    fclose($lock);
    return ['blocked' => $blocked, 'retry' => $retry];
}

function phpdb_migrate_access_log($directory) {
    $source = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'access.log';
    $target = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'access.php';
    if (!is_file($source) || is_link($source)) return false;
    $handle = @fopen($source, 'rb');
    if ($handle === false) return false;
    if (!@flock($handle, LOCK_EX)) { fclose($handle); return false; }
    $rows = [];
    while (($line = fgets($handle)) !== false) {
        $line = trim($line);
        if ($line === '') continue;
        $row = json_decode($line, true, 512, JSON_BIGINT_AS_STRING);
        $rows[] = json_last_error() === JSON_ERROR_NONE && is_array($row) ? $row : ['raw' => preg_replace('/([?&](?:code|state|access_token|refresh_token|token|client_secret)=)[^&\s\"<>]*/i', '$1[redacted]', $line), 'legacy_unparsed' => true];
    }

    $targetLock = $target . '.lock';
    if (is_link($targetLock)) { @flock($handle, LOCK_UN); fclose($handle); return false; }
    $lock = @fopen($targetLock, 'c');
    if ($lock === false || !@flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        @flock($handle, LOCK_UN); fclose($handle); return false;
    }
    $ok = false;
    try {
        $current = [];
        if (is_file($target)) {
            $current = phpdb_normalize(phpdb_load_dataset($target));
            if (!is_array($current)) throw new Exception('Existing access.php is not a log array');
        } elseif (is_link($target)) throw new Exception('access.php symlink is not allowed');

        $counts = [];
        foreach ($current as &$entry) {
            if (is_array($entry) && isset($entry['uri'])) $entry['uri'] = parse_url((string)$entry['uri'], PHP_URL_PATH) ?: '/';
        }
        unset($entry);
        foreach ($current as $entry) {
            $encoded = json_encode($entry, phpdb_json_flags());
            if ($encoded !== false) { $key = hash('sha256', $encoded); $counts[$key] = ($counts[$key] ?? 0) + 1; }
        }
        foreach ($rows as &$entry) {
            if (is_array($entry) && isset($entry['uri'])) $entry['uri'] = parse_url((string)$entry['uri'], PHP_URL_PATH) ?: '/';
        }
        unset($entry);
        foreach ($rows as $entry) {
            $encoded = json_encode($entry, phpdb_json_flags());
            $key = $encoded === false ? null : hash('sha256', $encoded);
            if ($key !== null && !empty($counts[$key])) { $counts[$key]--; continue; }
            $current[] = $entry;
        }
        $ok = phpdb_write_dataset_unlocked($target, $current);
        if ($ok) {
            $saved = phpdb_normalize(phpdb_load_dataset($target));
            $expected = json_encode($current, phpdb_json_flags());
            $actual = json_encode($saved, phpdb_json_flags());
            $ok = $expected !== false && $actual !== false && hash_equals($expected, $actual);
        }
        if ($ok && !@unlink($source)) $ok = false;
    } catch (Throwable $e) {
        error_log('[PHP DB] access.log migration failed: ' . $e->getMessage());
        $ok = false;
    }
    if (!$ok) error_log('[PHP DB] access.log was preserved because access.php migration was not verified.');
    @flock($lock, LOCK_UN); fclose($lock);
    @flock($handle, LOCK_UN); fclose($handle);
    return $ok;
}

if (!is_dir(DATA_DIR) || !is_readable(DATA_DIR) || !is_writable(DATA_DIR)) {
    http_response_code(500);
    exit('The existing data directory is not accessible.');
}
@chmod(DATA_DIR, 0700);

$authState = phpdb_auth_rate('check');
if (!empty($authState['blocked'])) {
    header('Retry-After: ' . (int)$authState['retry']);
    http_response_code(429);
    exit('Too many authentication attempts. Try again later.');
}
$authUser = $_SERVER['PHP_AUTH_USER'] ?? null;
$authPass = $_SERVER['PHP_AUTH_PW'] ?? null;
$authorized = is_string($authUser) && isset($users[$authUser]) && password_verify((string)$authPass, $users[$authUser]);
if (!$authorized) {
    $authState = phpdb_auth_rate('failure');
    if (!empty($authState['blocked'])) {
        header('Retry-After: ' . (int)$authState['retry']);
        http_response_code(429);
        exit('Too many authentication attempts. Try again later.');
    }
    header('WWW-Authenticate: Basic realm="PHP Data Manager"');
    header('Cache-Control: no-store');
    http_response_code(401);
    exit('Authentication required.');
}
phpdb_auth_rate('success');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

@ini_set('session.use_strict_mode', '1');
@ini_set('session.use_only_cookies', '1');
@ini_set('session.use_trans_sid', '0');
session_name('phpdb_session');
$isHttps = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
@session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();
if (empty($_SESSION['db_auth_regenerated'])) {
    if (!session_regenerate_id(true)) { http_response_code(500); exit('Could not secure the manager session.'); }
    $_SESSION['db_auth_regenerated'] = true;
}
if (empty($_SESSION['jsondb_csrf'])) $_SESSION['jsondb_csrf'] = bin2hex(random_bytes(32));

class PhpDB
{
    private $dataDir;

    public function __construct($dir)
    {
        $this->dataDir = rtrim($dir, DIRECTORY_SEPARATOR);
        if (!is_dir($this->dataDir) || !is_readable($this->dataDir) || !is_writable($this->dataDir)) {
            throw new Exception('The data directory does not exist or is not accessible: ' . $this->dataDir);
        }
        phpdb_migrate_access_log($this->dataDir);
    }

    private function resolveFile($file)
    {
        if (!is_string($file) || $file === '' || basename($file) !== $file || !preg_match('/^[a-zA-Z0-9_.-]+\.php$/i', $file)) {
            throw new Exception('Invalid PHP dataset filename');
        }

        $path = $this->dataDir . DIRECTORY_SEPARATOR . $file;
        if (is_link($path)) throw new Exception('Symbolic links are not allowed');
        if (is_file($path)) {
            $head = @file_get_contents($path, false, null, 0, 256);
            if (!is_string($head) || strpos($head, '/* OGI PHP DATASET v1 */') === false) {
                throw new Exception('This file is not an OGI PHP dataset');
            }
        }
        return $path;
    }

    public function getFiles()
    {
        $files = [];
        $items = scandir($this->dataDir);
        if ($items === false) throw new Exception('Unable to list the data directory');

        foreach ($items as $file) {
            if ($file === '.' || $file === '..' || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') continue;
            $path = $this->dataDir . DIRECTORY_SEPARATOR . $file;
            if (is_link($path) || !is_file($path) || !is_readable($path)) continue;
            $head = @file_get_contents($path, false, null, 0, 256);
            if (!is_string($head) || strpos($head, '/* OGI PHP DATASET v1 */') === false) continue;
            $path = $this->resolveFile($file);

            try {
                $data = phpdb_load_dataset($path);
                $json = json_encode($data, phpdb_json_flags());
                if ($json === false) throw new Exception('Dataset cannot be encoded as JSON');
                $decoded = json_decode($json);
                $valid = json_last_error() === JSON_ERROR_NONE;
                $kind = !$valid ? 'invalid' : (is_array($decoded) ? 'array' : (is_object($decoded) ? 'object' : 'scalar'));
                $count = $valid && (is_array($decoded) || is_object($decoded)) ? count((array)$decoded) : ($valid ? 1 : 0);
                $error = null;
            } catch (Throwable $e) {
                $valid = false;
                $kind = 'invalid';
                $count = 0;
                $error = $e->getMessage();
            }

            $files[] = [
                'name' => $file,
                'rows' => $count,
                'kind' => $kind,
                'valid' => $valid,
                'error' => $error,
                'size' => filesize($path),
                'modified' => filemtime($path)
            ];
        }

        usort($files, function ($a, $b) { return $b['modified'] <=> $a['modified']; });
        return $files;
    }

    public function readDocument($file)
    {
        $path = $this->resolveFile($file);
        if (!is_file($path) || !is_readable($path)) throw new Exception('Dataset file not found or not readable');

        $lockPath = $path . '.lock';
        if (is_link($lockPath)) throw new Exception('Dataset lock is invalid');
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) throw new Exception('Unable to open dataset lock');
        try {
            if (!flock($lock, LOCK_SH)) throw new Exception('Unable to lock dataset');
            $raw = file_get_contents($path);
            if ($raw === false) throw new Exception('Unable to read dataset file');
            $data = phpdb_load_dataset($path);
            $json = json_encode($data, phpdb_json_flags());
            if ($json === false) throw new Exception('Dataset cannot be encoded as JSON');
            $decoded = json_decode($json);
            if (json_last_error() !== JSON_ERROR_NONE) throw new Exception('Invalid dataset value: ' . json_last_error_msg());

            $kind = is_array($decoded) ? 'array' : (is_object($decoded) ? 'object' : 'scalar');
            return [
                'data' => $decoded,
                'kind' => $kind,
                'version' => hash('sha256', $raw),
                'size' => strlen($raw),
                'modified' => filemtime($path)
            ];
        } finally {
            @flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function saveDocument($file, $json, $expectedVersion)
    {
        $path = $this->resolveFile($file);
        if (!is_file($path) || !is_writable($path) || !is_writable($this->dataDir)) throw new Exception('Dataset is not writable');
        if (!is_string($json) || strlen($json) > 20 * 1024 * 1024) throw new Exception('Invalid document or document is larger than 20 MB');

        $decoded = json_decode($json);
        if (json_last_error() !== JSON_ERROR_NONE) throw new Exception('Invalid JSON: ' . json_last_error_msg());
        $code = phpdb_dataset_code($decoded);

        $lockPath = $path . '.lock';
        if (is_link($lockPath)) throw new Exception('Dataset lock is invalid');
        $lock = fopen($lockPath, 'c');
        if ($lock === false) throw new Exception('Unable to create dataset lock');

        try {
            if (!flock($lock, LOCK_EX)) throw new Exception('Unable to lock dataset');
            clearstatcache(true, $path);
            $currentRaw = file_get_contents($path);
            if ($currentRaw === false) throw new Exception('Unable to read current dataset before saving');
            $currentVersion = hash('sha256', $currentRaw);
            if (!is_string($expectedVersion) || !hash_equals($currentVersion, $expectedVersion)) {
                throw new Exception('This dataset was changed by another request. Reload it before saving to avoid overwriting newer data.');
            }

            $temp = tempnam($this->dataDir, '.phpdb-');
            if ($temp === false) throw new Exception('Unable to create temporary dataset file');
            $written = file_put_contents($temp, $code, LOCK_EX);
            if ($written !== strlen($code)) { @unlink($temp); throw new Exception('Failed to write temporary PHP dataset'); }
            @chmod($temp, 0600);
            $tempValue = phpdb_load_dataset($temp);
            $expectedJson = json_encode($decoded, phpdb_json_flags());
            $tempJson = json_encode($tempValue, phpdb_json_flags());
            if ($expectedJson === false || $tempJson === false || !hash_equals($expectedJson, $tempJson)) { @unlink($temp); throw new Exception('Temporary dataset failed verification'); }
            if (!rename($temp, $path)) { @unlink($temp); throw new Exception('Failed to atomically replace PHP dataset'); }
            @chmod($path, 0600);
            if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);

            $newRaw = file_get_contents($path);
            if ($newRaw === false) throw new Exception('Saved dataset could not be read back');
            $savedValue = phpdb_load_dataset($path);
            $savedJson = json_encode($savedValue, phpdb_json_flags());
            if ($savedJson === false || !hash_equals($expectedJson, $savedJson)) throw new Exception('Saved dataset failed verification');
            return [
                'version' => hash('sha256', $newRaw),
                'size' => strlen($newRaw),
                'modified' => filemtime($path)
            ];
        } finally {
            @flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

try {
    $db = new PhpDB(DATA_DIR);
} catch (Exception $e) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        jsondb_response(['success' => false, 'message' => $e->getMessage()], 500);
    }
    http_response_code(500);
    exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? '';
    if (!is_string($csrf) || !hash_equals($_SESSION['jsondb_csrf'], $csrf)) {
        jsondb_response(['success' => false, 'message' => 'Security token expired. Reload the page and try again.'], 403);
    }

    try {
        $action = $_POST['action'] ?? '';
        $table = $_POST['table'] ?? '';

        if ($action === 'list') {
            jsondb_response(['success' => true, 'files' => $db->getFiles()]);
        }

        if ($action === 'read') {
            $document = $db->readDocument($table);
            jsondb_response(['success' => true] + $document);
        }

        if ($action === 'save') {
            if (!isset($_POST['document'], $_POST['version'])) {
                throw new Exception('Document and version are required');
            }
            $saved = $db->saveDocument($table, $_POST['document'], $_POST['version']);
            jsondb_response(['success' => true] + $saved);
        }

        throw new Exception('Unknown action');
    } catch (Throwable $e) {
        jsondb_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

$initialFiles = $db->getFiles();
$initialTable = isset($_GET['table']) && is_string($_GET['table']) && preg_match('/^[a-zA-Z0-9_.-]+\.php$/i', $_GET['table']) ? $_GET['table'] : '';
$initialFilesJson = json_encode($initialFiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$csrfToken = htmlspecialchars($_SESSION['jsondb_csrf'], ENT_QUOTES, 'UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
?>
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>PHP Data Manager</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --app-bg: #f4f6f9;
            --panel: #fff;
            --line: #e4e8ef;
            --muted: #748094;
            --ink: #202938;
            --sidebar-width: 278px;
        }
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body { background: var(--app-bg); color: var(--ink); font-size: .9rem; }
        button, input, select, textarea { font: inherit; }
        .app-shell { display: flex; height: 100dvh; min-height: 500px; overflow: hidden; }
        .sidebar { width: var(--sidebar-width); flex: 0 0 var(--sidebar-width); background: #fff; border-right: 1px solid var(--line); display: flex; flex-direction: column; min-height: 0; z-index: 1030; }
        .brand { height: 64px; display: flex; align-items: center; gap: .7rem; padding: 0 1.15rem; border-bottom: 1px solid var(--line); font-weight: 750; letter-spacing: -.02em; }
        .brand-mark { display: grid; place-items: center; width: 32px; height: 32px; color: #fff; background: #253247; border-radius: 8px; font-size: 1rem; }
        .sidebar-tools { padding: 1rem 1rem .65rem; }
        .sidebar-list { overflow-y: auto; padding: .25rem .7rem 1rem; }
        .file-item { width: 100%; border: 1px solid transparent; background: transparent; border-radius: 8px; padding: .7rem .75rem; display: flex; gap: .65rem; text-align: left; align-items: flex-start; color: #344054; margin-bottom: .2rem; }
        .file-item:hover { background: #f5f7fa; }
        .file-item.active { background: #eef2f8; border-color: #dce3ed; color: #172235; }
        .file-item-icon { color: #8793a5; padding-top: .1rem; }
        .file-item.active .file-item-icon { color: #334965; }
        .file-item-name { min-width: 0; flex: 1; font-weight: 650; overflow-wrap: anywhere; }
        .file-item-meta { display: block; color: var(--muted); font-size: .73rem; margin-top: .18rem; font-weight: 400; }
        .sidebar-footer { margin-top: auto; padding: .8rem 1rem; border-top: 1px solid var(--line); color: var(--muted); font-size: .75rem; }
        .main { min-width: 0; flex: 1; display: flex; flex-direction: column; overflow: hidden; }
        .topbar { min-height: 64px; padding: .75rem 1.25rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; background: #fff; border-bottom: 1px solid var(--line); }
        .topbar-left { min-width: 0; display: flex; align-items: center; gap: .8rem; }
        .topbar-title { margin: 0; font-size: 1rem; font-weight: 750; overflow-wrap: anywhere; }
        .topbar-subtitle { font-size: .75rem; color: var(--muted); margin-top: .1rem; }
        .topbar-actions { display: flex; gap: .45rem; align-items: center; }
        .content { flex: 1; min-height: 0; display: flex; flex-direction: column; padding: 1rem 1.25rem 1.1rem; gap: .85rem; overflow: hidden; }
        .welcome { flex: 1; display: grid; place-items: center; color: var(--muted); text-align: center; }
        .welcome-icon { font-size: 2.6rem; color: #aab4c2; margin-bottom: .7rem; }
        .panel { background: var(--panel); border: 1px solid var(--line); border-radius: 10px; }
        .toolbar { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; padding: .75rem; }
        .toolbar .search-wrap { flex: 1 1 220px; max-width: 390px; position: relative; }
        .toolbar .search-wrap .bi { position: absolute; left: .7rem; top: 50%; transform: translateY(-50%); color: #8994a4; }
        .toolbar .search-wrap input { padding-left: 2rem; }
        .toolbar-spacer { flex: 1 1 auto; }
        .table-panel { flex: 1; min-height: 0; display: flex; flex-direction: column; overflow: hidden; }
        .table-scroll { overflow: auto; flex: 1; min-height: 0; }
        .data-table { margin: 0; font-size: .84rem; white-space: nowrap; }
        .data-table thead th { position: sticky; top: 0; z-index: 3; background: #f7f8fa; color: #566174; font-size: .74rem; text-transform: uppercase; letter-spacing: .035em; font-weight: 750; border-bottom: 1px solid var(--line); padding: .72rem .8rem; }
        .data-table td { padding: .48rem .65rem; vertical-align: middle; border-color: #edf0f4; max-width: 360px; }
        .data-table tbody tr:hover td { background: #fafbfd; }
        .data-table tbody tr.selected td { background: #f0f5ff; }
        .data-table .check-col { width: 38px; text-align: center; }
        .data-table .row-col { width: 54px; color: #909aaa; text-align: center; }
        .data-table .actions-col { width: 86px; }
        .data-table .key-col { min-width: 190px; font-weight: 650; }
        .sortable { cursor: pointer; user-select: none; }
        .sortable:hover { color: #1d3557 !important; }
        .cell-content { display: inline-flex; align-items: center; gap: .35rem; max-width: 100%; }
        .cell-value { display: inline-block; max-width: 300px; overflow: hidden; text-overflow: ellipsis; vertical-align: middle; }
        .cell-edit { color: inherit; text-decoration: none; border: 0; padding: .15rem .2rem; border-radius: 4px; background: transparent; text-align: left; max-width: 100%; }
        .cell-edit:hover { background: #edf2f8; color: #18395e; }
        .cell-copy { opacity: 0; color: #8a95a5; border: 0; padding: .1rem .2rem; background: transparent; }
        td:hover .cell-copy { opacity: 1; }
        .type-badge { font-size: .67rem; font-weight: 650; color: #7b8798; background: #f0f2f5; border-radius: 4px; padding: .12rem .3rem; margin-left: .25rem; }
        .null-value { color: #8993a1; font-style: italic; }
        .bool-value { font-size: .74rem; padding: .18rem .45rem; border-radius: 5px; }
        .inline-switch { cursor: pointer; width: 2.15em !important; height: 1.1em !important; margin: 0 !important; }
        .inline-editor { min-width: 135px; width: min(360px, 100%); font-size: .83rem !important; }
        .inline-editor.json-editor { min-width: 280px; min-height: 80px; white-space: pre; }
        .table-footer { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .6rem; padding: .65rem .8rem; border-top: 1px solid var(--line); background: #fff; color: var(--muted); font-size: .78rem; }
        .pagination { margin: 0; }
        .pagination .page-link { font-size: .78rem; padding: .25rem .55rem; }
        .json-pane { flex: 1; min-height: 0; display: flex; flex-direction: column; gap: .6rem; }
        .json-pane textarea { flex: 1; min-height: 250px; font: .82rem/1.55 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; resize: none; }
        .empty-table { padding: 3rem 1rem !important; text-align: center; color: var(--muted); }
        .alert-stack { position: fixed; right: 1rem; top: 1rem; z-index: 2000; width: min(390px, calc(100vw - 2rem)); }
        .modal .form-text { color: var(--muted); }
        .modal textarea.json-input { min-height: 160px; font: .82rem/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .key-input { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .busy { opacity: .65; pointer-events: none; }
        .mobile-menu { display: none; }
        .sidebar-backdrop { display: none; }
        .hidden { display: none !important; }
        @media (max-width: 850px) {
            .sidebar { position: fixed; inset: 0 auto 0 0; transform: translateX(-102%); transition: transform .2s ease; box-shadow: 12px 0 30px rgba(20,30,45,.12); }
            .sidebar.open { transform: translateX(0); }
            .sidebar-backdrop.show { display: block; position: fixed; inset: 0; background: rgba(16,24,40,.35); z-index: 1020; }
            .mobile-menu { display: inline-flex; }
            .content { padding: .75rem; }
            .topbar { padding: .65rem .8rem; }
        }
        @media (max-width: 560px) {
            .topbar-actions .desktop-action { display: none; }
            .toolbar { padding: .55rem; }
            .toolbar .search-wrap { flex-basis: 100%; max-width: none; }
            .data-table td { max-width: 220px; }
        }
    </style>
</head>
<body>
<div class="alert-stack" id="alertStack" aria-live="polite"></div>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="brand"><span class="brand-mark"><i class="bi bi-database"></i></span><span>PHP Data Manager</span></div>
        <div class="sidebar-tools">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input type="search" class="form-control" id="fileSearch" placeholder="Filter files..." autocomplete="off">
                <button class="btn btn-outline-secondary" id="reloadFilesBtn" type="button" title="Reload file list"><i class="bi bi-arrow-clockwise"></i></button>
            </div>
        </div>
        <div class="sidebar-list" id="tablesList"></div>
        <div class="sidebar-footer"><i class="bi bi-shield-lock me-1"></i> Restricted database access</div>
    </aside>

    <main class="main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="btn btn-sm btn-outline-secondary mobile-menu" id="menuBtn" type="button" aria-label="Open menu"><i class="bi bi-list fs-6"></i></button>
                <div class="min-w-0">
                    <h1 class="topbar-title" id="pageTitle">Database files</h1>
                    <div class="topbar-subtitle" id="pageSubtitle">Select a PHP dataset to inspect and edit</div>
                </div>
            </div>
            <div class="topbar-actions">
                <button class="btn btn-sm btn-outline-secondary desktop-action" id="refreshBtn" type="button" disabled><i class="bi bi-arrow-clockwise me-1"></i>Refresh</button>
                <button class="btn btn-sm btn-outline-secondary" id="exportBtn" type="button" disabled><i class="bi bi-download me-1"></i><span class="desktop-action">Export</span></button>
                <button class="btn btn-sm btn-outline-secondary" id="rawToggleBtn" type="button" disabled><i class="bi bi-braces me-1"></i>JSON</button>
            </div>
        </header>

        <section class="content">
            <div class="welcome" id="welcomeView">
                <div><div class="welcome-icon"><i class="bi bi-database"></i></div><h5 class="text-dark fw-bold">Choose a PHP dataset</h5><p class="mb-0">Select a PHP dataset from the left panel to browse and edit its contents.</p></div>
            </div>

            <div id="workspace" class="d-none flex-column h-100 gap-3">
                <div class="panel toolbar" id="tableToolbar">
                    <div class="search-wrap"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" id="rowSearch" placeholder="Search in this file..." autocomplete="off"></div>
                    <span class="small text-secondary" id="recordCount"></span>
                    <span class="toolbar-spacer"></span>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Table actions">
                        <button class="btn btn-outline-secondary" id="copyJsonBtn" type="button" title="Copy full JSON"><i class="bi bi-clipboard"></i></button>
                        <button class="btn btn-outline-secondary" id="importBtn" type="button" title="Replace document from a JSON file"><i class="bi bi-upload"></i></button>
                        <input type="file" id="importFile" accept=".json,application/json" class="d-none">
                    </div>
                    <select class="form-select form-select-sm" id="pageSize" style="width:82px" aria-label="Rows per page">
                        <option value="25">25</option><option value="50" selected>50</option><option value="100">100</option><option value="250">250</option><option value="all">All</option>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary" id="undoBtn" type="button" disabled title="Undo last change"><i class="bi bi-arrow-counterclockwise"></i></button>
                    <button class="btn btn-sm btn-primary" id="addBtn" type="button"><i class="bi bi-plus-lg me-1"></i><span id="addBtnLabel">Add row</span></button>
                </div>

                <div class="panel table-panel" id="tablePane">
                    <div class="table-scroll">
                        <table class="table table-hover data-table" id="dataTable">
                            <thead></thead><tbody></tbody>
                        </table>
                    </div>
                    <div class="table-footer">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span id="rangeLabel">0 records</span>
                            <span id="selectionLabel" class="text-primary"></span>
                            <button class="btn btn-sm btn-outline-danger py-0 px-2 hidden" id="deleteSelectedBtn" type="button"><i class="bi bi-trash me-1"></i>Delete selected</button>
                        </div>
                        <nav aria-label="Table pagination"><ul class="pagination pagination-sm" id="pagination"></ul></nav>
                    </div>
                </div>

                <div class="json-pane d-none" id="jsonPane">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div><strong>Raw JSON</strong><div class="small text-secondary">Edit the whole document directly. The JSON structure and value types are preserved.</div></div>
                        <div class="d-flex gap-2"><button class="btn btn-sm btn-outline-secondary" id="formatJsonBtn" type="button"><i class="bi bi-magic me-1"></i>Format</button><button class="btn btn-sm btn-primary" id="saveJsonBtn" type="button"><i class="bi bi-save me-1"></i>Save dataset</button></div>
                    </div>
                    <textarea class="form-control" id="rawJsonEditor" spellcheck="false" autocapitalize="off"></textarea>
                </div>
            </div>
        </section>
    </main>
</div>

<!-- Record editor -->
<div class="modal fade" id="recordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title fs-6" id="recordModalTitle">Add row</h5><div class="small text-secondary">Enter a valid JSON value. Strings, numbers, booleans, null, arrays and objects are supported.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><textarea class="form-control json-input" id="recordJsonInput" spellcheck="false"></textarea><div class="form-text" id="recordJsonHelp">For a table of objects, enter one JSON object.</div></div>
            <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-sm btn-primary" id="saveRecordBtn" type="button"><i class="bi bi-check-lg me-1"></i>Save</button></div>
        </div>
    </div>
</div>

<!-- Object property editor -->
<div class="modal fade" id="propertyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fs-6" id="propertyModalTitle">Add property</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label fw-semibold" for="propertyKey">Key</label><input type="text" class="form-control key-input" id="propertyKey" autocomplete="off"></div>
                <div><label class="form-label fw-semibold" for="propertyValue">Value (JSON)</label><textarea class="form-control json-input" id="propertyValue" rows="6" spellcheck="false"></textarea><div class="form-text">Use <code>"text"</code> for strings, <code>true</code>/<code>false</code> for booleans, or a JSON number/object/array/null.</div></div>
            </div>
            <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal" type="button">Cancel</button><button class="btn btn-sm btn-primary" id="savePropertyBtn" type="button">Save property</button></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
    'use strict';

    const CSRF = <?= json_encode($csrfToken) ?>;
    let files = <?= $initialFilesJson ?: '[]' ?>;
    const initialTable = <?= json_encode($initialTable, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    let currentTable = null;
    let currentData = null;
    let currentKind = null;
    let currentVersion = null;
    let currentSize = 0;
    let currentModified = 0;
    let currentColumns = [];
    let page = 1;
    let pageSize = 50;
    let searchTerm = '';
    let sortState = { key: null, direction: 1 };
    let selectedRows = new Set();
    let undoStack = [];
    let editorMode = 'table';
    let recordEditIndex = null;
    let propertyEditKey = null;
    let pendingInlineEditor = null;

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const recordModal = new bootstrap.Modal($('#recordModal'));
    const propertyModal = new bootstrap.Modal($('#propertyModal'));

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    }
    function cloneJson(value) { return JSON.parse(JSON.stringify(value)); }
    function kindOf(value) { return Array.isArray(value) ? 'array' : (value !== null && typeof value === 'object' ? 'object' : 'scalar'); }
    function typeOf(value) {
        if (value === null) return 'null';
        if (Array.isArray(value)) return 'array';
        if (typeof value === 'object') return 'object';
        if (typeof value === 'number') return Number.isInteger(value) ? 'integer' : 'number';
        return typeof value;
    }
    // Some legacy JSON files store booleans as the strings "true" / "false".
    // Treat those values as switchable booleans in the table; the first toggle
    // normalizes the stored value to a real JSON boolean.
    function isBooleanLike(value) {
        return typeof value === 'boolean' || (typeof value === 'string' && /^(true|false)$/i.test(value.trim()));
    }
    function booleanValue(value) {
        return value === true || (typeof value === 'string' && value.trim().toLowerCase() === 'true');
    }
    function compactValue(value) {
        if (value === null) return 'NULL';
        if (typeof value === 'object') return JSON.stringify(value);
        return String(value);
    }
    function setOwn(obj, key, value) {
        Object.defineProperty(obj, key, { value, enumerable: true, configurable: true, writable: true });
    }
    function showAlert(message, type = 'info') {
        const item = document.createElement('div');
        item.className = `alert alert-${type} alert-dismissible fade show shadow-sm`;
        item.setAttribute('role', 'alert');
        item.innerHTML = `${escapeHtml(message)}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>`;
        $('#alertStack').appendChild(item);
        setTimeout(() => { if (item.isConnected) bootstrap.Alert.getOrCreateInstance(item).close(); }, 5000);
    }
    function setBusy(busy) {
        $('#workspace').classList.toggle('busy', busy);
    }
    async function api(action, values = {}) {
        const body = new FormData();
        body.append('action', action);
        body.append('csrf', CSRF);
        Object.entries(values).forEach(([key, value]) => body.append(key, value));

        // Use the current PHP endpoint without the URL fragment. Keeping the
        // query string supports installations mounted behind a router.
        const endpoint = window.location.pathname + window.location.search;
        let response;
        try {
            response = await fetch(endpoint, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
        } catch (error) {
            throw new Error(`Network request failed (${action}). Check the PHP endpoint, HTTPS and server connection. ${error && error.message ? error.message : ''}`.trim());
        }

        const responseText = await response.text();
        let result;
        try { result = JSON.parse(responseText); }
        catch (_) {
            const preview = responseText.replace(/\s+/g, ' ').slice(0, 180);
            throw new Error(`Server returned non-JSON output (HTTP ${response.status})${preview ? ': ' + preview : ''}`);
        }
        if (!response.ok || !result.success) throw new Error(result.message || `Request failed (${response.status})`);
        return result;
    }
    function formatBytes(bytes) {
        if (!Number.isFinite(Number(bytes))) return '—';
        const n = Number(bytes);
        if (n < 1024) return `${n} B`;
        if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
        return `${(n / 1024 / 1024).toFixed(2)} MB`;
    }
    function displayDate(timestamp) {
        return timestamp ? new Date(timestamp * 1000).toLocaleString() : '';
    }

    function renderFileList() {
        const filter = $('#fileSearch').value.trim().toLowerCase();
        const filtered = files.filter(file => file.name.toLowerCase().includes(filter));
        if (!filtered.length) {
            $('#tablesList').innerHTML = `<div class="text-center text-secondary small py-4">${files.length ? 'No matching datasets' : 'No PHP datasets found in /data'}</div>`;
            return;
        }
        $('#tablesList').innerHTML = filtered.map(file => {
            const active = file.name === currentTable ? ' active' : '';
            const icon = file.kind === 'object' ? 'bi-braces' : (file.kind === 'array' ? 'bi-table' : (file.kind === 'invalid' ? 'bi-exclamation-triangle' : 'bi-filetype-php'));
            const info = file.valid === false ? 'Invalid dataset' : `${file.rows} ${file.kind === 'object' ? 'keys' : 'records'} · ${formatBytes(file.size)}`;
            return `<button type="button" class="file-item${active}" data-file="${escapeHtml(file.name)}"><i class="bi ${icon} file-item-icon"></i><span class="file-item-name">${escapeHtml(file.name)}<small class="file-item-meta">${escapeHtml(info)}</small></span></button>`;
        }).join('');
    }

    function computeColumns() {
        if (currentKind !== 'array' || !Array.isArray(currentData)) return [];
        const keys = [];
        const seen = new Set();
        let hasPrimitive = false;
        currentData.forEach(row => {
            if (row !== null && typeof row === 'object' && !Array.isArray(row)) {
                Object.keys(row).forEach(key => { if (!seen.has(key)) { seen.add(key); keys.push(key); } });
            } else {
                hasPrimitive = true;
            }
        });
        if (hasPrimitive) keys.push('$value');
        return keys;
    }
    function getRowCell(row, key) {
        if (key === '$value') return row !== null && typeof row === 'object' && !Array.isArray(row) ? undefined : row;
        if (row !== null && typeof row === 'object' && !Array.isArray(row)) return Object.prototype.hasOwnProperty.call(row, key) ? row[key] : undefined;
        return undefined;
    }
    function visibleEntries() {
        let entries;
        if (currentKind === 'array') {
            entries = currentData.map((row, index) => ({ index, key: String(index), row }));
        } else if (currentKind === 'object') {
            entries = Object.keys(currentData).map(key => ({ index: key, key, row: currentData[key] }));
        } else {
            entries = [{ index: '$', key: '$', row: currentData }];
        }

        if (searchTerm) {
            const q = searchTerm.toLowerCase();
            entries = entries.filter(entry => {
                const haystack = currentKind === 'array'
                    ? currentColumns.map(key => compactValue(getRowCell(entry.row, key))).join(' ')
                    : `${entry.key} ${compactValue(entry.row)}`;
                return haystack.toLowerCase().includes(q);
            });
        }

        if (sortState.key !== null) {
            const key = sortState.key;
            entries.sort((a, b) => {
                let av, bv;
                if (currentKind === 'array') { av = getRowCell(a.row, key); bv = getRowCell(b.row, key); }
                else if (key === '$key') { av = a.key; bv = b.key; }
                else { av = a.row; bv = b.row; }
                if (av == null && bv == null) return 0;
                if (av == null) return -1 * sortState.direction;
                if (bv == null) return 1 * sortState.direction;
                if (typeof av === 'number' && typeof bv === 'number') return (av - bv) * sortState.direction;
                if (typeof av === 'boolean' && typeof bv === 'boolean') return (Number(av) - Number(bv)) * sortState.direction;
                return String(compactValue(av)).localeCompare(String(compactValue(bv)), undefined, { numeric: true, sensitivity: 'base' }) * sortState.direction;
            });
        }
        return entries;
    }
    function sortHeader(label, key) {
        const active = sortState.key === key;
        const icon = active ? (sortState.direction > 0 ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up';
        return `<th class="sortable" data-sort="${escapeHtml(key)}">${escapeHtml(label)} <i class="bi ${icon} ms-1 opacity-50"></i></th>`;
    }
    function valueMarkup(value, rowIndex, field, mode = 'cell') {
        const type = typeOf(value);
        if (isBooleanLike(value)) {
            const checked = booleanValue(value);
            const storedType = type === 'boolean' ? 'boolean' : 'string → boolean';
            return `<div class="form-check form-switch m-0 d-inline-flex align-items-center"><input class="form-check-input inline-switch" type="checkbox" role="switch" data-edit-index="${escapeHtml(rowIndex)}" data-edit-field="${escapeHtml(field)}" ${checked ? 'checked' : ''} aria-label="Toggle ${escapeHtml(field)}" title="${checked ? 'true' : 'false'} · ${storedType}"></div>${type !== 'boolean' ? '<span class="type-badge ms-1">boolean</span>' : ''}`;
        }
        let display = compactValue(value);
        if (type === 'string' && display === '') display = '(empty string)';
        const title = compactValue(value);
        const shown = display.length > 140 ? display.slice(0, 137) + '…' : display;
        const typeBadge = `<span class="type-badge">${escapeHtml(type)}</span>`;
        const classes = type === 'null' ? 'null-value' : (type === 'object' || type === 'array' ? 'font-monospace' : '');
        return `<span class="cell-content"><button type="button" class="cell-edit ${classes}" data-edit-index="${escapeHtml(rowIndex)}" data-edit-field="${escapeHtml(field)}" data-edit-mode="${mode}" title="${escapeHtml(title)}"><span class="cell-value">${escapeHtml(shown)}</span></button>${typeBadge}<button type="button" class="cell-copy" data-copy="${escapeHtml(title)}" title="Copy value"><i class="bi bi-clipboard"></i></button></span>`;
    }
    function renderTable() {
        if (currentData === null && currentKind !== 'scalar') return;
        currentColumns = computeColumns();
        const isArray = currentKind === 'array';
        const isObject = currentKind === 'object';
        const entries = visibleEntries();
        const total = entries.length;
        const perPage = pageSize === 'all' ? Math.max(total, 1) : Number(pageSize);
        const pages = Math.max(1, Math.ceil(total / perPage));
        page = Math.min(page, pages);
        const start = (page - 1) * perPage;
        const pageEntries = entries.slice(start, start + perPage);

        let header = '<tr><th class="check-col"><input class="form-check-input" type="checkbox" id="selectAllRows" aria-label="Select visible rows"></th><th class="row-col">#</th><th class="actions-col">Actions</th>';
        if (isArray) currentColumns.forEach(key => { header += sortHeader(key === '$value' ? 'Value' : key, key); });
        else if (isObject) header += sortHeader('Key', '$key') + sortHeader('Value', '$value');
        else header += '<th>Root value</th>';
        header += '</tr>';
        $('#dataTable thead').innerHTML = header;

        if (!total) {
            const colspan = 3 + (isArray ? currentColumns.length : (isObject ? 2 : 1));
            $('#dataTable tbody').innerHTML = `<tr><td colspan="${colspan}" class="empty-table"><i class="bi bi-inbox fs-3 d-block mb-2"></i>${searchTerm ? 'No records match your search.' : 'This dataset is empty.'}</td></tr>`;
        } else {
            $('#dataTable tbody').innerHTML = pageEntries.map((entry, offset) => {
                const key = entry.key;
                const selected = selectedRows.has(String(entry.index));
                let html = `<tr class="${selected ? 'selected' : ''}" data-row-index="${escapeHtml(entry.index)}"><td class="check-col"><input class="form-check-input row-select" type="checkbox" data-select-index="${escapeHtml(entry.index)}" ${selected ? 'checked' : ''} aria-label="Select row"></td><td class="row-col">${start + offset + 1}</td><td class="actions-col"><div class="btn-group btn-group-sm"><button class="btn btn-outline-secondary" data-row-edit="${escapeHtml(entry.index)}" title="Edit JSON"><i class="bi bi-pencil"></i></button><button class="btn btn-outline-danger" data-row-delete="${escapeHtml(entry.index)}" title="Delete"><i class="bi bi-trash"></i></button></div></td>`;
                if (isArray) {
                    currentColumns.forEach(field => {
                        const val = getRowCell(entry.row, field);
                        html += `<td>${val === undefined ? '<span class="text-secondary">—</span>' : valueMarkup(val, entry.index, field)}</td>`;
                    });
                } else if (isObject) {
                    html += `<td class="key-col"><span class="cell-content"><button type="button" class="cell-edit key-input" data-edit-index="${escapeHtml(entry.index)}" data-edit-field="$key" data-edit-mode="key">${escapeHtml(key)}</button><button type="button" class="cell-copy" data-copy="${escapeHtml(key)}" title="Copy key"><i class="bi bi-clipboard"></i></button></span></td>`;
                    html += `<td>${valueMarkup(entry.row, entry.index, '$value')}</td>`;
                } else {
                    html += `<td>${valueMarkup(entry.row, '$', '$value')}</td>`;
                }
                html += '</tr>';
                return html;
            }).join('');
        }

        const from = total ? start + 1 : 0;
        const to = Math.min(start + perPage, total);
        $('#rangeLabel').textContent = `${from}–${to} of ${total} ${currentKind === 'object' ? 'properties' : 'records'}`;
        $('#recordCount').textContent = `${currentKind === 'object' ? Object.keys(currentData).length + ' keys' : (currentKind === 'array' ? currentData.length + ' rows' : 'Single value')} · ${formatBytes(currentSize)}`;
        $('#selectionLabel').textContent = selectedRows.size ? `${selectedRows.size} selected` : '';
        $('#deleteSelectedBtn').classList.toggle('hidden', selectedRows.size === 0);
        $('#undoBtn').disabled = undoStack.length === 0;

        const pagination = [];
        pagination.push(`<li class="page-item ${page <= 1 ? 'disabled' : ''}"><button class="page-link" data-page="${page - 1}" aria-label="Previous">‹</button></li>`);
        const first = Math.max(1, page - 2), last = Math.min(pages, page + 2);
        for (let p = first; p <= last; p++) pagination.push(`<li class="page-item ${p === page ? 'active' : ''}"><button class="page-link" data-page="${p}">${p}</button></li>`);
        pagination.push(`<li class="page-item ${page >= pages ? 'disabled' : ''}"><button class="page-link" data-page="${page + 1}" aria-label="Next">›</button></li>`);
        $('#pagination').innerHTML = pagination.join('');
        $('#selectAllRows').checked = pageEntries.length > 0 && pageEntries.every(entry => selectedRows.has(String(entry.index)));
        $('#selectAllRows').indeterminate = pageEntries.some(entry => selectedRows.has(String(entry.index))) && !$('#selectAllRows').checked;
    }

    function setWorkspaceVisible(visible) {
        $('#welcomeView').classList.toggle('d-none', visible);
        $('#workspace').classList.toggle('d-none', !visible);
        $('#workspace').classList.toggle('d-flex', visible);
        ['refreshBtn', 'exportBtn', 'rawToggleBtn'].forEach(id => { $('#' + id).disabled = !visible; });
    }
    function updateHeader() {
        $('#pageTitle').textContent = currentTable || 'Database files';
        const kindText = currentKind === 'array' ? 'Array / records' : (currentKind === 'object' ? 'Object / key-value' : 'Scalar JSON value');
        $('#pageSubtitle').textContent = currentTable ? `${kindText} · ${formatBytes(currentSize)} · Modified ${displayDate(currentModified)}` : 'Select a PHP dataset to inspect and edit';
        $('#addBtnLabel').textContent = currentKind === 'object' ? 'Add property' : (currentKind === 'scalar' ? 'Edit value' : 'Add row');
        $('#addBtn').disabled = currentKind === 'scalar';
    }
    function setEditorMode(mode) {
        editorMode = mode;
        const raw = mode === 'json';
        $('#tablePane').classList.toggle('d-none', raw);
        $('#tableToolbar').classList.toggle('d-none', raw);
        $('#jsonPane').classList.toggle('d-none', !raw);
        $('#rawToggleBtn').innerHTML = raw ? '<i class="bi bi-table me-1"></i>Table' : '<i class="bi bi-braces me-1"></i>JSON';
        if (raw) $('#rawJsonEditor').value = JSON.stringify(currentData, null, 2);
    }

    async function loadTables() {
        try {
            const result = await api('list');
            files = result.files || [];
            renderFileList();
        } catch (error) { showAlert(error.message, 'danger'); }
    }
    async function openTable(name) {
        try {
            setBusy(true);
            const result = await api('read', { table: name });
            currentTable = name;
            currentData = result.data;
            currentKind = result.kind || kindOf(result.data);
            currentVersion = result.version;
            currentSize = result.size || 0;
            currentModified = result.modified || 0;
            currentColumns = [];
            page = 1;
            searchTerm = '';
            sortState = { key: null, direction: 1 };
            selectedRows.clear();
            undoStack = [];
            $('#rowSearch').value = '';
            setWorkspaceVisible(true);
            updateHeader();
            renderTable();
            setEditorMode('table');
            renderFileList();
            closeSidebar();
        } catch (error) {
            showAlert(error.message, 'danger');
        } finally { setBusy(false); }
    }

    async function persistDocument(nextData, options = {}) {
        const previous = cloneJson(currentData);
        const previousVersion = currentVersion;
        try {
            setBusy(true);
            const result = await api('save', {
                table: currentTable,
                document: JSON.stringify(nextData),
                version: currentVersion
            });
            if (options.pushUndo !== false) {
                undoStack.push(previous);
                if (undoStack.length > 30) undoStack.shift();
            }
            currentData = nextData;
            currentKind = kindOf(nextData);
            currentVersion = result.version;
            currentSize = result.size || currentSize;
            currentModified = result.modified || Math.floor(Date.now() / 1000);
            currentColumns = computeColumns();
            selectedRows.clear();
            updateHeader();
            if (editorMode === 'json') $('#rawJsonEditor').value = JSON.stringify(currentData, null, 2);
            renderTable();
            // Update sidebar metadata locally. A second network request here
            // could fail after the save already succeeded, misleading users
            // into thinking the cell change was rejected.
            const fileInfo = files.find(file => file.name === currentTable);
            if (fileInfo) {
                fileInfo.size = currentSize;
                fileInfo.modified = currentModified;
                fileInfo.rows = currentKind === 'array' ? currentData.length : (currentKind === 'object' ? Object.keys(currentData).length : 1);
                fileInfo.kind = currentKind;
            }
            renderFileList();
            return true;
        } catch (error) {
            currentData = previous;
            currentVersion = previousVersion;
            renderTable();
            showAlert(error.message, 'danger');
            if (error.message.includes('changed by another request')) {
                showAlert('Your local changes were not saved. Use Refresh to load the latest version.', 'warning');
            }
            return false;
        } finally { setBusy(false); }
    }

    function parseEditorValue(text, previousValue) {
        const type = typeOf(previousValue);
        if (type === 'object' || type === 'array') {
            try { return JSON.parse(text); }
            catch (error) { throw new Error('Invalid JSON value: ' + error.message); }
        }
        if (type === 'integer' || type === 'number') {
            if (text.trim() === '') throw new Error('A number cannot be empty');
            const value = Number(text);
            if (!Number.isFinite(value)) throw new Error('Enter a valid finite number');
            return value;
        }
        if (type === 'boolean') return text === 'true';
        if (type === 'null') {
            if (text.trim() === 'null') return null;
            try { return JSON.parse(text); } catch (_) { return text; }
        }
        return text;
    }

    function getValueAt(index, field) {
        if (currentKind === 'array') {
            const row = currentData[index];
            if (field === '$value') return row;
            return row && typeof row === 'object' ? row[field] : undefined;
        }
        if (currentKind === 'object') return field === '$key' ? index : currentData[index];
        return currentData;
    }
    async function updateCell(index, field, value) {
        const next = cloneJson(currentData);
        if (currentKind === 'array') {
            if (field === '$value') next[index] = value;
            else {
                if (!next[index] || typeof next[index] !== 'object' || Array.isArray(next[index])) return false;
                setOwn(next[index], field, value);
            }
        } else if (currentKind === 'object') {
            if (field === '$key') {
                const newKey = String(value);
                if (!newKey.trim()) { showAlert('Key cannot be empty', 'warning'); return false; }
                if (newKey !== index && Object.prototype.hasOwnProperty.call(next, newKey)) { showAlert('That key already exists', 'warning'); return false; }
                const rebuilt = {};
                Object.keys(next).forEach(key => setOwn(rebuilt, key === index ? newKey : key, next[key]));
                return persistDocument(rebuilt);
            }
            setOwn(next, index, value);
        } else {
            return persistDocument(value);
        }
        return persistDocument(next);
    }

    function beginInlineEdit(button) {
        if (pendingInlineEditor) return;
        const index = button.dataset.editIndex;
        const field = button.dataset.editField;
        const mode = button.dataset.editMode || 'cell';
        const oldValue = getValueAt(index, field);
        if (mode === 'key') {
            const input = document.createElement('input');
            input.type = 'text'; input.className = 'form-control form-control-sm inline-editor key-input'; input.value = String(index);
            replaceWithEditor(button, input, async value => updateCell(index, '$key', value), () => {});
            return;
        }
        if (typeof oldValue === 'boolean') return;
        const isJson = oldValue !== null && typeof oldValue === 'object';
        const editor = document.createElement(isJson ? 'textarea' : 'input');
        editor.className = 'form-control form-control-sm inline-editor' + (isJson ? ' json-editor' : '');
        if (isJson) editor.value = JSON.stringify(oldValue, null, 2);
        else {
            editor.type = 'text';
            editor.value = oldValue === null ? 'null' : String(oldValue ?? '');
        }
        replaceWithEditor(button, editor, async text => {
            let value;
            try { value = parseEditorValue(text, oldValue); }
            catch (error) { showAlert(error.message, 'danger'); return false; }
            return updateCell(index, field, value);
        }, () => {});
    }
    function replaceWithEditor(button, input, commit, cancel) {
        const cell = button.closest('td');
        const original = button;
        pendingInlineEditor = input;
        original.replaceWith(input);
        input.focus();
        if (input.select) input.select();
        let finished = false;
        const finish = async shouldSave => {
            if (finished) return;
            finished = true;
            const value = input.value;
            if (shouldSave) {
                const ok = await commit(value);
                if (ok === false) { pendingInlineEditor = null; renderTable(); return; }
            } else cancel();
            pendingInlineEditor = null;
            renderTable();
        };
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.preventDefault(); finish(false); }
            if (event.key === 'Enter' && (input.tagName !== 'TEXTAREA' || event.ctrlKey || event.metaKey)) { event.preventDefault(); finish(true); }
        });
        input.addEventListener('blur', () => setTimeout(() => finish(true), 80));
    }

    function addRow() {
        if (currentKind === 'object') { openPropertyEditor(null); return; }
        if (currentKind === 'scalar') return;
        recordEditIndex = null;
        const template = {};
        currentColumns.filter(key => key !== '$value').forEach(key => {
            const sample = currentData.find(row => row && typeof row === 'object' && !Array.isArray(row) && Object.prototype.hasOwnProperty.call(row, key));
            template[key] = sample ? sample[key] : null;
        });
        const defaultValue = currentColumns.length && currentColumns[0] !== '$value' ? template : {};
        $('#recordModalTitle').textContent = 'Add row';
        $('#recordJsonInput').value = JSON.stringify(defaultValue, null, 2);
        $('#recordJsonHelp').textContent = 'For a table of objects, enter one JSON object. Any valid JSON value is accepted.';
        recordModal.show();
    }
    function editRow(index) {
        if (currentKind === 'object') { openPropertyEditor(String(index)); return; }
        recordEditIndex = index;
        $('#recordModalTitle').textContent = 'Edit row JSON';
        $('#recordJsonInput').value = JSON.stringify(currentData[index], null, 2);
        $('#recordJsonHelp').textContent = `Editing array index ${index}. The value can be any valid JSON type.`;
        recordModal.show();
    }
    async function saveRecord() {
        let value;
        try { value = JSON.parse($('#recordJsonInput').value); }
        catch (error) { showAlert('Invalid JSON: ' + error.message, 'danger'); return; }
        const next = cloneJson(currentData);
        if (recordEditIndex === null) next.push(value);
        else next[recordEditIndex] = value;
        const ok = await persistDocument(next);
        if (ok) recordModal.hide();
    }
    function openPropertyEditor(key) {
        propertyEditKey = key;
        const editing = key !== null;
        $('#propertyModalTitle').textContent = editing ? 'Edit property' : 'Add property';
        $('#propertyKey').value = editing ? key : '';
        $('#propertyKey').disabled = editing;
        $('#propertyValue').value = editing ? JSON.stringify(currentData[key], null, 2) : 'null';
        $('#savePropertyBtn').textContent = editing ? 'Save property' : 'Add property';
        propertyModal.show();
        setTimeout(() => $('#propertyKey').focus(), 150);
    }
    async function saveProperty() {
        const key = $('#propertyKey').value;
        if (!key.trim()) { showAlert('Key cannot be empty', 'warning'); return; }
        let value;
        try { value = JSON.parse($('#propertyValue').value); }
        catch (error) { showAlert('Invalid JSON value: ' + error.message, 'danger'); return; }
        const next = cloneJson(currentData);
        if (propertyEditKey === null && Object.prototype.hasOwnProperty.call(next, key)) { showAlert('That key already exists', 'warning'); return; }
        setOwn(next, key, value);
        const ok = await persistDocument(next);
        if (ok) propertyModal.hide();
    }

    async function deleteEntry(index) {
        const label = currentKind === 'object' ? `property "${index}"` : `row ${Number(index) + 1}`;
        if (!confirm(`Delete ${label}? This cannot be undone outside the Undo button.`)) return;
        const next = cloneJson(currentData);
        if (currentKind === 'array') next.splice(Number(index), 1);
        else if (currentKind === 'object') delete next[index];
        else return;
        await persistDocument(next);
    }
    async function deleteSelected() {
        if (!selectedRows.size) return;
        if (!confirm(`Delete ${selectedRows.size} selected ${currentKind === 'object' ? 'properties' : 'rows'}?`)) return;
        const next = cloneJson(currentData);
        const indexes = Array.from(selectedRows);
        if (currentKind === 'array') indexes.map(Number).sort((a,b) => b-a).forEach(index => next.splice(index, 1));
        else if (currentKind === 'object') indexes.forEach(key => { delete next[key]; });
        else return;
        await persistDocument(next);
    }
    async function undo() {
        if (!undoStack.length) return;
        const previous = undoStack.pop();
        const ok = await persistDocument(previous, { pushUndo: false });
        if (!ok) undoStack.push(previous);
        renderTable();
    }

    async function saveRawJson() {
        let next;
        try { next = JSON.parse($('#rawJsonEditor').value); }
        catch (error) { showAlert('Invalid JSON: ' + error.message, 'danger'); return; }
        if (await persistDocument(next)) showAlert('PHP dataset saved', 'success');
    }
    async function refreshCurrent() {
        if (!currentTable) return;
        if ($('#rawJsonEditor').value !== JSON.stringify(currentData, null, 2) && editorMode === 'json') {
            if (!confirm('Discard unsaved changes in the JSON editor and reload the file?')) return;
        }
        await openTable(currentTable);
        showAlert('File reloaded', 'success');
    }
    function exportJson() {
        if (!currentTable) return;
        const blob = new Blob([JSON.stringify(currentData, null, 2) + '\n'], { type: 'application/json;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a'); a.href = url; a.download = currentTable.replace(/\.php$/i, '.json'); document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
    }
    async function copyText(text) {
        try { await navigator.clipboard.writeText(text); showAlert('Copied to clipboard', 'success'); }
        catch (_) { showAlert('Clipboard access is unavailable in this browser/context', 'warning'); }
    }
    async function importJsonFile(file) {
        if (!file || !currentTable) return;
        try {
            const text = await file.text();
            const data = JSON.parse(text);
            if (!confirm('Replace the entire current document with the selected JSON file?')) return;
            await persistDocument(data);
        } catch (error) { showAlert('Unable to import JSON: ' + error.message, 'danger'); }
        finally { $('#importFile').value = ''; }
    }

    function toggleSidebar() {
        $('#sidebar').classList.toggle('open');
        $('#sidebarBackdrop').classList.toggle('show');
    }
    function closeSidebar() {
        $('#sidebar').classList.remove('open');
        $('#sidebarBackdrop').classList.remove('show');
    }

    // Event delegation keeps newly rendered rows interactive without re-binding handlers.
    $('#tablesList').addEventListener('click', event => {
        const button = event.target.closest('[data-file]');
        if (button) openTable(button.dataset.file);
    });
    $('#dataTable').addEventListener('click', event => {
        // Switches are handled by the change event below. Do not route their
        // clicks through the generic inline text editor.
        if (event.target.closest('.inline-switch')) return;
        const edit = event.target.closest('[data-edit-index]');
        if (edit) { beginInlineEdit(edit); return; }
        const rowEdit = event.target.closest('[data-row-edit]');
        if (rowEdit) { editRow(rowEdit.dataset.rowEdit); return; }
        const rowDelete = event.target.closest('[data-row-delete]');
        if (rowDelete) { deleteEntry(rowDelete.dataset.rowDelete); return; }
        const copy = event.target.closest('[data-copy]');
        if (copy) { copyText(copy.dataset.copy); return; }
        const pageButton = event.target.closest('[data-page]');
        if (pageButton && !pageButton.parentElement.classList.contains('disabled')) { page = Number(pageButton.dataset.page); renderTable(); return; }
        const sort = event.target.closest('[data-sort]');
        if (sort) {
            const key = sort.dataset.sort;
            if (sortState.key === key) sortState.direction *= -1;
            else sortState = { key, direction: 1 };
            page = 1; renderTable();
        }
    });
    $('#pagination').addEventListener('click', event => {
        const button = event.target.closest('[data-page]');
        if (!button || button.parentElement.classList.contains('disabled')) return;
        page = Number(button.dataset.page);
        renderTable();
    });

    $('#dataTable').addEventListener('change', async event => {
        const checkbox = event.target.closest('.inline-switch');
        if (checkbox) {
            const index = checkbox.dataset.editIndex;
            const field = checkbox.dataset.editField;
            const nextValue = Boolean(checkbox.checked);
            checkbox.disabled = true;
            const saved = await updateCell(index, field, nextValue);
            // persistDocument re-renders on failure; if validation rejects the
            // update before persistence, explicitly redraw from source data.
            if (saved === false && checkbox.isConnected) renderTable();
            return;
        }
        const select = event.target.closest('.row-select');
        if (select) {
            const index = String(select.dataset.selectIndex);
            if (select.checked) selectedRows.add(index); else selectedRows.delete(index);
            renderTable();
            return;
        }
        if (event.target.id === 'selectAllRows') {
            const entries = visibleEntries();
            const perPage = pageSize === 'all' ? Math.max(entries.length, 1) : Number(pageSize);
            entries.slice((page - 1) * perPage, page * perPage).forEach(entry => {
                if (event.target.checked) selectedRows.add(String(entry.index)); else selectedRows.delete(String(entry.index));
            });
            renderTable();
        }
    });

    $('#fileSearch').addEventListener('input', renderFileList);
    $('#reloadFilesBtn').addEventListener('click', loadTables);
    $('#refreshBtn').addEventListener('click', refreshCurrent);
    $('#exportBtn').addEventListener('click', exportJson);
    $('#rawToggleBtn').addEventListener('click', () => {
        if (editorMode === 'json' && $('#rawJsonEditor').value !== JSON.stringify(currentData, null, 2)) {
            if (!confirm('Discard unsaved edits in the JSON editor?')) return;
        }
        setEditorMode(editorMode === 'table' ? 'json' : 'table');
    });
    $('#rowSearch').addEventListener('input', event => { searchTerm = event.target.value.trim(); page = 1; renderTable(); });
    $('#pageSize').addEventListener('change', event => { pageSize = event.target.value; page = 1; renderTable(); });
    $('#addBtn').addEventListener('click', addRow);
    $('#saveRecordBtn').addEventListener('click', saveRecord);
    $('#savePropertyBtn').addEventListener('click', saveProperty);
    $('#deleteSelectedBtn').addEventListener('click', deleteSelected);
    $('#undoBtn').addEventListener('click', undo);
    $('#copyJsonBtn').addEventListener('click', () => copyText(JSON.stringify(currentData, null, 2)));
    $('#importBtn').addEventListener('click', () => $('#importFile').click());
    $('#importFile').addEventListener('change', event => importJsonFile(event.target.files[0]));
    $('#formatJsonBtn').addEventListener('click', () => {
        try { $('#rawJsonEditor').value = JSON.stringify(JSON.parse($('#rawJsonEditor').value), null, 2); showAlert('JSON formatted', 'success'); }
        catch (error) { showAlert('Invalid JSON: ' + error.message, 'danger'); }
    });
    $('#saveJsonBtn').addEventListener('click', saveRawJson);
    $('#menuBtn').addEventListener('click', toggleSidebar);
    $('#sidebarBackdrop').addEventListener('click', closeSidebar);

    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            if (editorMode === 'json' && currentTable) { event.preventDefault(); saveRawJson(); }
        }
        if (event.key === 'Escape') closeSidebar();
    });

    renderFileList();
    if (initialTable && files.some(file => file.name === initialTable)) openTable(initialTable);
})();
</script>
</body>
</html>
