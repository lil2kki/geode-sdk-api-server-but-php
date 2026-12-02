<?php

/**
 * Open Geode Index
 * Module: Domain/Validation
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function text_lower($value) {
    $value = (string)$value;
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}


function text_width($value, $width, $suffix = '...') {
    $value = (string)$value;
    if (function_exists('mb_strimwidth')) return mb_strimwidth($value, 0, (int)$width, $suffix, 'UTF-8');
    $chars = preg_split('//u', clean_utf8($value), -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars)) return substr($value, 0, max(0, (int)$width - strlen($suffix))) . $suffix;
    if (count($chars) <= $width) return implode('', $chars);
    return implode('', array_slice($chars, 0, max(0, (int)$width - strlen($suffix)))) . $suffix;
}


function normalize_github_repo($repo) {
    if (!is_string($repo)) return null;
    $repo = trim($repo);
    if ($repo === '') return null;
    if (preg_match('~^https?://github\\.com/([^/?#]+/[^/?#]+?)(?:\\.git)?/?$~i', $repo, $m)) $repo = $m[1];
    $repo = preg_replace('/\\.git$/i', '', $repo);
    if (!preg_match('/^[A-Za-z0-9-]{1,39}\\/[A-Za-z0-9._-]{1,100}$/', $repo)) return null;
    return $repo;
}


function valid_mod_id($id) {
    return is_string($id) && strlen($id) <= 128 && preg_match('/^[A-Za-z0-9_.-]+$/', $id) === 1;
}


function valid_version_string($version) {
    return is_string($version) && strlen($version) <= 100 && preg_match('/^[A-Za-z0-9.+_-]+$/', $version) === 1;
}


function next_numeric_id($rows, $field = 'id') {
    $max = 0;
    foreach ((array)$rows as $row) $max = max($max, (int)($row[$field] ?? 0));
    return $max + 1;
}
