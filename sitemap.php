<?php
declare(strict_types=1);

/**
 * Open Geode Index — dynamic XML sitemap.
 *
 * Reads the existing PHP datasets in /data without modifying them.
 * Public URLs only: static pages, published mod pages and registered profiles.
 */

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
error_reporting(E_ALL);

function ogi_sitemap_fail(string $message, int $status = 500): void {
    error_log('[OGI sitemap] ' . $message);
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
    echo $status === 404 ? 'Sitemap data unavailable' : 'Sitemap temporarily unavailable';
    exit;
}

$baseDir = __DIR__;
$configFile = $baseDir . '/_config.php';
if (is_file($configFile)) {
    ob_start();
    require_once $configFile;
    if (ob_get_level() > 0) ob_end_clean();
}

$dataDir = $baseDir . '/data';
if (!is_dir($dataDir) || is_link($dataDir)) {
    ogi_sitemap_fail('Existing data directory is unavailable');
}

if (!defined('OGI_DATA_ACCESS')) define('OGI_DATA_ACCESS', true);

/**
 * Read one existing OGI PHP dataset using the same marker and lock convention
 * as index.php. No writes, migrations, directory creation or data mutation.
 */
function ogi_sitemap_normalize($value) {
    if ($value instanceof stdClass) {
        $value = get_object_vars($value);
    }
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = ogi_sitemap_normalize($item);
        }
    }
    return $value;
}

function ogi_sitemap_read_dataset(string $name): array {
    global $dataDir;

    if (!preg_match('/^(mods|developers)\.php$/', $name)) return [];
    $path = $dataDir . '/' . $name;
    if (!is_file($path) || is_link($path)) return [];

    $head = @file_get_contents($path, false, null, 0, 256);
    if (!is_string($head) || strpos($head, '/* OGI PHP DATASET v1 */') === false) {
        throw new RuntimeException('Invalid dataset format: ' . $name);
    }

    $lockPath = $path . '.lock';
    if (is_link($lockPath)) throw new RuntimeException('Invalid dataset lock: ' . $name);
    // Never create files in the live data directory from the sitemap endpoint.
    // If the normal writer lock already exists, cooperate with it; otherwise read
    // the immutable PHP return-file directly.
    $lock = null;
    if (is_file($lockPath)) {
        if (is_link($lockPath)) throw new RuntimeException('Invalid dataset lock: ' . $name);
        $lock = @fopen($lockPath, 'r');
        if ($lock === false || !@flock($lock, LOCK_SH)) {
            if (is_resource($lock)) fclose($lock);
            throw new RuntimeException('Cannot lock dataset: ' . $name);
        }
    }

    try {
        clearstatcache(true, $path);
        $data = (static function (string $file) {
            return require $file;
        })($path);
    } finally {
        if (is_resource($lock)) {
            @flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    $data = ogi_sitemap_normalize($data);
    return is_array($data) ? $data : [];
}

function ogi_sitemap_xml(string $value): string {
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function ogi_sitemap_lastmod($value): ?string {
    if (!is_scalar($value) || trim((string)$value) === '') return null;
    $time = strtotime((string)$value);
    return $time === false ? null : gmdate('Y-m-d', $time);
}

function ogi_sitemap_add(array &$urls, string $loc, $lastmod = null, string $changefreq = 'weekly', ?float $priority = null): void {
    if (isset($urls[$loc])) return;
    $entry = ['loc' => $loc, 'lastmod' => ogi_sitemap_lastmod($lastmod), 'changefreq' => $changefreq, 'priority' => $priority];
    $urls[$loc] = $entry;
}

try {
    // Prefer the canonical configured origin. Never trust an arbitrary Host header.
    $origin = defined('SITE_URL') && is_string(SITE_URL) ? rtrim(SITE_URL, '/') : '';
    $parts = $origin !== '' ? @parse_url($origin) : false;
    if (!is_array($parts) ||
        !in_array(strtolower((string)($parts['scheme'] ?? '')), ['https', 'http'], true) ||
        empty($parts['host']) ||
        isset($parts['user']) || isset($parts['pass']) ||
        isset($parts['query']) || isset($parts['fragment']) ||
        isset($parts['path'])) {
        $host = (string)($_SERVER['SERVER_NAME'] ?? '');
        if ($host === '' || !preg_match('/^(?:[A-Za-z0-9.-]+|[0-9a-fA-F:]+)$/', trim($host, '[]'))) {
            throw new RuntimeException('SITE_URL must be configured to a valid canonical origin');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
        $origin = $scheme . '://' . $host;
    }

    $mods = ogi_sitemap_read_dataset('mods.php');
    $developers = ogi_sitemap_read_dataset('developers.php');

    $urls = [];

    // Public, indexable site pages. Authenticated/private pages are intentionally excluded.
    ogi_sitemap_add($urls, $origin . '/', null, 'daily', 1.0);
    ogi_sitemap_add($urls, $origin . '/ui', null, 'daily', 0.9);
    ogi_sitemap_add($urls, $origin . '/browse', null, 'daily', 0.9);
    ogi_sitemap_add($urls, $origin . '/submit', null, 'monthly', 0.5);
    ogi_sitemap_add($urls, $origin . '/developers', null, 'weekly', 0.8);
    ogi_sitemap_add($urls, $origin . '/install', null, 'monthly', 0.6);

    // Every mod with a valid public route.
    foreach ($mods as $mod) {
        if (!is_array($mod)) continue;
        $id = $mod['id'] ?? null;
        if (!is_string($id) || $id === '' || strlen($id) > 200 || preg_match('/[\x00-\x20\x7f]/', $id)) continue;

        // Explicit non-public flags, if present in legacy/future records, are respected.
        if (!empty($mod['private']) || !empty($mod['unlisted']) || !empty($mod['hidden']) ||
            (isset($mod['visibility']) && in_array(strtolower((string)$mod['visibility']), ['private', 'unlisted', 'hidden'], true))) {
            continue;
        }

        $lastmod = $mod['updated_at'] ?? ($mod['created_at'] ?? null);
        ogi_sitemap_add(
            $urls,
            $origin . '/ui/mod/' . rawurlencode($id),
            $lastmod,
            'weekly',
            !empty($mod['featured']) ? 0.9 : 0.7
        );
    }

    // Registered public developer/user profiles only.
    foreach ($developers as $developer) {
        if (!is_array($developer)) continue;
        $username = $developer['username'] ?? null;
        if (!is_string($username) || !preg_match('/^[A-Za-z0-9-]{1,39}$/', $username)) continue;

        if (!empty($developer['private']) || !empty($developer['unlisted']) ||
            (isset($developer['visibility']) && in_array(strtolower((string)$developer['visibility']), ['private', 'unlisted', 'hidden'], true))) {
            continue;
        }

        ogi_sitemap_add(
            $urls,
            $origin . '/ui/user/' . rawurlencode($username),
            $developer['updated_at'] ?? ($developer['created_at'] ?? null),
            'monthly',
            0.5
        );
    }

    $entries = array_values($urls);
    usort($entries, static function (array $a, array $b): int {
        return strcmp($a['loc'], $b['loc']);
    });

    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
        header('X-Robots-Tag: all');
    }

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($entries as $entry) {
        echo "  <url>\n";
        echo '    <loc>' . ogi_sitemap_xml($entry['loc']) . "</loc>\n";
        if ($entry['lastmod'] !== null) echo '    <lastmod>' . ogi_sitemap_xml($entry['lastmod']) . "</lastmod>\n";
        if ($entry['changefreq'] !== '') echo '    <changefreq>' . ogi_sitemap_xml($entry['changefreq']) . "</changefreq>\n";
        if ($entry['priority'] !== null) echo '    <priority>' . number_format($entry['priority'], 1, '.', '') . "</priority>\n";
        echo "  </url>\n";
    }
    echo "</urlset>\n";
} catch (Throwable $e) {
    ogi_sitemap_fail($e->getMessage());
}
