<?php

/**
 * Open Geode Index
 * Module: Router
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function route($method, $uri) {
    if ($uri === '/' && $method === 'GET') return handle_home();
    if ($uri === '/ui' && $method === 'GET') return render_ui();
    if ($uri === '/browse' && $method === 'GET') return render_browse();
    if ($uri === '/submit' && $method === 'GET') return render_submit();
    if ($uri === '/messages' && $method === 'GET') return render_messages();
    if ($uri === '/notifications' && $method === 'GET') return render_notifications();
    if (preg_match('#^/ui/user/([^/]+)$#', $uri, $m) && $method === 'GET') return render_user_profile(rawurldecode($m[1]));
    if ($uri === '/developers' && $method === 'GET') return render_devs();
    if ($uri === '/install' && $method === 'GET') return render_install();
    if ($uri === '/login' && $method === 'GET') return handle_login();
    if ($uri === '/callback' && $method === 'GET') return handle_callback();
    if ($uri === '/logout' && $method === 'POST') { csrf_check_if_session(); return handle_logout(); }
    if ($uri === '/logout' && $method === 'GET') { header('Location: /ui', true, 303); exit; }
    if (preg_match('#^/ui/mod/([^/]+)$#', $uri, $m) && $method === 'GET') return render_mod_page(rawurldecode($m[1]));
    if ($uri === '/ui/admin' && $method === 'GET') return render_admin_page();
    if ($uri === '/ui/admin' && $method === 'POST') return handle_admin_form();

    // Health and dependency diagnostics
    if ($uri === '/health' && $method === 'GET') {
        $upstream_ok = false;
        if (defined('UPSTREAM_URL') && is_string(UPSTREAM_URL) && is_safe_url(rtrim(UPSTREAM_URL, '/'))) {
            $remote = open_remote_stream(rtrim(UPSTREAM_URL, '/') . '/health', 5, 2, 1024 * 1024);
            if ($remote !== null) { $upstream_ok = $remote['status'] >= 200 && $remote['status'] < 300; fclose($remote['stream']); }
        }
        return json_response([
            'status'             => 'ok',
            'time'               => gmdate('Y-m-d\TH:i:s\Z'),
            'data_dir_writable'  => is_writable(DATA_DIR),
            'zip_available'      => class_exists('ZipArchive'),
            'allow_url_fopen'    => filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN),
            'openssl_available'  => extension_loaded('openssl'),
            'mbstring_available' => extension_loaded('mbstring'),
            'upstream'           => $upstream_ok ? 'ok' : 'unreachable',
        ]);
    }

    // tags (cacheable)
    if ($uri === '/v1/tags' && $method === 'GET') return api_tags_index();
    if ($uri === '/v1/detailed-tags' && $method === 'GET') return api_tags_detailed();

    // developers
    if ($uri === '/v1/developers' && $method === 'GET') return api_developers_index();
    if (preg_match('#^/v1/users/([^/]+)$#', $uri, $m) && $method === 'GET') return api_users_get(rawurldecode($m[1]));
    if (preg_match('#^/v1/developers/(\d+)$#', $uri, $m)) {
        if ($method === 'GET') return api_developers_get((int)$m[1]);
        if ($method === 'PUT') { csrf_check_if_session(); return api_developers_update(intval($m[1])); }
    }

    // auth
    if ($uri === '/v1/login/github' && $method === 'POST') return api_login_github();
    if ($uri === '/v1/login/github/callback' && $method === 'POST') return api_login_callback();
    if ($uri === '/v1/login/github/poll' && $method === 'POST') return api_login_github_poll();
    if ($uri === '/v1/login/github/token' && $method === 'POST') return api_login_github_token();
    if ($uri === '/v1/login/github/web' && $method === 'POST') return api_login_github_web();
    if ($uri === '/v1/login/refresh' && $method === 'POST') return api_refresh_token();

    // me
    if ($uri === '/v1/me' && $method === 'GET') return api_get_me();
    if ($uri === '/v1/me' && $method === 'PUT') { csrf_check_if_session(); return api_put_me(); }
    if ($uri === '/v1/markdown/preview' && $method === 'POST') { csrf_check_if_session(); return api_markdown_preview(); }
    if ($uri === '/v1/notifications' && $method === 'GET') return api_notifications_index();
    if ($uri === '/v1/notifications/read' && $method === 'POST') { csrf_check_if_session(); return api_notifications_read(); }
    if ($uri === '/v1/me/mods' && $method === 'GET') return api_get_own_mods();
    if ($uri === '/v1/me/token' && $method === 'DELETE') { csrf_check_if_session(); return api_delete_token(); }
    if ($uri === '/v1/me/tokens' && $method === 'DELETE') { csrf_check_if_session(); return api_delete_tokens(); }

    // Private messages
    if ($uri === '/v1/messages' && $method === 'GET') return api_messages_index();
    if (preg_match('#^/v1/messages/([^/]+)$#', $uri, $m)) {
        if ($method === 'GET') return api_messages_thread(rawurldecode($m[1]));
        if ($method === 'POST') { csrf_check_if_session(); return api_messages_send(rawurldecode($m[1])); }
    }

    // loader versions
    if ($uri === '/v1/loader/versions' && $method === 'GET') return api_loader_versions_index();
    if ($uri === '/v1/loader/versions' && $method === 'POST') { csrf_check_if_session(); return api_loader_versions_create(); }
    if (preg_match('#^/v1/loader/versions/([^/]+)$#', $uri, $m) && $method === 'GET') return api_loader_versions_get($m[1]);

    // mods root
    if ($uri === '/v1/mods' && $method === 'GET') return api_mods_index();
    if ($uri === '/v1/mods' && $method === 'POST') { csrf_check_if_session(); return api_mods_create(); }

    if ($uri === '/v1/mods/updates' && $method === 'GET') return api_mods_updates();

    if (preg_match('#^/v1/mods/([^/]+)/vote$#', $uri, $m) && $method === 'POST') return api_mod_vote(rawurldecode($m[1]));

    if (preg_match('#^/v1/mods/([^/]+)/comments$#', $uri, $m)) {
        if ($method === 'GET') return api_mod_comments_index(rawurldecode($m[1]));
        if ($method === 'POST') { csrf_check_if_session(); return api_mod_comments_create(rawurldecode($m[1])); }
    }
    if (preg_match('#^/v1/mods/([^/]+)/comments/(\d+)/reaction$#', $uri, $m) && $method === 'POST') { csrf_check_if_session(); return api_mod_comment_reaction(rawurldecode($m[1]), (int)$m[2]); }
    if (preg_match('#^/v1/mods/([^/]+)/comments/(\d+)$#', $uri, $m)) {
        if ($method === 'PUT') { csrf_check_if_session(); return api_mod_comment_update(rawurldecode($m[1]), (int)$m[2]); }
        if ($method === 'DELETE') { csrf_check_if_session(); return api_mod_comment_delete(rawurldecode($m[1]), (int)$m[2]); }
    }

    if (preg_match('#^/v1/mods/([^/]+)$#', $uri, $m)) {
        if ($method === 'GET') return api_mods_get(rawurldecode($m[1]));
        if ($method === 'PUT') { csrf_check_if_session(); return api_mods_update_admin(rawurldecode($m[1])); }
        if ($method === 'POST') {
            csrf_check_if_session();
            if (!empty($_POST['_method']) && strtoupper($_POST['_method']) === 'DELETE') return api_mods_delete(rawurldecode($m[1]));
            return api_mods_update_owner(rawurldecode($m[1]));
        }
        if ($method === 'DELETE') { csrf_check_if_session(); return api_mods_delete(rawurldecode($m[1])); }
    }

    if (preg_match('#^/v1/mods/([^/]+)/deprecations$#', $uri, $m)) {
        if ($method === 'GET') return api_deprecations_index(rawurldecode($m[1]));
        if ($method === 'POST') { csrf_check_if_session(); return api_deprecations_create(rawurldecode($m[1])); }
        if ($method === 'DELETE') { csrf_check_if_session(); return api_deprecations_clear_all(rawurldecode($m[1])); }
    }
    if (preg_match('#^/v1/mods/([^/]+)/deprecations/(\d+)$#', $uri, $m)) {
        if ($method === 'PUT') { csrf_check_if_session(); return api_deprecations_update(rawurldecode($m[1]), (int)$m[2]); }
        if ($method === 'DELETE') { csrf_check_if_session(); return api_deprecations_delete(rawurldecode($m[1]), (int)$m[2]); }
    }

    if (preg_match('#^/v1/mods/([^/]+)/developers$#', $uri, $m) && $method === 'POST') { csrf_check_if_session(); return api_mod_add_developer(rawurldecode($m[1])); }
    if (preg_match('#^/v1/mods/([^/]+)/developers/([^/]+)$#', $uri, $m) && $method === 'DELETE') { csrf_check_if_session(); return api_mod_remove_developer(rawurldecode($m[1]), rawurldecode($m[2])); }

    if (preg_match('#^/v1/mods/([^/]+)/logo$#', $uri, $m) && $method === 'GET') return api_mod_logo(rawurldecode($m[1]));

    if (preg_match('#^/v1/mods/([^/]+)/versions$#', $uri, $m)) {
        if ($method === 'GET') return api_mod_versions_index(rawurldecode($m[1]));
        if ($method === 'POST') { csrf_check_if_session(); return api_mod_versions_create(rawurldecode($m[1])); }
    }
    if (preg_match('#^/v1/mods/([^/]+)/versions/([^/]+)$#', $uri, $m)) {
        if ($method === 'GET') return api_mod_versions_get(rawurldecode($m[1]), rawurldecode($m[2]));
        if ($method === 'PUT') { csrf_check_if_session(); return api_mod_versions_update(rawurldecode($m[1]), rawurldecode($m[2])); }
    }
    if (preg_match('#^/v1/mods/([^/]+)/versions/([^/]+)/download$#', $uri, $m) && $method === 'GET') return api_mod_versions_download(rawurldecode($m[1]), rawurldecode($m[2]));

    if ($uri === '/v1/stats' && $method === 'GET') return api_stats();

    if (strpos($uri, '/v1') === 0) {
        json_response(['error' => 'not found', 'payload' => null], 404);
    } else {
        http_response_code(404);
        echo "<h1>404 Not Found</h1><p>" . htmlspecialchars($uri) . "</p>";
    }
    exit;
}
