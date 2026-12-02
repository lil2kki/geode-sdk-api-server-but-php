<?php

/**
 * Open Geode Index
 * Module: Support/RemoteHttp
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function response_status_from_headers($headers) {
    $status = null;
    foreach ((array)$headers as $line) if (preg_match('/^HTTP\\/[0-9.]+\\s+([0-9]{3})/i', (string)$line, $m)) $status = (int)$m[1];
    return $status;
}


function response_header_value($headers, $name) {
    $value = null;
    foreach ((array)$headers as $line) if (stripos((string)$line, $name . ':') === 0) $value = trim(substr((string)$line, strlen($name) + 1));
    return $value;
}


function resolve_relative_url($base_url, $location) {
    $location = trim((string)$location);
    if ($location === '' || preg_match('/[\\r\\n\\x00]/', $location)) return null;
    $loc = @parse_url($location);
    if (!is_array($loc)) return null;
    if (!empty($loc['scheme'])) return $location;
    $base = @parse_url($base_url);
    if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) return null;
    $scheme = $base['scheme'];
    $authority = $scheme . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
    if (strpos($location, '//') === 0) return $scheme . ':' . $location;
    if (isset($loc['path']) && $loc['path'] !== '') {
        $path = $loc['path'];
        if (substr($path, 0, 1) !== '/') {
            $base_path = $base['path'] ?? '/';
            $path = rtrim(substr($base_path, 0, strrpos($base_path, '/') !== false ? strrpos($base_path, '/') + 1 : 0), '/') . '/' . $path;
        }
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') continue;
            if ($segment === '..') { array_pop($segments); continue; }
            $segments[] = $segment;
        }
        $path = '/' . implode('/', $segments);
    } else $path = $base['path'] ?? '/';
    $query = array_key_exists('query', $loc) ? '?' . $loc['query'] : ((!isset($loc['path']) || $loc['path'] === '') && isset($base['query']) ? '?' . $base['query'] : '');
    return $authority . $path . $query;
}


function remote_write_all($socket, $data) {
    $offset = 0;
    $length = strlen($data);
    while ($offset < $length) {
        $written = @fwrite($socket, substr($data, $offset));
        if (!is_int($written) || $written <= 0) return false;
        $offset += $written;
    }
    return true;
}


function remote_read_exact($socket, $length, $target, $maxBytes, &$total) {
    $remaining = (int)$length;
    while ($remaining > 0) {
        $chunk = @fread($socket, min(1024 * 1024, $remaining));
        if (!is_string($chunk) || $chunk === '') return false;
        $size = strlen($chunk);
        if ($total + $size > $maxBytes) return false;
        if (!remote_write_all($target, $chunk)) {
            $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Could not write the downloaded file. Check the site data directory permissions and available hosting disk quota.';
            return false;
        }
        $total += $size;
        $remaining -= $size;
    }
    return true;
}


function ogi_create_local_temp_file($directory, $prefix = '.ogi-tmp-') {
    if (!is_string($directory) || !is_dir($directory) || !is_writable($directory)) return false;
    $realDirectory = realpath($directory);
    if (!is_string($realDirectory) || $realDirectory === '') return false;
    $prefix = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)$prefix);
    for ($attempt = 0; $attempt < 8; $attempt++) {
        try { $suffix = bin2hex(random_bytes(12)); }
        catch (Throwable $e) { return false; }
        $path = $realDirectory . DIRECTORY_SEPARATOR . $prefix . $suffix;
        $handle = @fopen($path, 'x+b');
        if ($handle === false) continue;
        @fclose($handle);
        return $path;
    }
    return false;
}


function remote_read_body($socket, $headers, $maxBytes, $noBody = false, $target = null) {
    $ownsTarget = !is_resource($target);
    if ($ownsTarget) $target = @fopen('php://memory', 'w+b');
    elseif (!@ftruncate($target, 0) || @fseek($target, 0) !== 0) {
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Could not prepare the local download file for writing.';
        return null;
    }
    if ($target === false) {
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Could not open a temporary response stream.';
        return null;
    }

    $fail = function () use (&$target) {
        if (is_resource($target)) @fclose($target);
        $target = null;
        return null;
    };

    if ($noBody) {
        @rewind($target);
        return $target;
    }

    $total = 0;
    $transfer = strtolower((string)response_header_value($headers, 'Transfer-Encoding'));
    $length = response_header_value($headers, 'Content-Length');
    if ($length !== null && ctype_digit((string)$length) && (float)$length > $maxBytes) return $fail();

    if (strpos($transfer, 'chunked') !== false) {
        while (true) {
            $line = @fgets($socket, 8192);
            if (!is_string($line) || strlen($line) >= 8191 || !preg_match('/^([0-9a-fA-F]+)(?:;[^\r\n]*)?\r?\n$/', $line, $m)) return $fail();
            if (strlen($m[1]) > 15) return $fail();
            $chunkSize = hexdec($m[1]);
            if ($chunkSize === 0) {
                $trailerBytes = 0;
                while (($trailer = @fgets($socket, 8192)) !== false) {
                    $trailerBytes += strlen($trailer);
                    if ($trailerBytes > 65536) return $fail();
                    if ($trailer === "\r\n" || $trailer === "\n") break;
                }
                break;
            }
            if ($chunkSize > $maxBytes - $total || !remote_read_exact($socket, $chunkSize, $target, $maxBytes, $total)) return $fail();
            if (@fread($socket, 2) !== "\r\n") return $fail();
        }
    } elseif ($length !== null && ctype_digit((string)$length)) {
        if (!remote_read_exact($socket, (int)$length, $target, $maxBytes, $total)) return $fail();
    } else {
        while (!feof($socket)) {
            $chunk = @fread($socket, 1024 * 1024);
            if ($chunk === false) return $fail();
            if ($chunk === '') {
                $meta = stream_get_meta_data($socket);
                if (!feof($socket) && !empty($meta['timed_out'])) return $fail();
                break;
            }
            $size = strlen($chunk);
            if ($total + $size > $maxBytes) return $fail();
            if (!remote_write_all($target, $chunk)) {
                $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Could not write the downloaded file. Check the site data directory permissions and available hosting disk quota.';
                return $fail();
            }
            $total += $size;
        }
    }

    @rewind($target);
    return $target;
}


function open_remote_stream($url, $timeout = 20, $max_redirects = 8, $max_bytes = 128 * 1024 * 1024, $method = 'GET', $extraHeaders = [], $requestBody = null, $bodyTarget = null) {
    if (!function_exists('stream_socket_client')) {
        $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Outbound network connections are disabled by the hosting provider (stream_socket_client is unavailable).';
        return null;
    }
    $current = trim((string)$url);
    $method = strtoupper((string)$method);
    if (!in_array($method, ['GET', 'POST', 'HEAD'], true) || !is_array($extraHeaders) || ($requestBody !== null && (!is_string($requestBody) || strlen($requestBody) > 65536))) return null;
    for ($redirect = 0; $redirect <= $max_redirects; $redirect++) {
        if (!is_safe_url($current)) {
            $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The download URL or one of its redirects failed the public URL safety check.';
            return null;
        }
        $parts = parse_url($current);
        $scheme = strtolower((string)$parts['scheme']);
        $host = trim((string)$parts['host'], '[]');
        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        $ips = resolve_public_host_ips($host);
        if (!$ips) { $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The download host did not resolve to a public IP address.'; return null; }
        $transport = $scheme === 'https' ? 'tls' : 'tcp';
        $contextOptions = [];
        if ($scheme === 'https') $contextOptions['ssl'] = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
            'SNI_server_name' => $host,
            'disable_compression' => true,
        ];
        $context = stream_context_create($contextOptions);
        $socket = false;
        $connectTimeout = max(1, min(8, (int)$timeout));
        // DNS can return both AAAA and A records. Some hosts have no outbound IPv6;
        // try every validated public address instead of failing on the first one.
        foreach ($ips as $ip) {
            $socketHost = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $ip . ']' : $ip;
            $errno = 0;
            $errstr = '';
            $candidate = @stream_socket_client($transport . '://' . $socketHost . ':' . $port, $errno, $errstr, $connectTimeout, STREAM_CLIENT_CONNECT, $context);
            if ($candidate !== false) {
                $socket = $candidate;
                break;
            }
        }
        if ($socket === false) {
            $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Could not connect to any validated public address for the remote host.';
            error_log('[OGI] Outbound connection failed for ' . $host . ' after trying ' . count($ips) . ' validated public address(es).');
            return null;
        }
        stream_set_timeout($socket, max(1, (int)$timeout));
        $hostHeader = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '[' . $host . ']' : $host;
        if ($port !== ($scheme === 'https' ? 443 : 80)) $hostHeader .= ':' . $port;
        $target = (string)($parts['path'] ?? '/');
        if ($target === '') $target = '/';
        if (isset($parts['query'])) $target .= '?' . $parts['query'];
        if (preg_match('/[\\r\\n]/', $target)) { fclose($socket); return null; }
        $hasAccept = false;
        foreach ($extraHeaders as $headerName => $headerValue) {
            if (is_string($headerName) && strtolower($headerName) === 'accept') $hasAccept = true;
        }
        $request = $method . " " . $target . " HTTP/1.1\r\nHost: " . $hostHeader . "\r\nUser-Agent: Open-Geode-Index/2.0\r\n";
        if (!$hasAccept) $request .= "Accept: */*\r\n";
        $request .= "Accept-Encoding: identity\r\nConnection: close\r\n";
        foreach ($extraHeaders as $headerName => $headerValue) {
            if (!is_string($headerName) || !preg_match('/^[A-Za-z0-9-]{1,64}$/', $headerName) || !is_scalar($headerValue)) { fclose($socket); return null; }
            $headerValue = (string)$headerValue;
            if (preg_match('/[\r\n\x00]/', $headerValue)) { fclose($socket); return null; }
            $request .= $headerName . ': ' . $headerValue . "\r\n";
        }
        if ($requestBody !== null) $request .= 'Content-Length: ' . strlen($requestBody) . "\r\n";
        $request .= "\r\n";
        if (!remote_write_all($socket, $request) || ($requestBody !== null && !remote_write_all($socket, $requestBody))) { fclose($socket); return null; }
        $headerBytes = 0;
        $status = null;
        $headers = [];
        while (true) {
            $statusLine = @fgets($socket, 8192);
            if (!is_string($statusLine) || !preg_match('/^HTTP\\/[0-9.]+\\s+([0-9]{3})/i', $statusLine, $m)) { fclose($socket); $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'Invalid response from download host.'; return null; }
            $headerBytes = strlen($statusLine);
            $headers = [$statusLine];
            while (($line = @fgets($socket, 8192)) !== false) {
                $headerBytes += strlen($line);
                if ($headerBytes > 65536 || strlen($line) >= 8191) { fclose($socket); return null; }
                if ($line === "\r\n" || $line === "\n") break;
                $headers[] = rtrim($line, "\r\n");
            }
            $status = (int)$m[1];
            if ($status >= 100 && $status < 200) continue;
            break;
        }
        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            $location = response_header_value($headers, 'Location');
            fclose($socket);
            if ($location === null || $redirect >= $max_redirects) { $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The download redirect is missing or exceeded the redirect limit.'; return null; }
            $next = resolve_relative_url($current, $location);
            if ($next === null) { $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The download redirected to an invalid URL.'; return null; }
            $current = $next;
            continue;
        }
        if ($status < 200 || ($status >= 300 && !($method === 'HEAD' && in_array($status, [405, 501], true)))) {
            fclose($socket);
            $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The download host returned HTTP ' . $status . '.';
            return null;
        }
        $body = remote_read_body($socket, $headers, max(1, (int)$max_bytes), $method === 'HEAD' || in_array($status, [204, 304, 405, 501], true), $bodyTarget);
        $meta = stream_get_meta_data($socket);
        fclose($socket);
        if ($body === null || !empty($meta['timed_out'])) {
            if (is_resource($body)) fclose($body);
            if (empty($GLOBALS['OGI_REMOTE_FETCH_ERROR'])) $GLOBALS['OGI_REMOTE_FETCH_ERROR'] = 'The response exceeded its size limit or timed out.';
            return null;
        }
        return ['stream' => $body, 'url' => $current, 'status' => $status, 'headers' => $headers];
    }
    return null;
}
