<?php

/**
 * Open Geode Index
 * Module: Support/Http
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function json_encode_safe($data, $pretty = false) {
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
    if ($pretty) $flags |= JSON_PRETTY_PRINT;
    $json = json_encode($data, $flags);
    if ($json === false) {
        error_log('[OGI] JSON encoding failed: ' . json_last_error_msg());
        return '{"error":"JSON encoding failed","payload":null}';
    }
    return $json;
}


function discard_output_buffers() {
    while (ob_get_level() > 0) @ob_end_clean();
}


function json_response($data, $status = 200) {
    discard_output_buffers();
    http_response_code((int)$status);
    header('X-Content-Type-Options: nosniff');
    $headers = getallheaders_lower();
    $hasBearer = !empty($headers['authorization']) && preg_match('/^Bearer\s+\S+/i', (string)$headers['authorization']);
    $isPrivate = !empty($_SESSION['github_user']) || $hasBearer || !in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true);
    if ($isPrivate) header('Cache-Control: no-store, private, max-age=0');
    if (in_array((int)$status, [204, 304], true)) {
        header('Content-Length: 0');
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    $body = json_encode_safe($data, DEBUG);
    header('Content-Length: ' . strlen($body));
    echo $body;
    exit;
}


function json_response_etag($data, $status = 200, $ttl = 60) {
    $body = json_encode_safe($data, false);
    $etag = '"' . hash('sha256', $body) . '"';
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=' . max(0, (int)$ttl));
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        discard_output_buffers();
        http_response_code(304);
        header('Content-Length: 0');
        exit;
    }
    discard_output_buffers();
    http_response_code((int)$status);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . strlen($body));
    echo $body;
    exit;
}


function json_input() {
    static $parsed = false;
    static $body = null;
    if ($parsed) return $body;
    $parsed = true;
    $GLOBALS['OGI_INPUT_ERROR'] = null;

    // Prefer PHP's parsed fields for multipart/form-data. php://input may be unavailable or
    // contain a multipart boundary depending on PHP configuration.
    if (!empty($_POST)) {
        $postSize = strlen(http_build_query($_POST));
        if ($postSize > MAX_JSON_BODY_BYTES) {
            $GLOBALS['OGI_INPUT_ERROR'] = 'Form fields exceed the 2 MiB request-data limit';
            return null;
        }
        $body = $_POST;
    } else {
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        if ($contentLength > MAX_JSON_BODY_BYTES) {
            $GLOBALS['OGI_INPUT_ERROR'] = 'Request body exceeds the 2 MiB JSON limit';
            return null;
        }
        $raw = file_get_contents('php://input', false, null, 0, MAX_JSON_BODY_BYTES + 1);
        if (is_string($raw) && strlen($raw) > MAX_JSON_BODY_BYTES) {
            $GLOBALS['OGI_INPUT_ERROR'] = 'Request body exceeds the 2 MiB JSON limit';
            return null;
        }
        $raw = is_string($raw) ? trim($raw) : '';
        if ($raw === '') {
            if (!empty($_SERVER['CONTENT_LENGTH'])) $GLOBALS['OGI_INPUT_ERROR'] = 'Request body is empty (check post_max_size on the server)';
            return null;
        }

        $content_type = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        $looks_json = in_array($content_type, ['application/json', 'text/json'], true)
            || preg_match('/^\\s*[\\[{]/', $raw);
        if ($looks_json || strpos($content_type, '+json') !== false) {
            $decoded = json_decode($raw, true, 512, JSON_BIGINT_AS_STRING);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $GLOBALS['OGI_INPUT_ERROR'] = 'Invalid JSON: ' . json_last_error_msg();
                return null;
            }
            if (!is_array($decoded)) {
                $GLOBALS['OGI_INPUT_ERROR'] = 'JSON body must be an object or array';
                return null;
            }
            $body = $decoded;
        } elseif ($content_type === 'application/x-www-form-urlencoded' || strpos($raw, '=') !== false) {
            parse_str($raw, $body);
        } else {
            $GLOBALS['OGI_INPUT_ERROR'] = 'Unsupported request content type';
            return null;
        }
    }

    if (isset($body['tags']) && is_string($body['tags'])) {
        $body['tags'] = array_values(array_filter(array_map('trim', explode(',', $body['tags'])), function ($tag) { return $tag !== ''; }));
    }
    return is_array($body) ? $body : null;
}


function request_input_error($fallback = 'bad request') {
    return !empty($GLOBALS['OGI_INPUT_ERROR']) ? (string)$GLOBALS['OGI_INPUT_ERROR'] : $fallback;
}


function bool_value($value, $default = false) {
    if ($value === null || $value === '') return (bool)$default;
    if (is_bool($value)) return $value;
    $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    return $parsed === null ? (bool)$default : $parsed;
}
