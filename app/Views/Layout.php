<?php

/**
 * Open Geode Index
 * Module: Views/Layout
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function handle_home() { render_ui(); }


function asAPIReqForm($selector = 'form') {
    $selector_json = json_encode($selector, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $csrf_json = json_encode(CSRF_TOKEN);
    return <<<HTML
<script>
(function(){
'use strict';
const selector = $selector_json;
const csrf = $csrf_json;
const form = document.querySelector(selector);
if (!form) return;
form.addEventListener('submit', async function(event) {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]') || form.querySelector('button');
    const originalDisabled = button ? button.disabled : false;
    if (button) button.disabled = true;
    const status = form.querySelector('[role="status"]');
    if (status) status.textContent = 'Reading mod metadata and calculating the package checksum…';
    try {
        const response = await fetch(form.action, {
            method: (form.method || 'POST').toUpperCase(),
            body: new FormData(form),
            headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' }
        });
        const raw = await response.text();
        let data = null;
        if (raw.trim() !== '') {
            try {
                data = JSON.parse(raw);
            } catch (_) {
                const preview = raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 240);
                throw new Error('Server returned non-JSON response (HTTP ' + response.status + ')' + (preview ? ': ' + preview : '. Check PHP error log.'));
            }
        }
        if (!response.ok) throw new Error((data && data.error) || ('HTTP ' + response.status));
        if (data && data.error) throw new Error(data.error);
        const fromRepository = data && data.payload && data.payload.metadata_source === 'github_repository';
        if (status) status.textContent = fromRepository ? 'Published using GitHub release metadata and its SHA-256 digest.' : 'Published successfully. The .geode archive was inspected.';
        if (form.id === 'post-mod-form' && data && data.payload && data.payload.id) {
            if (status) status.textContent += ' Opening the mod page…';
            window.location.assign('/ui/mod/' + encodeURIComponent(data.payload.id));
            return;
        }
        alert(fromRepository ? 'Saved using GitHub release metadata and its SHA-256 digest.' : 'Changes saved successfully.');
        window.location.reload();
    } catch (error) {
        alert('Error: ' + (error && error.message ? error.message : 'Request failed'));
        if (status) status.textContent = error && error.message ? error.message : 'Request failed';
        if (button) button.disabled = originalDisabled;
    }
});
})();
</script>
HTML;
}


function safe_local_return_path($value, $fallback = '/ui') {
    if (!is_string($value) || $value === '' || strlen($value) > 2048 || $value[0] !== '/' || str_starts_with($value, '//') || strpos($value, '\\') !== false || preg_match('/[\x00-\x1f\x7f]/', $value)) return $fallback;
    $path = parse_url($value, PHP_URL_PATH);
    if (!is_string($path) || $path === '' || in_array($path, ['/login', '/callback', '/logout'], true) || str_starts_with($path, '/v1/')) return $fallback;
    return $value;
}


function ui_header($title = 'Main', $description = SITE_DESCRIPTION, $icon = ICON_URL) {
    $user = current_user();
    $is_admin = is_admin();
    if ($user) mark_notifications_read_for_current_source($user);
    else {
        $current = (string)($_SERVER['REQUEST_URI'] ?? '/ui');
        $path = parse_url($current, PHP_URL_PATH) ?: '/ui';
        if (!in_array($path, ['/login', '/callback', '/logout'], true) && strpos($path, '/v1/') !== 0) {
            $_SESSION['ogi_return_to'] = safe_local_return_path($current, '/ui');
        }
    }
    $login_return = safe_local_return_path((string)($_SESSION['ogi_return_to'] ?? '/ui'), '/ui');

    $site_title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $description = htmlspecialchars($description, ENT_QUOTES, 'UTF-8');
    $request_path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $current_url_raw = current_url_base() . $request_path;
    $current_url = htmlspecialchars($current_url_raw, ENT_QUOTES, 'UTF-8');
    $icon = trim((string)$icon) !== '' ? (string)$icon : ICON_URL;
    if (strpos($icon, '//') === 0) $icon = 'https:' . $icon;
    elseif (strpos($icon, '/') === 0) $icon = current_url_base() . $icon;
    $icon = htmlspecialchars($icon, ENT_QUOTES, 'UTF-8');
    $schema_description = htmlspecialchars_decode($description, ENT_QUOTES);
    ?>
<!doctype html>
<html data-bs-theme="dark" lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo $site_title; ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?php echo $description; ?>">
  <meta name="theme-color" content="#0b0b0b">
  <meta name="robots" content="index,follow">
  <meta name="yandex-verification" content="0cedeb9d864b51a7" />
  <meta name="csrf-token" content="<?=htmlspecialchars(CSRF_TOKEN, ENT_QUOTES)?>">

  <meta property="og:site_name" content="Open Geode Index">
  <meta property="og:title" content="<?php echo $site_title; ?>">
  <meta property="og:description" content="<?php echo $description; ?>">
  <meta property="og:image" content="<?php echo $icon; ?>">
  <meta property="og:image:secure_url" content="<?php echo $icon; ?>">
  <meta property="og:image:alt" content="<?php echo $site_title; ?>">
  <meta property="og:type" content="website">
  <meta property="og:url" content="<?php echo $current_url; ?>">
  <meta property="og:locale" content="en_US">

  <meta name="twitter:card" content="summary">
  <meta name="twitter:title" content="<?php echo $site_title; ?>">
  <meta name="twitter:description" content="<?php echo $description; ?>">
  <meta name="twitter:image" content="<?php echo $icon; ?>">
  <meta name="twitter:image:alt" content="<?php echo $site_title; ?>">

  <link rel="canonical" href="<?php echo $current_url; ?>">
  <link rel="icon" type="image/png" href="<?php echo $icon; ?>">
  <link rel="apple-touch-icon" href="<?php echo $icon; ?>">

  <script type="application/ld+json"><?php echo json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'WebPage',
    'name' => html_entity_decode($site_title, ENT_QUOTES, 'UTF-8'),
    'description' => html_entity_decode($description, ENT_QUOTES, 'UTF-8'),
    'url' => $current_url_raw,
    'image' => html_entity_decode($icon, ENT_QUOTES, 'UTF-8'),
    'isPartOf' => ['@type' => 'WebSite', 'name' => 'Open Geode Index', 'url' => current_url_base()]
  ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

  <style>
    :root{scroll-behavior:smooth;scrollbar-color:rgba(150,150,150,.42) transparent;}
    body{-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility;}
    a,button,.btn,.form-control,.form-select{transition:background-color .12s ease,border-color .12s ease,color .12s ease,opacity .12s ease;}
    :focus-visible{outline:2px solid var(--bs-info);outline-offset:3px;}
    ::selection{background:rgba(13,202,240,.28);}
    img{color:transparent;}
    @media(prefers-reduced-motion:reduce){:root{scroll-behavior:auto}*,*::before,*::after{transition-duration:.01ms!important;animation-duration:.01ms!important;animation-iteration-count:1!important;}}
  </style>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
  <script>
  window.ogiReadResponse = async function(response) {
    const raw = await response.text();
    if (!raw.trim()) {
      if (!response.ok) throw new Error('Request failed (HTTP ' + response.status + ').');
      return {};
    }
    let data;
    try { data = JSON.parse(raw); }
    catch (_) {
      const type = response.headers.get('content-type') || '';
      const preview = raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 180);
      throw new Error('Server returned an invalid response (HTTP ' + response.status + (type ? ', ' + type : '') + ').' + (preview ? ' ' + preview : ''));
    }
    if (!response.ok) throw new Error((data && data.error) || ('Request failed (HTTP ' + response.status + ').'));
    return data && typeof data === 'object' ? data : {};
  };
  </script>

  <style>
    :root,[data-bs-theme="dark"]{
      --bs-body-bg:#0d1117;
      --bs-body-color:#e6edf3;
      --bs-emphasis-color:#e6edf3;
      --bs-secondary-color:#9198a1;
      --bs-secondary-bg:#161b22;
      --bs-tertiary-bg:#21262d;
      --bs-border-color:#30363d;
      --bs-border-color-translucent:rgba(240,246,252,.10);
      --bs-primary:#2f81f7;
      --bs-primary-rgb:47,129,247;
      --bs-link-color:#4493f8;
      --bs-link-hover-color:#6cb6ff;
      --bs-success:#238636;
      --bs-success-rgb:35,134,54;
      --bs-danger:#f85149;
      --bs-danger-rgb:248,81,73;
      --bs-warning:#d29922;
      --bs-info:#39c5cf;
    }
    body{background:#0d1117;color:#e6edf3;}
    .navbar.bg-black{background:#161b22!important;border-color:#30363d!important;}
    .navbar-brand{font-weight:600;letter-spacing:-.02em;}
    .site-container{max-width:1280px;border:0!important;border-radius:0!important;background:transparent;}
    .card,.list-group-item,.dropdown-menu,.modal-content{border-color:#30363d;}
    .card{background:#0d1117;}
    .form-control,.form-select{background-color:#0d1117;border-color:#30363d;color:#e6edf3;}
    .form-control:focus,.form-select:focus{background-color:#0d1117;border-color:#2f81f7;color:#e6edf3;box-shadow:0 0 0 3px rgba(47,129,247,.22);}
    .form-control::placeholder{color:#6e7681;}
    .btn{border-radius:6px;font-weight:500;}
    .btn-primary{--bs-btn-bg:#238636;--bs-btn-border-color:#2ea043;--bs-btn-hover-bg:#2ea043;--bs-btn-hover-border-color:#3fb950;--bs-btn-active-bg:#238636;--bs-btn-active-border-color:#2ea043;--bs-btn-disabled-bg:#238636;--bs-btn-disabled-border-color:#2ea043;}
    .btn-dark,.btn-secondary{--bs-btn-bg:#21262d;--bs-btn-border-color:#363b42;--bs-btn-hover-bg:#30363d;--bs-btn-hover-border-color:#8b949e;--bs-btn-color:#e6edf3;--bs-btn-hover-color:#fff;}
    .btn-outline-secondary{--bs-btn-color:#c9d1d9;--bs-btn-border-color:#363b42;--bs-btn-hover-bg:#30363d;--bs-btn-hover-border-color:#8b949e;--bs-btn-hover-color:#fff;}
    .btn-outline-danger{--bs-btn-color:#f85149;--bs-btn-border-color:#363b42;--bs-btn-hover-bg:rgba(248,81,73,.12);--bs-btn-hover-border-color:#f85149;--bs-btn-hover-color:#ff7b72;}
    .alert{border-radius:6px;}
    .badge{font-weight:500;}
    .nav-underline .nav-link{color:#9198a1;}
    .nav-underline .nav-link.active{color:#e6edf3;border-bottom-color:#f78166;}
    .text-secondary,.text-body-secondary{color:#9198a1!important;}
    .link-body-emphasis{color:#e6edf3!important;}
    .border,.border-top,.border-bottom,.border-start,.border-end,hr{border-color:#30363d!important;}
    .home-mod,.mod-card,.profile-project{transition:background-color .12s ease,border-color .12s ease;}
    .home-mod:hover,.mod-card:hover,.profile-project:hover{background:#161b22;border-color:#8b949e;filter:none;}
    .tag-btn:hover,.browse-advanced summary:hover{filter:none;}
    .tag-btn{border-radius:4px;}
    .tag-btn.active{background:#1f6feb;border-color:#1f6feb;}
    .mod-tag,.mod-card .tags-row .tag-badge{border-radius:4px;}
    .geode-md-table-wrap{max-width:100%;overflow-x:auto;margin:.65rem 0 1rem}
    .geode-md-table{border-collapse:collapse;width:100%;font-size:.94em}
    .geode-md-table th,.geode-md-table td{border:1px solid var(--bs-border-color);padding:.4rem .55rem;vertical-align:top}
    .geode-md-table th{background:rgba(255,255,255,.07);font-weight:650}
    .geode-md-task{list-style:none;margin-left:-1.25rem}
    .geode-md-task input{margin-right:.35rem;vertical-align:middle;accent-color:var(--bs-primary)}
    .geode-md-image{display:inline-block;vertical-align:middle;max-width:100%;border-radius:3px}
    .geode-md-frame-placeholder{display:inline-block;padding:.1rem .35rem;border:1px dashed var(--bs-border-color);border-radius:3px;color:var(--bs-secondary-color);font: .85em monospace}
    .geode-md-color{color:inherit}
    .markdown-preview pre,.comment-body pre,.profile-comment-body pre{white-space:pre;tab-size:4}
    .markdown-preview blockquote,.comment-body blockquote,.profile-comment-body blockquote{margin:.65rem 0;padding:.25rem .8rem;border-left:3px solid var(--bs-secondary);background:rgba(255,255,255,.035);color:var(--bs-secondary-color)}
    .markdown-preview hr,.comment-body hr,.profile-comment-body hr{opacity:.35}
    html { overflow-y: auto; }
    body { overflow-wrap: anywhere; }
    .card-pre { white-space:pre-wrap; }
    .navbar .nav-link { padding-left:.8rem;padding-right:.8rem; }
    .nav-account { display:flex;align-items:center;gap:1rem; }
    .nav-utility-links { display:flex;align-items:center;gap:.75rem; }
    .nav-utility-link { position:relative;display:inline-flex;align-items:center;justify-content:center;padding:.25rem;color:rgba(255,255,255,.68);text-decoration:none; }
    .nav-utility-link:hover,.nav-utility-link.active { color:#fff; }
    .nav-utility-link i { font-size:1rem; }
    .nav-utility-link .badge { position:absolute;top:-.28rem;right:-.35rem;min-width:1rem;padding:.16rem .24rem;font-size:.6rem;line-height:1; }
    .min-w-0 { min-width:0; }
    .site-container { min-width:0; }
    @media (max-width:991.98px) { .navbar .navbar-collapse { padding: .65rem 0 .25rem; } .navbar .navbar-nav { margin-bottom:.65rem; } .nav-account { justify-content:space-between;flex-wrap:wrap;gap:.8rem; } }
    @media (max-width:575.98px) { .nav-account { align-items:flex-start;flex-direction:column; } }
    @media (max-width:575.98px) { .site-container { padding-left: .85rem !important; padding-right: .85rem !important; } }
  </style>
</head>
<body>
    <h1 class="d-none"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
    <nav class="navbar sticky-top navbar-expand-lg border-bottom px-3 px-lg-4 bg-black" aria-label="Main navigation">
        <a class="navbar-brand" href="/ui">Open Geode Index</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavbar" style="justify-content: space-between;">
            <ul class="navbar-nav nav-underline mr-auto">
                <li class="nav-item"><a class="nav-link <?php if ($title == "Open Geode Index"): ?>active<?php endif; ?>" href="/ui">Home</a></li>
                <li class="nav-item"><a class="nav-link <?php if ($title == "Browse mods · Open Geode Index"): ?>active<?php endif; ?>" href="/browse">Browse</a></li>
                <li class="nav-item"><a class="nav-link <?php if ($title == "Submit a mod · Open Geode Index"): ?>active<?php endif; ?>" href="/submit">Submit a mod</a></li>
                <li class="nav-item"><a class="nav-link <?php if ($title == "Users - Open Geode Index"): ?>active<?php endif; ?>" href="/developers">Users</a></li>
                <li class="nav-item"><a class="nav-link <?php if ($title == "Installing Open Geode Index..."): ?>active<?php endif; ?>" href="/install">How to install</a></li>
                <?php if ($is_admin): ?>
                <li class="nav-item"><a class="nav-link <?php if (in_array($title, ["Admin - Open Geode Index", "Admin workspace - Open Geode Index"], true)): ?>active<?php endif; ?>" href="/ui/admin">Admin</a></li>
                <?php endif; ?>
            </ul>
            <div class="form-inline my-2 my-lg-0 nav-account">
            <?php if ($user): ?>
                <div class="nav-utility-links" aria-label="Account activity">
                    <a class="nav-utility-link <?php if ($title == "Messages - Open Geode Index"): ?>active<?php endif; ?>" href="/messages" title="Messages" aria-label="Messages" <?php if ($title == "Messages - Open Geode Index"): ?>aria-current="page"<?php endif; ?>>
                        <i class="bi bi-chat-dots" aria-hidden="true"></i><span id="nav-message-count" class="badge text-bg-primary d-none"></span>
                    </a>
                    <a class="nav-utility-link <?php if ($title == "Notifications - Open Geode Index"): ?>active<?php endif; ?>" href="/notifications" title="Notifications" aria-label="Notifications" <?php if ($title == "Notifications - Open Geode Index"): ?>aria-current="page"<?php endif; ?>>
                        <i class="bi bi-bell" aria-hidden="true"></i><span id="nav-notification-count" class="badge text-bg-danger d-none"></span>
                    </a>
                </div>
                <span>Signed in as <b><a <?= $is_admin ? 'class="link-danger"' : '' ?> href="/ui/user/<?=rawurlencode($user)?>"><?=htmlspecialchars($user)?></a></b></span>
                <form method="post" action="/logout" class="d-inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars(CSRF_TOKEN, ENT_QUOTES, 'UTF-8')?>"><button class="btn btn-outline-danger btn-sm" type="submit">Logout</button></form>
            <?php else: ?>
                <a class="btn btn-light btn-sm" href="/login?return=<?=rawurlencode($login_return)?>">Sign in with GitHub</a>
            <?php endif; ?>
            </div>
        </div>
    </nav>
    <main class="container py-4 mb-3 site-container" id="main-content">
    <?php
}


function ui_footer() {
    ?>
</main>
<footer class="ogi-footer">
    <div class="ogi-footer-inner">
        <span class="ogi-footer-brand">OPEN GEODE INDEX</span>
        <span>Nothing about UI of this website is final!</span>
    </div>
</footer>
<style id="ogi-finish-pass">
    :root {
        --ogi-canvas: #0d1117;
        --ogi-surface: #161b22;
        --ogi-surface-raised: #21262d;
        --ogi-border: #30363d;
        --ogi-muted: #9198a1;
        --ogi-blue: #2f81f7;
        --ogi-green: #238636;
    }
    html { scroll-padding-top: 1rem; }
    body {
        background: var(--ogi-canvas);
        color: #e6edf3;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
        font-size: 15.5px;
        line-height: 1.58;
        -webkit-font-smoothing: antialiased;
    }
    .site-container { width: 100%; max-width: 1440px !important; padding-top: 28px !important; padding-bottom: 28px !important; }
    .navbar {
        min-height: 62px;
        background: var(--ogi-surface) !important;
        border-color: var(--ogi-border) !important;
        z-index: 1020;
    }
    .navbar-brand { color: #e6edf3; font-size: 16px; font-weight: 600; letter-spacing: -.02em; }
    .navbar-brand:hover { color: #fff; }
    .navbar .nav-link { color: #9198a1; padding: 9px 10px; }
    .navbar .nav-link:hover, .navbar .nav-link:focus { color: #e6edf3; }
    .navbar .nav-link.active { color: #e6edf3; }
    .navbar-toggler { border-color: #30363d; padding: 5px 8px; }
    .navbar-toggler:focus { box-shadow: 0 0 0 3px rgba(47,129,247,.25); }
    .nav-account { font-size: 13px; }
    .nav-underline .nav-link.active { border-bottom-color: #2f81f7; }
    .nav-utility-link { width: 32px; height: 32px; border: 1px solid transparent; border-radius: 6px; color: #9198a1; }
    .nav-utility-link:hover, .nav-utility-link.active { color: #e6edf3; background: #21262d; border-color: #30363d; }
    h1,h2,h3,h4,h5,h6 { color: #e6edf3; font-weight: 600; letter-spacing: -.015em; }
    h1,.h1 { font-size: 2rem; }
    h2,.h2 { font-size: 1.7rem; }
    h3,.h3 { font-size: 1.4rem; }
    h4,.h4 { font-size: 1.2rem; }
    p:last-child { margin-bottom: 0; }
    a { text-underline-offset: 2px; }
    a:hover { text-decoration-thickness: 1px; }
    :focus-visible { outline: 2px solid var(--ogi-blue) !important; outline-offset: 2px; }
    .card, .list-group-item, .dropdown-menu, .modal-content, .popover, .offcanvas {
        border-color: var(--ogi-border) !important;
        box-shadow: none;
    }
    .card { background: var(--ogi-canvas); border-radius: 6px; }
    .card-header, .card-footer { background: var(--ogi-surface); border-color: var(--ogi-border); }
    .list-group-item { background: var(--ogi-canvas); color: #e6edf3; }
    .list-group-item-action:hover, .list-group-item-action:focus { background: var(--ogi-surface); color: #fff; }
    .dropdown-menu { background: var(--ogi-surface); border-radius: 6px; padding: 5px; }
    .dropdown-item { color: #e6edf3; border-radius: 4px; }
    .dropdown-item:hover, .dropdown-item:focus { background: #21262d; color: #fff; }
    .dropdown-divider { border-color: var(--ogi-border); }
    .btn { min-height: 36px; border-radius: 6px; font-weight: 500; box-shadow: none !important; }
    .btn-sm { min-height: 32px; }
    .btn-primary, .btn-success {
        --bs-btn-bg: #238636;
        --bs-btn-border-color: #2ea043;
        --bs-btn-hover-bg: #2ea043;
        --bs-btn-hover-border-color: #3fb950;
        --bs-btn-active-bg: #238636;
        --bs-btn-active-border-color: #2ea043;
        --bs-btn-disabled-bg: #238636;
        --bs-btn-disabled-border-color: #2ea043;
        --bs-btn-color: #fff;
    }
    .btn-dark, .btn-secondary, .btn-outline-secondary {
        --bs-btn-bg: #21262d;
        --bs-btn-border-color: #363b42;
        --bs-btn-color: #e6edf3;
        --bs-btn-hover-bg: #30363d;
        --bs-btn-hover-border-color: #8b949e;
        --bs-btn-hover-color: #fff;
    }
    .btn-light { --bs-btn-color: #e6edf3; --bs-btn-bg: #21262d; --bs-btn-border-color: #363b42; --bs-btn-hover-color: #fff; --bs-btn-hover-bg: #30363d; --bs-btn-hover-border-color: #8b949e; }
    .btn-outline-primary { --bs-btn-color: #4493f8; --bs-btn-border-color: #1f6feb; --bs-btn-hover-bg: rgba(47,129,247,.12); --bs-btn-hover-color: #6cb6ff; }
    .btn-outline-danger { --bs-btn-color: #f85149; --bs-btn-border-color: #da3633; --bs-btn-hover-bg: rgba(248,81,73,.10); --bs-btn-hover-border-color: #f85149; --bs-btn-hover-color: #ff7b72; }
    .form-control, .form-select {
        min-height: 34px;
        color: #e6edf3;
        background-color: #0d1117;
        border-color: #30363d;
        border-radius: 6px;
        font-size: 15px;
    }
    .form-control:focus, .form-select:focus { color: #e6edf3; background-color: #0d1117; border-color: #2f81f7; box-shadow: 0 0 0 3px rgba(47,129,247,.18); }
    .form-control:disabled, .form-select:disabled { background-color: #161b22; color: #6e7681; }
    .form-control::placeholder { color: #6e7681; opacity: 1; }
    .form-label, .form-check-label { color: #e6edf3; }
    .form-text { color: #9198a1; }
    .input-group-text { color: #9198a1; background: #161b22; border-color: #30363d; }
    .alert { border-radius: 6px; border-width: 1px; }
    .alert-success { color: #3fb950; background: rgba(35,134,54,.10); border-color: rgba(46,160,67,.4); }
    .alert-danger { color: #ff7b72; background: rgba(248,81,73,.10); border-color: rgba(248,81,73,.4); }
    .alert-warning { color: #e3b341; background: rgba(187,128,9,.10); border-color: rgba(187,128,9,.4); }
    .alert-info { color: #79c0ff; background: rgba(47,129,247,.10); border-color: rgba(47,129,247,.4); }
    .badge { border-radius: 4px; font-weight: 500; letter-spacing: 0; }
    .modal-backdrop.show { opacity: .7; }
    .modal-content { background: var(--ogi-canvas); border-radius: 6px; }
    .modal-header, .modal-footer { border-color: var(--ogi-border); }
    .modal-title { font-weight: 600; }
    .btn-close { filter: invert(1) grayscale(1); opacity: .65; }
    .btn-close:hover { opacity: 1; }
    .table { --bs-table-color: #e6edf3; --bs-table-bg: transparent; --bs-table-border-color: #30363d; --bs-table-striped-bg: rgba(110,118,129,.08); --bs-table-hover-bg: #161b22; }
    pre, .hljs { color: #e6edf3; background: #161b22; border: 1px solid #30363d; border-radius: 6px; }
    code { color: #ff7b72; }
    pre code { color: inherit; }
    hr { opacity: 1; border-color: #30363d !important; }
    .home-mod, .mod-card, .profile-project { border-radius: 6px; }
    .browse-toolbar { background: #161b22; border-radius: 6px; }
    .mod-card { background: #0d1117; }
    .mod-card:hover, .home-mod:hover, .profile-project:hover { background: #161b22; border-color: #8b949e; }
    .skeleton-card { border-radius: 6px; }
    .empty-state { border-radius: 6px; }
    .mod-vote-button { border-radius: 6px; }
    .mod-vote-button.is-like { color: #3fb950; border-color: #238636; background: rgba(35,134,54,.10); }
    .mod-vote-button.is-dislike { color: #f85149; border-color: #da3633; background: rgba(218,54,51,.10); }
    .mod-developer-row { border-color: #21262d; }
    .mod-developer-role { color: #9198a1; }
    .mod-owner-modal .owner-team-item { border-color: #21262d; }
    .owner-md-preview { background: #0d1117; }
    .owner-md-preview h1, .owner-md-preview h2, .owner-md-preview h3, .owner-md-preview h4,
    #about h1, #about h2, #about h3, #about h4, #changelog h1, #changelog h2, #changelog h3, #changelog h4 {
        padding-bottom: .3em; border-bottom: 1px solid #30363d;
    }
    #about, #changelog { overflow-wrap: anywhere; }
    #about img, #changelog img, .owner-md-preview img { max-width: 100%; height: auto; }
    #about pre, #changelog pre, .owner-md-preview pre, .comment-body pre, .profile-comment-body pre {
        max-width: 100%; overflow: auto; padding: 12px; color: #e6edf3; background: #161b22; border: 1px solid #30363d; border-radius: 6px;
    }
    #about table, #changelog table, .owner-md-preview table { display: block; max-width: 100%; overflow-x: auto; }
    #about blockquote, #changelog blockquote, .owner-md-preview blockquote { margin: .75rem 0; padding: .2rem .9rem; color: #9198a1; background: transparent; border-left: 3px solid #3d444d; }
    .comment-card { border-radius: 6px; }
    .comment-reply-card { border-left-color: #30363d; }
    .markdown-preview, .owner-md-preview { border-radius: 6px; }
    .user-directory-card { border-radius: 6px; }
    .profile-tenure-badge { border-radius: 4px; font-weight: 500; }
    .geode-md-content { min-width: 0; overflow-wrap: anywhere; line-height: 1.65; }
    .geode-md-content > :first-child { margin-top: 0; }
    .geode-md-content > :last-child { margin-bottom: 0; }
    .geode-md-content p { margin: 0 0 .85rem; }
    .geode-md-content h1,.geode-md-content h2,.geode-md-content h3,.geode-md-content h4,.geode-md-content h5,.geode-md-content h6 { margin: 1.35em 0 .65em; line-height: 1.3; font-weight: 600; }
    .geode-md-content h1,.geode-md-content h2 { padding-bottom: .35em; border-bottom: 1px solid #30363d; }
    .geode-md-content ul,.geode-md-content ol { padding-left: 1.65rem; margin: .55rem 0 1rem; }
    .geode-md-content li + li { margin-top: .2rem; }
    .geode-md-content blockquote { margin: .85rem 0; padding: .25rem 1rem; border-left: 3px solid #3d444d; color: #9198a1; background: rgba(110,118,129,.06); }
    .geode-md-content pre { max-width: 100%; overflow: auto; padding: 14px 16px; background: #161b22; border: 1px solid #30363d; border-radius: 6px; white-space: pre; tab-size: 4; }
    .geode-md-content pre code { padding: 0; background: transparent; color: inherit; }
    .geode-md-content :not(pre) > code { padding: .12em .35em; border-radius: 4px; background: rgba(110,118,129,.16); color: #ff7b72; }
    .geode-md-content img { max-width: 100%; height: auto; }
    .geode-md-content video,.geode-md-content audio { max-width: 100%; }
    .geode-md-content video { height: auto; }
    .geode-md-content iframe { display: block; width: min(100%,760px); aspect-ratio: 16/9; height: auto; border: 0; }
    .geode-md-content a { overflow-wrap: anywhere; }
    .geode-md-content hr { margin: 1.25rem 0; border-color: #30363d; opacity: 1; }
    .geode-md-content .geode-md-task { list-style: none; margin-left: -1.35rem; }
    .geode-md-content .geode-md-task input { margin-right: .4rem; vertical-align: middle; accent-color: #2f81f7; }
    .geode-md-content .geode-md-table-wrap { max-width: 100%; overflow-x: auto; margin: .85rem 0 1.1rem; }
    .geode-md-content .geode-md-table { width: 100%; border-collapse: collapse; font-size: .96em; }
    .geode-md-content .geode-md-table th,.geode-md-content .geode-md-table td { border: 1px solid #30363d; padding: .55rem .7rem; vertical-align: top; }
    .geode-md-content .geode-md-table th { background: #161b22; font-weight: 600; }
    .geode-md-content .geode-md-table td .geode-md-content p,.geode-md-content .geode-md-table th .geode-md-content p { margin: 0; }
    .geode-md-content .geode-md-frame-placeholder { display: inline-block; padding: .15rem .45rem; border: 1px dashed #484f58; border-radius: 4px; color: #9198a1; font: .85em ui-monospace,monospace; }
    .comment-body .geode-md-content,.profile-comment-body .geode-md-content,.message-bubble .geode-md-content { line-height: 1.55; }
    .message-bubble .geode-md-content pre { max-width: min(76vw, 900px); }
    .ogi-fallback-image { object-fit: cover !important; background: #21262d; }
    @media (max-width: 991.98px) {
        .navbar .navbar-collapse { padding: 8px 0 12px; }
        .navbar .navbar-nav { margin-bottom: 8px; }
        .nav-account { padding-top: 8px; border-top: 1px solid #30363d; }
    }
    @media (max-width: 575.98px) {
        .site-container { padding-left: 16px !important; padding-right: 16px !important; }
        .site-container { padding-top: 18px !important; }
        .mod-heading { gap: 12px; }
        .mod-identity { width: 76px; flex-basis: 76px; }
        .mod-identity img { max-height: 76px; }
        .mod-owner-modal .modal-dialog { margin: 8px; }
    }
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; animation-duration: .01ms !important; animation-iteration-count: 1 !important; }
    }

    /* OGI interface refinement: restrained surfaces, sharper hierarchy, and reliable overflow. */
    :root {
        --ogi-canvas: #0b0f14;
        --ogi-surface: #111820;
        --ogi-surface-raised: #19212b;
        --ogi-border: #29333e;
        --ogi-muted: #8b949e;
        --ogi-blue: #4493f8;
        --ogi-green: #3fb950;
        --ogi-radius: 8px;
        --ogi-shadow: 0 10px 30px rgba(0,0,0,.16);
    }
    html { scrollbar-color: #3b4652 transparent; scrollbar-width: thin; }
    body { background: var(--ogi-canvas); }
    body::before {
        content: ""; position: fixed; inset: 0; z-index: -1; pointer-events: none;
        background: radial-gradient(ellipse at 50% -24rem, rgba(47,129,247,.075), transparent 46rem);
    }
    .navbar {
        min-height: 64px; padding-top: 0; padding-bottom: 0;
        background: rgba(17,24,32,.94) !important; backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px); border-color: var(--ogi-border) !important;
    }
    .navbar-brand { display: inline-flex; align-items: center; min-height: 44px; }
    .navbar .nav-link { position: relative; margin: 0 2px; padding: 9px 11px; border-radius: 6px 6px 0 0; font-size: .9rem; }
    .navbar .nav-link:hover { background: rgba(255,255,255,.035); }
    .nav-underline .nav-link.active { border-bottom-width: 2px; border-bottom-color: #3fb950; }
    .nav-account { gap: .8rem; }
    .nav-account > span { color: var(--ogi-muted); }
    .nav-account > span a { color: #e6edf3; text-decoration: none; }
    .nav-account > span a:hover { color: #fff; text-decoration: underline; }
    .nav-utility-link { width: 34px; height: 34px; }
    .site-container { max-width: 1360px !important; padding-top: clamp(22px,3vw,38px) !important; padding-bottom: 42px !important; }
    h1,h2,h3,h4,h5,h6 { letter-spacing: -.025em; }
    h1,.h1 { font-size: clamp(1.8rem,3vw,2.15rem); }
    h2,.h2 { font-size: clamp(1.55rem,2.4vw,1.85rem); }
    .card, .list-group-item, .dropdown-menu, .modal-content, .popover, .offcanvas { border-color: var(--ogi-border) !important; }
    .card { background: #0f151c; border-radius: var(--ogi-radius); }
    .card-header,.card-footer { background: var(--ogi-surface); }
    .card:not(.mod-card) { box-shadow: 0 1px 0 rgba(255,255,255,.015); }
    .btn { border-radius: 6px; transition: background-color .16s ease,border-color .16s ease,color .16s ease,transform .16s ease; }
    .btn:not(:disabled):active { transform: translateY(1px); }
    .btn-primary,.btn-success { --bs-btn-bg:#238636; --bs-btn-border-color:#2ea043; --bs-btn-hover-bg:#2ea043; --bs-btn-hover-border-color:#3fb950; --bs-btn-active-bg:#1f6f31; }
    .btn-dark,.btn-secondary,.btn-outline-secondary { --bs-btn-bg:#19212b; --bs-btn-border-color:#35414e; --bs-btn-color:#d6dde5; --bs-btn-hover-bg:#222d39; --bs-btn-hover-border-color:#526171; --bs-btn-hover-color:#fff; }
    .btn-outline-light { --bs-btn-color:#c9d1d9; --bs-btn-border-color:#3a4652; --bs-btn-hover-bg:#222d39; --bs-btn-hover-border-color:#647383; --bs-btn-hover-color:#fff; }
    .form-control,.form-select { min-height: 40px; border-radius: 6px; background-color:#0b1117; border-color:#303b47; }
    .form-control-sm,.form-select-sm { min-height: 34px; }
    .form-control:focus,.form-select:focus { border-color:#388bfd; box-shadow:0 0 0 3px rgba(47,129,247,.17); }
    .form-control::placeholder { color:#778391; }
    .input-group-text { background:#19212b; border-color:#303b47; }
    .dropdown-menu { background:#141c25; box-shadow:var(--ogi-shadow); }
    .dropdown-item { padding:.48rem .7rem; }
    .modal-content { background:#101720; box-shadow:0 22px 70px rgba(0,0,0,.42); }
    .modal-header,.modal-footer { border-color:var(--ogi-border); }
    .alert { border-radius:7px; }
    .badge { padding:.35em .58em; }
    .table { --bs-table-border-color:#29333e; }
    a { text-underline-offset:3px; }
    :focus-visible { outline:2px solid #58a6ff !important; outline-offset:3px; }
    ::selection { color:#fff; background:rgba(47,129,247,.34); }
    ::-webkit-scrollbar { width:10px; height:10px; }
    ::-webkit-scrollbar-track { background:transparent; }
    ::-webkit-scrollbar-thumb { background:#303b47; border:3px solid transparent; border-radius:99px; background-clip:padding-box; }
    ::-webkit-scrollbar-thumb:hover { background:#526171; border:3px solid transparent; background-clip:padding-box; }
    .home-mod,.mod-card,.profile-project,.user-directory-card,.comment-card { border-radius:8px; }
    .home-mod,.profile-project,.user-directory-card { transition:background-color .16s ease,border-color .16s ease,transform .16s ease; }
    .home-mod:hover,.profile-project:hover,.user-directory-card:hover { transform:translateY(-1px); border-color:#536170; }
    .mod-tag,.tag-btn,.mod-card .tags-row .tag-badge { border-radius:4px; }
    .tab-content,.mod-version-list,#profile-projects,.profile-comments,.markdown-preview,.owner-team-list,.owner-md-preview {
        overscroll-behavior-y:auto; scrollbar-width:thin; scrollbar-color:#3b4652 transparent;
    }
    .tab-content { max-height:min(62vh,720px); padding-right:4px; }
    .mod-version-list { max-height:min(42vh,380px); border-radius:7px; }
    .mod-version-list .list-group-item { padding:12px 13px; background:#101720; }
    .mod-sidebar .card { background:#101720; }
    .mod-fact,.mod-stat { border-radius:7px; background:#111a23; }
    .mod-heading { padding:clamp(15px,2.2vw,22px); border:1px solid var(--ogi-border); border-radius:9px; background:linear-gradient(145deg,rgba(22,33,45,.76),rgba(13,17,23,.92)); }
    .mod-identity img { border:1px solid rgba(255,255,255,.08); border-radius:8px; background:#0b1117; padding:4px; }
    .mod-main-title h2 { font-size:clamp(1.35rem,2.5vw,1.85rem); line-height:1.18; }
    .mod-vote { margin-top:10px; }
    .mod-vote-button { min-height:34px; border-radius:6px; }
    .mod-developer-row { padding:10px 0; }
    .mod-sidebar > hr { margin:1.15rem 0; }
    .geode-md-content { overflow-wrap:anywhere; }
    .geode-md-content img { border-radius:5px; }
    .geode-md-content pre { border-radius:7px; }
    .geode-md-content table { min-width: min(100%, 420px); }
    .ogi-footer { width:100%; padding:0 20px 22px; color:#687482; }
    .ogi-footer-inner { display:flex; justify-content:center; align-items:center; gap:12px; max-width:1360px; margin:0 auto; padding-top:14px; border-top:1px solid rgba(48,59,71,.72); font-size:.72rem; text-align:center; }
    .ogi-footer-brand { color:#82909e; font:600 .66rem/1 ui-monospace,SFMono-Regular,Menlo,monospace; letter-spacing:.1em; }
    .ogi-footer-brand::after { content:" /"; color:#3fb950; }
    @media (max-width:991.98px) {
        .navbar { min-height:58px; }
        .navbar .navbar-collapse { padding:10px 0 14px; }
        .navbar .navbar-nav { gap:2px; }
        .navbar .nav-link { border-radius:6px; }
        .navbar .nav-link.active { background:rgba(63,185,80,.08); border-bottom-color:transparent; }
        .nav-account { padding:12px 0 2px; border-top:1px solid var(--ogi-border); }
        .site-container { padding-top:24px !important; }
    }
    @media (max-width:575.98px) {
        .site-container { padding:18px 14px 30px !important; }
        .ogi-footer { padding:0 14px 18px; }
        .ogi-footer-inner { flex-direction:column; gap:6px; }
        .mod-heading { gap:12px; }
        .mod-identity { width:76px; flex-basis:76px; }
        .mod-identity img { max-height:76px; }
        .tab-content { max-height:min(66vh,680px); }
        .mod-version-list { max-height:min(48vh,340px); }
    }
    body:has(.messages-shell) .ogi-footer { display:none; }
    .profile-hero { border-color:#34404c!important; border-radius:9px!important; background:linear-gradient(145deg,#141e28,#10161e)!important; }
    .profile-avatar { border:1px solid #3a4652!important; border-radius:9px!important; background:#0b1117; }
    .profile-stat { border-color:#303d49!important; border-radius:8px!important; background:#101720; }
    .profile-stat .fs-3 { letter-spacing:-.035em; }
    .profile-project { border-color:#2d3945!important; background:#101720; }
    .profile-project:hover { background:#17212b; }
    .profile-comment { border-color:#2d3945!important; border-radius:8px!important; background:#101720; }
    .profile-comments,#profile-projects { max-height:min(56vh,680px)!important; overscroll-behavior-y:auto; }
    .notification-row { position:relative; padding:15px 16px!important; border-color:#293541!important; transition:background .14s ease; }
    .notification-row.unread { background:rgba(47,129,247,.075)!important; }
    .notification-row.unread::before { content:""; position:absolute; left:0; top:12px; bottom:12px; width:2px; border-radius:2px; background:#2f81f7; }
    .notification-row:hover { background:#151f29!important; }
    .notification-icon { border:1px solid #303d49; border-radius:7px; color:#9fb0c1; }
    .messages-shell { border-color:#34404c!important; border-radius:9px!important; box-shadow:var(--ogi-shadow); }
    .messages-sidebar { background:#0f151c!important; }
    .messages-thread { position:relative; border-bottom-color:rgba(48,59,71,.7)!important; padding-top:13px!important; padding-bottom:13px!important; transition:background .14s ease; }
    .message-thread:hover { background:#17212b!important; }
    .message-thread.active { background:rgba(47,129,247,.10)!important; }
    .message-thread.active::before { content:""; position:absolute; inset:0 auto 0 0; width:2px; background:#388bfd; }
    .messages-conversation-head { background:#101720; }
    .messages-feed { background:radial-gradient(ellipse at 50% 0,rgba(47,129,247,.035),transparent 55%); }
    .message-bubble { border-radius:9px!important; }
    .message-row.mine .message-bubble { background:rgba(47,129,247,.13)!important; border-color:rgba(47,129,247,.28)!important; }
    .message-compose { background:#101720!important; }
    .message-compose textarea { min-height:84px; }
    .messages-empty .bi { color:#526273; }
    .admin-panel { border-color:#303d49!important; border-radius:8px!important; background:#101720!important; }
    .admin-panel-head { border-color:#293541!important; }
    .admin-stat { border:1px solid #303d49!important; border-radius:8px!important; background:#111a23!important; }
    .admin-stat .value { letter-spacing:-.035em; }
    .admin-table th { border-bottom-color:#35414e!important; }
    .admin-table td { border-color:#293541!important; }
    .submit-side { padding:18px; border:1px solid #303d49; border-radius:9px; background:#111a23; }
    .submit-form { padding:18px; border:1px solid #303d49; border-radius:9px; background:#101720; }
    .submit-form label { color:#c9d1d9; }
    .submit-form [role="status"] { min-height:1.4em; }
    @media(max-width:991.98px) {
        .submit-side { border-bottom:1px solid #303d49!important; margin-bottom:4px; }
    }
    @media(max-width:767.98px) {
        .messages-shell { border-radius:0!important; }
    }

    /* Keep logos and avatars as raw artwork, without decorative image tiles. */
    .navbar-brand::before { content:none!important; display:none!important; }
    .nav-utility-link,
    .nav-utility-link:hover,
    .nav-utility-link:focus,
    .nav-utility-link.active {
        border:0!important;
        background:transparent!important;
        box-shadow:none!important;
    }
    .mod-logo-wrap,
    .notification-icon,
    .notification-visual {
        border:0!important;
        background:transparent!important;
        box-shadow:none!important;
    }
    [data-ogi-fallback],
    .comment-avatar,
    .profile-avatar,
    .user-directory-avatar,
    .message-partner-avatar,
    .message-thread img,
    .dev-avatar,
    .owner-team-item img,
    .mod-identity img,
    .mod-logo-wrap img,
    .home-mod img,
    .profile-project img,
    .notification-visual img {
        border:0!important;
        outline:0!important;
        background:transparent!important;
        box-shadow:none!important;
    }
    .mod-identity img { padding:0!important; }
</style>
<script>
// Bootstrap modals must be direct children of <body>. Keeping them inside
// .site-container (which is a layout/stacking context) breaks fixed positioning
// and can leave the backdrop covering the page incorrectly.
document.querySelectorAll('main.site-container .modal').forEach(modal => {
    if (modal.parentElement !== document.body) document.body.appendChild(modal);
});
document.addEventListener('DOMContentLoaded', () => {
    const fallbackImage = 'https://i.pinimg.com/736x/5d/2b/ee/5d2bee6f75891a74ae88b5229d3f1ec5.jpg';
    const fallbackSelector = '[data-ogi-fallback],.comment-avatar,.profile-avatar,.user-directory-avatar,.message-partner-avatar,.message-thread img,.dev-avatar,.owner-team-item img,.mod-identity img,.mod-logo-wrap img,.home-mod img,.profile-project img,.notification-visual img';
    const prepareFallbackImage = img => {
        if (!(img instanceof HTMLImageElement) || !img.matches(fallbackSelector)) return;
        img.removeAttribute('onerror');
        if (img.dataset.ogiFallbackReady === '1') return;
        img.dataset.ogiFallbackReady = '1';
        img.addEventListener('error', () => {
            if (img.src === fallbackImage) return;
            img.dataset.ogiFallbackApplied = '1';
            img.src = fallbackImage;
            img.classList.add('ogi-fallback-image');
        });
        if (!img.getAttribute('src') || img.getAttribute('src') === window.location.href || (img.complete && img.naturalWidth === 0)) {
            img.dataset.ogiFallbackApplied = '1';
            img.src = fallbackImage;
            img.classList.add('ogi-fallback-image');
        }
    };
    document.querySelectorAll(fallbackSelector).forEach(prepareFallbackImage);
    if (window.MutationObserver) new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
        if (node.nodeType !== 1) return;
        if (node.matches?.('img')) prepareFallbackImage(node);
        node.querySelectorAll?.('img').forEach(prepareFallbackImage);
    }))).observe(document.body, {childList:true,subtree:true});
    document.addEventListener('error', event => { if (event.target instanceof HTMLImageElement) prepareFallbackImage(event.target); }, true);
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => { new bootstrap.Tooltip(el); });
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach(el => { new bootstrap.Popover(el); });
    document.querySelectorAll('[data-bs-spy="scroll"]').forEach(el => { new bootstrap.ScrollSpy(el); });
    document.querySelectorAll('.toast').forEach(el => { new bootstrap.Toast(el); });
    if (document.querySelector('.messages-shell')) {
        const nav = document.querySelector('.navbar');
        const setNavHeight = () => document.documentElement.style.setProperty('--ogi-nav-height', (nav ? Math.ceil(nav.getBoundingClientRect().height) : 62) + 'px');
        setNavHeight();
        if (window.ResizeObserver && nav) new ResizeObserver(setNavHeight).observe(nav);
        window.addEventListener('resize', setNavHeight, {passive:true});
    }
    const messageBadge = document.getElementById('nav-message-count');
    if (messageBadge && window.location.pathname !== '/messages') fetch('/v1/messages', {headers:{'Accept':'application/json'}}).then(r => window.ogiReadResponse(r)).then(d => {
        const count = Number(d.payload?.unread_count || 0);
        if (count > 0) { messageBadge.textContent = count > 99 ? '99+' : String(count); messageBadge.classList.remove('d-none'); }
    }).catch(() => {});
    const notificationBadge = document.getElementById('nav-notification-count');
    let knownNotificationIds = null;
    const refreshNotificationCount = () => fetch('/v1/notifications', {headers:{'Accept':'application/json','Cache-Control':'no-store'}}).then(r => r.ok ? window.ogiReadResponse(r) : null).then(d => {
        if (!d || !d.payload) return;
        const count = Number(d.payload.unread_count || 0);
        if (notificationBadge) { notificationBadge.textContent = count > 99 ? '99+' : String(count); notificationBadge.classList.toggle('d-none', count < 1); }
        const rows = d.payload.data || [];
        if (knownNotificationIds === null) knownNotificationIds = new Set(rows.map(x => String(x.id)));
        else {
            const activeMessagePartner = window.location.pathname === '/messages' ? new URLSearchParams(window.location.search).get('to') : null;
            rows.filter(x => !x.read_at && !knownNotificationIds.has(String(x.id))).forEach(x => {
                const alreadyInConversation = x.type === 'message' && activeMessagePartner && String(x.actor || '').toLowerCase() === activeMessagePartner.toLowerCase();
                if (!alreadyInConversation && 'Notification' in window && Notification.permission === 'granted') new Notification(x.title || 'Open Geode Index', {body:x.body || '',icon:x.icon_url||x.actor_avatar_url||<?=json_encode(ICON_URL)?>,tag:'ogi-'+x.id});
                knownNotificationIds.add(String(x.id));
            });
        }
    }).catch(() => {});
    if (notificationBadge) { refreshNotificationCount(); window.setInterval(refreshNotificationCount, 45000); }
});
</script>
</body>
</html>
    <?php
}


function render_oauth_error($title, $description, array $details = []) {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    http_response_code(400);

    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $title_e = $e($title);
    $desc_e  = $e($description);

    // Targeted hints per GitHub error code
    $hint_map = [
        'redirect_uri_mismatch'        => 'The Callback URL in your GitHub OAuth App does not match the one the site sends. Compare them byte-for-byte: scheme (http/https), domain, port and path.',
        'bad_verification_code'        => 'The authorization code was already used or has expired. Start the login flow again — do not reload /callback.',
        'incorrect_client_credentials' => 'CLIENT_ID or CLIENT_SECRET in _config.php is wrong.',
        'application_suspended'        => 'The OAuth App has been suspended on GitHub.',
        'network'                      => 'The server could not reach github.com. Check allow_url_fopen, DNS and SSL certificates.',
    ];
    $gerr = $details['github_error'] ?? '';
    $hint = $gerr && isset($hint_map[$gerr]) ? $hint_map[$gerr] : '';

    ui_header('OAuth error · Open Geode Index', 'Authorization failed');
    ?>
    <div class="row justify-content-center">
      <div class="col-lg-8">
        <div class="alert alert-danger d-flex align-items-start gap-2">
          <i class="bi bi-exclamation-triangle-fill fs-4"></i>
          <div>
            <h3 class="alert-heading mb-1"><?=$title_e?></h3>
            <div><?=$desc_e?></div>
          </div>
        </div>

        <?php if ($hint): ?>
          <div class="alert alert-warning">
            <strong>What to do:</strong> <?=$e($hint)?>
          </div>
        <?php endif; ?>

        <div class="card mb-3">
          <div class="card-header">Technical details</div>
          <div class="card-body">
            <table class="table table-sm table-borderless mb-0">
              <tbody>
                <?php foreach ($details as $k => $v): ?>
                  <?php if ($v === null) continue; ?>
                  <tr>
                    <th class="text-secondary" style="width:180px;"><?=$e($k)?></th>
                    <td><code style="white-space:pre-wrap;word-break:break-all;"><?=$e(is_array($v) ? json_encode($v, JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT) : (string)$v)?></code></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="d-flex gap-2">
          <a href="/login" class="btn btn-primary"><i class="bi bi-github"></i> Try signing in again</a>
          <a href="/ui" class="btn btn-dark">Back to home</a>
          <button class="btn btn-dark" onclick="navigator.clipboard && navigator.clipboard.writeText(document.querySelector('.card-body code')?.innerText || '').then(()=>this.innerText='Copied!')">Copy details</button>
        </div>
      </div>
    </div>
    <?php
    ui_footer();
    exit;
}


function render_oauth_success($username, array $tokens) {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $return_to = safe_local_return_path((string)($_SESSION['ogi_return_to'] ?? '/ui'), '/ui');
    unset($_SESSION['ogi_return_to']);
    ui_header('Login successful · Open Geode Index', 'You are signed in');
    ?>
    <div class="row justify-content-center">
      <div class="col-lg-7">
        <div class="alert alert-success d-flex align-items-center gap-2">
          <i class="bi bi-check-circle-fill fs-4"></i>
          <div><strong>Signed in as <a href="https://github.com/<?=$e($username)?>" target="_blank"><?=$e($username)?></a></strong></div>
        </div>

        <div class="card mb-3">
          <div class="card-header">Access tokens (save these if you use the API)</div>
          <div class="card-body">
            <label class="form-label small text-secondary mb-1">Access token</label>
            <div class="input-group mb-2">
              <input class="form-control" readonly value="<?=$e($tokens['access_token'])?>">
            </div>
            <label class="form-label small text-secondary mb-1">Refresh token</label>
            <div class="input-group mb-2">
              <input class="form-control" readonly value="<?=$e($tokens['refresh_token'])?>">
            </div>
            <div class="form-text">Access token lives 7 days, refresh token 30 days. They are already bound to your session in this browser.</div>
          </div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center">
          <a href="<?=$e($return_to)?>" class="btn btn-primary" id="login-continue"><i class="bi bi-arrow-return-right me-1"></i>Continue</a>
          <a href="/v1/me" class="btn btn-dark">Check /v1/me</a>
          <span class="small text-secondary" id="login-redirect-note">Returning to your previous page in <b>8</b> seconds…</span>
        </div>
        <script>
        (() => { let seconds = 8; const note = document.getElementById('login-redirect-note'); const target = <?=json_encode($return_to, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)?>; const timer = window.setInterval(() => { seconds--; if (seconds <= 0) { window.clearInterval(timer); window.location.replace(target); } else if (note) note.innerHTML = 'Returning to your previous page in <b>' + seconds + '</b> seconds…'; }, 1000); })();
        </script>
      </div>
    </div>
    <?php
    ui_footer();
    exit;
}
