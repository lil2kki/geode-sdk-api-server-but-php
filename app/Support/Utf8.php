<?php

/**
 * Open Geode Index
 * Module: Support/Utf8
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function clean_utf8($value) {
    if (!is_string($value) || preg_match('//u', $value)) return $value;
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
        if ($converted !== false) return $converted;
    }
    return preg_replace('/[\\x80-\\xFF]/', "�", $value);
}
