<?php

/**
 * Open Geode Index
 * Module: Domain/Mods
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function mod_user_can_manage($mod, $username = null) {
    if (is_admin()) return true;
    $username = $username === null ? current_user() : $username;
    if (!is_string($username) || $username === '') return false;
    $developers = is_array($mod['developers'] ?? null) ? $mod['developers'] : [];
    foreach ($developers as $developer) {
        if (is_array($developer) && !empty($developer['username']) && strcasecmp((string)$developer['username'], $username) === 0 && !empty($developer['is_owner'])) return true;
    }
    return false;
}


function normalize_version($v) {
    if ($v === null || !is_scalar($v)) return null;
    $s = trim((string)$v);
    if ($s === '') return null;
    return preg_replace('/^v/i', '', $s);
}


function normalize_geode($g) {
    if ($g === null || !is_scalar($g)) return null;
    $s = trim((string)$g);
    return $s === '' ? null : $s;
}


function normalize_gd($gd) {
    if ($gd === null || $gd === '') return null;
    // Older Geode manifests used a global GD version string; newer manifests
    // use a per-platform object. Preserve both formats.
    if (is_string($gd) || is_numeric($gd)) {
        $value = trim((string)$gd);
        return $value === '' ? null : $value;
    }
    if (!is_array($gd)) return null;
    $out = [];
    foreach ($gd as $platform => $value) {
        if (!is_scalar($value)) continue;
        $value = trim((string)$value);
        if ($value === '') continue;
        $out[(string)$platform] = $value;
    }
    return empty($out) ? null : expand_gd_platforms($out);
}


function default_developer_role($is_owner) {
    return $is_owner ? 'Owner' : 'Developer';
}


function map_modjson_developers($devs, $submitter = null) {
    $out = [];
    if (empty($devs)) {
        if ($submitter) $out[] = ['id' => null, 'username' => $submitter, 'display_name' => $submitter, 'is_owner' => true, 'role' => 'Owner'];
        return $out;
    }
    foreach ($devs as $d) {
        if (is_string($d)) {
            $out[] = ['id' => null, 'username' => $d, 'display_name' => $d, 'is_owner' => false, 'role' => 'Developer'];
        } elseif (is_array($d)) {
            $username = $d['username'] ?? ($d['name'] ?? null);
            $display  = $d['display_name'] ?? ($username ?: '');
            $is_owner = !empty($d['is_owner']);
            $role     = !empty($d['role']) ? (string)$d['role'] : default_developer_role($is_owner);
            $out[] = ['id' => $d['id'] ?? null, 'username' => $username, 'display_name' => $display, 'is_owner' => $is_owner, 'role' => $role];
        }
    }
    if ($submitter) {
        $found = false;
        foreach ($out as &$o) {
            if ($o['username'] === $submitter) {
                $o['is_owner'] = true;
                if (empty($o['role']) || $o['role'] === 'Developer') $o['role'] = 'Owner';
                $found = true;
                break;
            }
        }
        unset($o);
        if (!$found) $out[] = ['id' => null, 'username' => $submitter, 'display_name' => $submitter, 'is_owner' => true, 'role' => 'Owner'];
    }
    return $out;
}


function expand_gd_platforms($gd) {
    if (empty($gd) || !is_array($gd)) return $gd;
    $out = $gd;
    if (isset($gd['android']) && $gd['android'] !== null && $gd['android'] !== '') {
        if (!isset($out['android32'])) $out['android32'] = $gd['android'];
        if (!isset($out['android64'])) $out['android64'] = $gd['android'];
    }
    if (isset($gd['mac']) && $gd['mac'] !== null && $gd['mac'] !== '') {
        if (!isset($out['mac-intel'])) $out['mac-intel'] = $gd['mac'];
        if (!isset($out['mac-arm']))   $out['mac-arm']   = $gd['mac'];
    }
    return $out;
}


function public_download_link($modid, $version) {
    return rtrim(current_url_base(), '/') . '/v1/mods/' . rawurlencode((string)$modid) . '/versions/' . rawurlencode((string)$version) . '/download';
}


function version_for_public($modid, $v) {
    if (!is_array($v)) return [];
    $out = $v;
    if (isset($out['gd'])) $out['gd'] = expand_gd_platforms($out['gd']);

    if (!empty($v['download_link'])) {
        $out['download_link'] = public_download_link($modid, $v['version']);
        return $out;
    }

    $up = fetch_upstream_json('/v1/mods/' . rawurlencode((string)$modid));
    if ($up && !empty($up['payload'])) {
        $upmod = $up['payload'];
        if (!empty($upmod['versions']) && is_array($upmod['versions'])) {
            foreach ($upmod['versions'] as $uv) {
                if ((isset($uv['version']) && $uv['version'] === ($v['version'] ?? null)) || empty($v['version'])) {
                    if (!empty($uv['download_link'])) { $out['download_link'] = $uv['download_link']; break; }
                }
            }
        }
    }
    if (empty($out['download_link'])) $out['download_link'] = '';
    return $out;
}


function gd_target_is_compatible($target, $client_gd, $platform = null) {
    // No client GD was supplied: preserve unfiltered API behavior.
    if ($client_gd === null || trim((string)$client_gd) === '') return true;
    $client_gd = trim((string)$client_gd);

    // Wildcard explicitly means all GD versions. Missing metadata remains unknown
    // and is not filtered here to avoid hiding legacy mods without a GD field.
    if ($target === null || $target === '' || $target === '*') return true;

    $is_exact_gd = function ($value) use ($client_gd) {
        if ($value === null || $value === '') return false;
        if ($value === '*') return true;
        if (!is_scalar($value)) return false;
        // GD target is a compatibility target, not a minimum-version range.
        return version_compare(trim((string)$value), $client_gd, '==');
    };

    if (is_array($target)) {
        $target = expand_gd_platforms($target);
        if ($platform !== null && $platform !== '') {
            $platform = strtolower(trim((string)$platform));
            $aliases = [
                'windows' => 'win', 'win32' => 'win', 'win64' => 'win',
                'macos' => 'mac', 'osx' => 'mac',
                'android' => 'android', 'android32' => 'android32', 'android64' => 'android64',
                'ios' => 'ios',
            ];
            $platform = $aliases[$platform] ?? $platform;
            if (isset($target[$platform])) return $is_exact_gd($target[$platform]);
            // Accept both Geode's short platform keys and descriptive keys from older manifests.
            $platform_keys = [
                'win' => ['windows'],
                'mac' => ['macos', 'osx'],
                'ios' => ['iphoneos'],
                'android32' => ['android'],
                'android64' => ['android'],
            ];
            foreach (($platform_keys[$platform] ?? []) as $alias) if (isset($target[$alias]) && $is_exact_gd($target[$alias])) return true;
            // Expanded platform aliases can be used when the client gives a generic platform.
            if ($platform === 'android' && isset($target['android32'])) return $is_exact_gd($target['android32']) || (isset($target['android64']) && $is_exact_gd($target['android64']));
            if ($platform === 'mac' && isset($target['mac-intel'])) return $is_exact_gd($target['mac-intel']) || (isset($target['mac-arm']) && $is_exact_gd($target['mac-arm']));
            return false;
        }
        // If the client did not identify a platform, compatible if at least
        // one explicitly declared platform target exactly matches this GD.
        foreach ($target as $value) if ($is_exact_gd($value)) return true;
        return false;
    }

    return $is_exact_gd($target);
}


function filter_mod_for_client_gd($mod, $client_gd = null, $platform = null) {
    if (!is_array($mod)) return null;
    if ($client_gd === null || $client_gd === '') return $mod;
    if (empty($mod['versions']) || !is_array($mod['versions'])) {
        return gd_target_is_compatible($mod['gd'] ?? null, $client_gd, $platform) ? $mod : null;
    }

    $compatible = [];
    foreach ($mod['versions'] as $version) {
        if (!is_array($version)) continue;
        if (gd_target_is_compatible($version['gd'] ?? ($mod['gd'] ?? null), $client_gd, $platform)) {
            $compatible[] = $version;
        }
    }
    if (!$compatible) return null;

    // Dataset version arrays are newest-first; expose only the newest compatible release.
    $mod['versions'] = [$compatible[0]];
    $mod['gd'] = $compatible[0]['gd'] ?? ($mod['gd'] ?? null);
    return $mod;
}


function mod_for_public($mod) {
    if (!is_array($mod) || empty($mod['id'])) return $mod;
    $out = $mod;
    if (!empty($out['versions']) && is_array($out['versions'])) {
        $arr = [];
        foreach ($out['versions'] as $v) if (is_array($v)) $arr[] = version_for_public($out['id'], $v);
        $out['versions'] = $arr;
    }
    return $out;
}
