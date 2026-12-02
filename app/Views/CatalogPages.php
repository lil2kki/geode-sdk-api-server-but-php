<?php

/**
 * Open Geode Index
 * Module: Views/CatalogPages
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function render_ui() {
    $stats = api_stats_payload();
    ui_header('Open Geode Index');
    ?>
    <style>
         .home-overview { position:relative; min-height:100%; overflow:hidden; border-color:#34404c; background:linear-gradient(155deg,rgba(22,33,45,.88),rgba(13,17,23,.96)); }
        .home-overview::after { content:""; position:absolute; width:180px; height:180px; right:-105px; top:-112px; border:1px solid rgba(63,185,80,.14); border-radius:50%; box-shadow:0 0 0 22px rgba(63,185,80,.025),0 0 0 46px rgba(63,185,80,.018); pointer-events:none; }
        .home-kicker { display:flex; align-items:center; gap:8px; margin-bottom:12px; color:#8b949e; font:600 .66rem/1.2 ui-monospace,SFMono-Regular,Menlo,monospace; letter-spacing:.095em; }
        .home-kicker span { width:7px; height:7px; border-radius:50%; background:#3fb950; box-shadow:0 0 10px rgba(63,185,80,.48); }
        .home-overview h3 { margin-bottom:0; font-size:1.3rem; }
        .home-overview hr { opacity:.8; }
        .home-overview > p { line-height:1.7; color:#b3bdc8; }
        .home-overview > p[style] { gap:14px; flex-wrap:wrap; justify-content:flex-start!important; }
        .home-overview dl { margin-top:auto; }
        .home-overview dt { color:#9aa6b2; font-size:.86rem; }
        .home-overview dd { color:#e6edf3; }
        .home-overview > p .btn { min-height:40px; white-space:normal; }
        .home-mod { border:1px solid var(--bs-border-color); border-radius:8px; padding:14px; min-height:112px; height:100%; background:#101720; transition:background-color .16s,border-color .16s,transform .16s; }
        .home-mod:hover { border-color:#536170; background:#17212b; filter:none; transform:translateY(-1px); }
        .home-mod img { width:58px;height:58px;object-fit:contain;flex:0 0 58px;border-radius:7px;background:rgba(255,255,255,.025); }
        .home-main > .d-flex h4 { letter-spacing:-.02em; }
        .home-main > hr { opacity:.8; }
        @media (max-width:991.98px) { .home-overview { min-height:0; } .home-main { padding-left:calc(var(--bs-gutter-x) * .5)!important; } }
        @media (max-width:575.98px) { .home-overview { padding:15px!important; } .home-mod { padding:12px; } .home-mod img { width:52px;height:52px;flex-basis:52px; } }
    </style>
    <div class="row g-4 align-items-start px-2 ps-lg-3 home-layout">
        <aside class="col-lg-4 d-flex flex-column card p-3 home-sidebar home-overview">
            <div class="home-kicker"><span></span> INDEPENDENT GEODE ARCHIVE</div>
            <h3>About project</h3>
            <hr class="my-1 mb-3">
            <p>Welcome to the ALTERNATIVE catalog of mods for Geode, here you can find forbidden or lost mods that are kindly hidden from you. <i>Enjoy the underground~</i></p>
            <p style="display:flex;justify-content:space-between;">
                <a class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover" href="https://discord.gg/kXjQ8QEWNU" target="_blank" rel="noopener">Discord</a>
                <a class="link-info link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover" href="https://t.me/thaLILNIKKI" target="_blank" rel="noopener">Telegram</a>
                <a class="link-body-emphasis link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover" href="https://github.com/lil2kki/Open-Geode-Index" target="_blank" rel="noopener">GitHub</a>
            </p>
            <dl class="row px-2 mb-3">
                <dt class="col-10 border-start my-1">Total mod count</dt>
                <dd class="col-2 text-end border-end my-1 fs-5 fw-semibold" id="stat-total-mods"><?=htmlspecialchars($stats['total_mod_count'] ?? 0)?></dd>
                <dt class="col-10 border-start my-1">Total registered users (devs)</dt>
                <dd class="col-2 text-end border-end my-1 fs-5 fw-semibold"><?=htmlspecialchars($stats['total_registered_developers'] ?? 0)?></dd>
            </dl>
            <p><a class="btn btn-primary w-100 py-1" href="https://github.com/lil2kki/Open-Geode-Index#how-to-install" target="_blank" rel="noopener">Download proxy mod for Geode Loader!</a></p>
            <div class="d-grid gap-2 mt-auto">
                <a class="btn btn-primary" href="/browse"><i class="bi bi-grid-3x3-gap me-2"></i>Browse mods</a>
                <a class="btn btn-outline-secondary" href="/submit"><i class="bi bi-plus-lg me-2"></i>Submit a mod</a>
            </div>
        </aside>
        <section class="col-lg-8 ps-lg-4 home-main">
            <div class="d-flex justify-content-between align-items-center mb-1 d-none">
                <h4 class="mb-0 d-none">Featured mods</h4>
                <a class="small d-none" href="/browse?featured=true">Browse</a>
            </div>
            <hr class="my-2 mb-3 d-none">
            <div id="home-featured" class="row g-2 d-none">
                <div class="col-12 text-secondary small d-none">Loading...</div>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <h4 class="mb-0">Recently updated</h4>
                <a class="small" href="/browse?sort=recently_updated">Browse</a>
            </div>
            <hr class="my-2 mb-3">
            <div id="home-recent" class="row g-2">
                <div class="col-12 text-secondary small">Loading...</div>
            </div>
        </section>
    </div>
    <script>
    (() => {
        const esc = v => { const d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; };
        const strip = v => { const d = document.createElement('div'); d.innerHTML = v || ''; return d.textContent || ''; };
        function card(m) {
            const name = m.versions?.[0]?.name || m.id || 'Unnamed';
            const desc = strip(m.versions?.[0]?.description || m.about || '');
            return `<div class="col-md-12"><a class="home-mod text-decoration-none text-body d-flex gap-3" href="/ui/mod/${encodeURIComponent(m.id)}"><img src="${esc(m.logo_url || '')}" alt="" data-ogi-fallback><div class="min-w-0"><div class="fw-semibold">${esc(name)}</div><div class="small text-secondary"><code>${esc(m.id)}</code></div><div class="small text-secondary mt-1" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${esc(desc)}</div><div class="small mt-2"><i class="bi bi-download"></i> ${Number(m.download_count || 0).toLocaleString()} · v${esc(m.versions?.[0]?.version || '?')}</div></div></a></div>`;
        }
        async function load(target, params) {
            const el = document.getElementById(target);
            try {
                const r = await fetch('/v1/mods?' + new URLSearchParams(params));
                const d = await window.ogiReadResponse(r);
                if (!r.ok || d.error) throw new Error(d.error || 'Request failed');
                const rows = d.payload?.data || [];
                el.innerHTML = rows.length ? rows.map(card).join('') : '<div class="col-12 text-secondary small">Nothing here yet.</div>';
            } catch (_) {
                el.innerHTML = '<div class="col-12 text-secondary small">Could not load mods.</div>';
            }
        }
        const featured = document.getElementById('home-featured');
        if (featured && !featured.classList.contains('d-none')) load('home-featured', {featured:'true',sort:'downloads',per_page:'4'});
        load('home-recent', {sort:'recently_updated',per_page:'3'});
    })();
    </script>
    <?php
    ui_footer();
}


function render_submit() {
    $user = current_user();
    $publish_flash = $_SESSION['ogi_publish_flash'] ?? null;
    unset($_SESSION['ogi_publish_flash']);
    ui_header('Submit a mod · Open Geode Index', SITE_DESCRIPTION);
    ?>
    <style>
        .submit-description { line-height: 1.65; }
        .submit-side { border-right:1px solid var(--bs-border-color); }
        @media (max-width:991.98px) { .submit-side { border-right:0; border-bottom:1px solid var(--bs-border-color); padding-bottom:1rem; } }
        .submit-description a { text-decoration: underline; text-underline-offset: 2px; }
        .submit-form .form-group { margin-bottom: 1rem; }
        .submit-form label { display: inline-block; margin-bottom: .4rem; font-size: .9rem; font-weight: 600; }
        .submit-form .form-control { min-height: 40px; }
        .submit-form [role="status"] { min-height: 1.25rem; }
    </style>

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <h2 class="h3 mb-1">Submit a mod</h2>
        </div>
        <a href="/browse" class="btn btn-dark btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Browse</a>
    </div>
    <hr class="mt-0 mb-4">

    <?php if (is_array($publish_flash) && !empty($publish_flash['message'])): ?>
        <?php $flash_type = in_array(($publish_flash['type'] ?? ''), ['success', 'warning', 'danger'], true) ? $publish_flash['type'] : 'info'; ?>
        <div class="alert alert-<?=$flash_type?> py-2" role="alert"><?=htmlspecialchars((string)$publish_flash['message'], ENT_QUOTES, 'UTF-8')?></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4 pe-lg-4 submit-side">
            <div class="submit-description text-body-secondary">
                <p>You can post <a data-bs-toggle="tooltip" data-bs-placement="top" title="Even reuploads, unauthorised ports and updates, Side-B mod versions, AI slop, cheats, exploits and experiments" style="cursor:help;" class="link-primary">anything</a> you want but malware, pls provide us valid GitHub Repository cuz logo loading form it (user/repo/HEAD/logo.png)</p>
                <p>You also can upload not your mods, but it would be sweet if you go to mod page and change developer displayname on real one instead you.</p>
                <p>
                If you are developer and ownership of your repository was taken pls <a target="_blank" rel="noopener" href="https://github.com/lil2kki/Open-Geode-Index/issues/new">send report here</a> so i give you access. 
                <br>You can also chat with me (<a href="https://open-geode.ir/messages?to=lil2kki">@lil2kki</a>) right on this website.
                </p>
            </div>
        </div>
        <div class="col-lg-8 ps-lg-4">
            <?php if (!$user): ?>
                <div class="alert alert-warning mb-0">Please <a href="/login?return=%2Fsubmit">sign in with GitHub</a> to submit mods.</div>
            <?php else: ?>
                <form method="post" id="post-mod-form" action="/v1/mods" class="submit-form">
                    <input type="hidden" name="csrf" value="<?=htmlspecialchars(CSRF_TOKEN, ENT_QUOTES)?>">
                    <div class="form-group">
                        <label for="repo" data-bs-toggle="tooltip" data-bs-placement="top" title="If the server cannot inspect the .geode archive, the index can read mod.json, README/about and changelog from this repository. A valid SHA-256 is still required for Geode downloads." style="cursor:help;">Repository (user/repo)</label>
                        <input id="repo" name="repo" class="form-control" placeholder="lil2kki/mod" required>
                    </div>
                    <div class="form-group">
                        <label for="download_link">Download link (.geode)</label>
                        <input id="download_link" name="download_link" class="form-control" type="url" placeholder="https://github.com/.../releases/download/vX.Y/file.geode" required>
                    </div>
                    <div id="post-mod-status" class="small text-body-secondary mb-2" role="status" aria-live="polite"></div>
                    <button type="submit" class="btn btn-primary px-4">Submit</button>
                </form>
                <?=asAPIReqForm('#post-mod-form')?>
            <?php endif; ?>
        </div>
    </div>
    <?php
    ui_footer();
}


function render_browse() {
    ui_header('Browse mods · Open Geode Index', 'Search and filter the Open Geode Index mod catalogue.');
    ?>
    <style>
        .highlight-search { background:#d29922 !important; color:#101820 !important; border-radius:2px; }
        .browse-toolbar { background:linear-gradient(150deg,#141d27,#111820); border:1px solid #303d49; border-radius:9px; padding:18px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
        .browse-toolbar .form-control,.browse-toolbar .form-select { background-color:#0c1219; }
        .browse-tags { border-top:1px solid var(--bs-border-color); padding-top:14px; }
        .tag-btn { font-size:.73rem; padding:5px 10px; border-radius:5px; border:1px solid #35414e; background:rgba(255,255,255,.018); color:#9aa6b2; cursor:pointer; transition:background .14s,border-color .14s,color .14s; text-transform:capitalize; }
        .tag-btn:hover { background:#202b36; border-color:#536170; color:var(--bs-body-color); filter:none; }
        .tag-btn.active { background:rgba(47,129,247,.16); color:#79c0ff; border-color:#2f81f7; }
        .browse-advanced { border-top:1px solid var(--bs-border-color); margin-top:14px; padding-top:12px; }
        .browse-advanced summary { cursor:pointer; user-select:none; display:flex; align-items:center; gap:9px; font-size:.86rem; font-weight:600; color:#9aa6b2; list-style:none; }
        .browse-advanced summary::-webkit-details-marker { display:none; }
        .browse-advanced summary::before { content:""; width:6px; height:6px; border-right:1px solid currentColor; border-bottom:1px solid currentColor; transform:rotate(-45deg); transition:transform .16s ease; }
        .browse-advanced[open] summary::before { transform:rotate(45deg); }
        .browse-advanced summary:hover { color:var(--bs-body-color); filter:none; }
        .mod-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        .mod-grid > .col-12 { min-width:0; width:auto; max-width:100%; padding:0; }
        .mod-grid > .empty-state, .mod-grid > .alert { grid-column:1 / -1; }
        .mod-card { position:relative; height:100%; min-height:174px; margin:0; border:1px solid #2b3742; border-radius:8px; background:#0f151c; transition:background-color .16s,border-color .16s,transform .16s; }
        .mod-card:hover { border-color:#536170; background:#151f29; filter:none; transform:translateY(-1px); }
        .mod-card > .d-flex { min-height:100%; }
        .mod-card h3 { font-size:1.08rem!important; line-height:1.3; }
        .mod-card code { color:#8b9aaa; font-size:.8rem; }
        .mod-card .text-secondary { color:#8b98a6!important; }
        .mod-logo-wrap { width:72px; height:72px; flex:0 0 72px; display:grid; place-items:center; border:1px solid rgba(255,255,255,.065); border-radius:8px; background:#0b1117; }
        .mod-logo-wrap img { max-width:62px; max-height:62px; object-fit:contain; border-radius:5px; }
        .mod-description { color:#9aa6b2; font-size:.86rem; line-height:1.5; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
        .mod-card .tags-row { display:flex; gap:5px; flex-wrap:wrap; margin-top:3px; text-transform:capitalize; }
        .mod-card .tags-row .tag-badge { font-size:.65rem; padding:3px 8px; border-radius:4px; background:#1b2631; color:#9aa6b2; }
        .mod-card .badge { font-size:.65rem; }
        .skeleton-card { min-height:174px; border:1px solid #293541; border-radius:8px; background:linear-gradient(100deg,#111820 25%,#1a2530 40%,#111820 60%); background-size:220% 100%; animation:ogi-shimmer 1.35s ease-in-out infinite; }
        @keyframes ogi-shimmer { to { background-position-x:-220%; } }
        .empty-state { text-align:center; padding:56px 20px; color:var(--bs-secondary-color); border:1px dashed #35414e; border-radius:9px; background:rgba(17,24,32,.5); }
        .empty-state .bi { color:#657383; }
        .pagination-bar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; padding-top:16px; margin-top:18px; border-top:1px solid var(--bs-border-color); }
        #mod-page-info { font-variant-numeric:tabular-nums; }
        #mod-prev-page,#mod-next-page { min-width:94px; }
        #mods-grid[aria-busy="true"] { cursor:progress; }
        @media (max-width:991.98px) { .mod-grid { grid-template-columns:minmax(0,1fr); } }
        @media (max-width:575.98px) { .browse-toolbar { padding:12px; } .mod-card { padding:12px !important; min-height:0; } .mod-logo-wrap { width:58px; height:58px; flex-basis:58px; } .mod-logo-wrap img { max-width:50px; max-height:50px; } .mod-card > .d-flex { gap:11px!important; } .mod-card .text-secondary.small { font-size:.75rem; } .mod-card .d-flex.flex-wrap.gap-3 { gap:.45rem .8rem!important; } }
        @media (prefers-reduced-motion:reduce) { .skeleton-card { animation:none; opacity:.65; } }
    </style>

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
        <div>
            <h2 class="h3 mb-1">Browse mods</h2>
            <p class="text-secondary small mb-0">Explore the archive, narrow the list, and find the right build for your setup.</p>
        </div>
        <a href="/submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Submit a mod</a>
    </div>

    <div class="browse-toolbar mb-3">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-lg-6">
                <input type="search" id="mod-search" class="form-control form-control-sm" placeholder="Search names, IDs, descriptions, tags, developers…" autocomplete="off" aria-label="Search mods">
            </div>
            <div class="col-6 col-md-5 col-lg-3">
                <select id="mod-sort" class="form-select form-select-sm" aria-label="Sort mods">
                    <option value="downloads" selected>Most downloaded</option>
                    <option value="downloads_asc">Least downloaded</option>
                    <option value="recently_updated">Recently updated</option>
                    <option value="recently_published">Recently published</option>
                    <option value="name">Name A–Z</option>
                    <option value="name_reverse">Name Z–A</option>
                    <option value="oldest">Oldest first</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-1">
                <select id="mod-perpage" class="form-select form-select-sm" aria-label="Mods per page">
                    <option value="6" selected>6</option>
                    <option value="8">8</option>
                    <option value="12">12</option>
                    <option value="24">24</option>
                    <option value="48">48</option>
                    <option value="96">96</option>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-2">
                <button id="mod-apply-filters" type="button" class="btn btn-primary btn-sm w-100">Apply filters</button>
            </div>
        </div>

        <div class="browse-tags mt-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span class="small fw-semibold text-secondary">Tags</span>
                <button id="mod-clear-tags" type="button" class="btn btn-sm btn-link link-secondary p-0" style="display:none;">Clear selected tags</button>
            </div>
            <div id="mod-tags-filter" class="d-flex flex-wrap gap-1">
                <span class="text-secondary small">Loading tags...</span>
            </div>
        </div>

        <details class="browse-advanced" id="advanced-filters-details">
            <summary>Advanced filters</summary>
            <div class="row g-2 mt-2" id="advanced-filters">
                <div class="col-sm-6 col-lg-3"><input id="filter-developer" class="form-control form-control-sm" placeholder="Developer username"></div>
                <div class="col-sm-6 col-lg-3"><input id="filter-version" class="form-control form-control-sm" placeholder="Version / release name"></div>
                <div class="col-sm-6 col-lg-3"><input id="filter-gd" class="form-control form-control-sm" placeholder="GD version, e.g. 2.2074"></div>
                <div class="col-sm-6 col-lg-3"><input id="filter-geode" class="form-control form-control-sm" placeholder="Geode version"></div>
                <div class="col-sm-6 col-lg-3"><select id="filter-platform" class="form-select form-select-sm"><option value="">Any platform</option><option value="windows">Windows</option><option value="mac">macOS</option><option value="ios">iOS</option><option value="android32">Android 32-bit</option><option value="android64">Android 64-bit</option></select></div>
                <div class="col-sm-6 col-lg-3"><select id="filter-tag-mode" class="form-select form-select-sm"><option value="all">Match all selected tags</option><option value="any">Match any selected tag</option></select></div>
                <div class="col-sm-6 col-lg-3"><input id="filter-min-downloads" type="number" min="0" class="form-control form-control-sm" placeholder="Minimum downloads"></div>
                <div class="col-sm-6 col-lg-3"><input id="filter-max-downloads" type="number" min="0" class="form-control form-control-sm" placeholder="Maximum downloads"></div>
                <div class="col-12 d-flex gap-3 flex-wrap small pt-1">
                    <label><input type="checkbox" id="filter-featured"> Featured only</label>
                    <label><input type="checkbox" id="filter-api"> Has API</label>
                    <label><input type="checkbox" id="filter-early-load"> Early load</label>
                    <label><input type="checkbox" id="filter-patching"> Requires patching</label>
                </div>
            </div>
        </details>
    </div>

    <div id="mods-container">
        <div class="mod-grid" id="mods-grid" aria-live="polite" aria-busy="true">
            <?php for ($i = 0; $i < 6; $i++): ?>
                <div class="skeleton-card"></div>
            <?php endfor; ?>
        </div>
        <div class="pagination-bar">
            <span class="page-info text-secondary small" id="mod-page-info">Loading...</span>
            <div class="d-flex gap-2">
                <button id="mod-prev-page" class="btn btn-sm btn-dark" disabled aria-label="Previous page">← Prev</button>
                <button id="mod-next-page" class="btn btn-sm btn-dark" disabled aria-label="Next page">Next →</button>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const state = { query: '', tags: [], sort: 'downloads', perPage: 6, page: 1, total: 0, data: [], loading: false, availableTags: [], filters: {} };
        let activeModsRequest = null;
        const grid = document.getElementById('mods-grid');
        const searchInput = document.getElementById('mod-search');
        const sortSelect = document.getElementById('mod-sort');
        const perPageSelect = document.getElementById('mod-perpage');
        const applyBtn = document.getElementById('mod-apply-filters');
        const prevBtn = document.getElementById('mod-prev-page');
        const nextBtn = document.getElementById('mod-next-page');
        const pageInfo = document.getElementById('mod-page-info');
        const tagsContainer = document.getElementById('mod-tags-filter');
        const clearTagsBtn = document.getElementById('mod-clear-tags');
        const statTotal = document.getElementById('stat-total-mods');

        function esc(str) { if (!str) return ''; const d = document.createElement('div'); d.textContent = str; return d.innerHTML; }
        function strip(html) { if (!html) return ''; const d = document.createElement('div'); d.innerHTML = html; return d.textContent || ''; }

        function buildUrl() {
            const p = new URLSearchParams();
            if (state.query) p.set('query', state.query);
            if (state.tags.length) p.set('tags', state.tags.join(','));
            if (state.sort) p.set('sort', state.sort);
            Object.entries(state.filters).forEach(([key, value]) => { if (value !== '' && value !== false && value !== null && value !== undefined) p.set(key, value === true ? 'true' : value); });
            p.set('per_page', state.perPage);
            p.set('page', state.page);
            return '/v1/mods?' + p.toString();
        }

        function renderSkeletons() { grid.innerHTML = Array.from({length:6}, () => `<div class="skeleton-card"></div>`).join(''); }

        function renderMods(mods) {
            if (!mods || mods.length === 0) { grid.innerHTML = `<div class="col-12 empty-state"><i class="bi bi-search fs-1 d-block mb-2"></i><p>No mods match these filters.</p><button class="btn btn-sm btn-dark" id="reset-empty-filters">Reset filters</button></div>`; document.getElementById('reset-empty-filters')?.addEventListener('click', resetFilters); return; }
            let html = '';
            for (const m of mods) {
                const name = m.versions?.[0]?.name || m.id || 'Unnamed';
                const desc = m.versions?.[0]?.description || m.about || '';
                const logo = m.logo_url || '';
                const downloads = Number(m.download_count || 0).toLocaleString();
                const tags = (m.tags || []).slice(0, 5);
                const modId = m.id || '';
                const version = m.versions?.[0]?.version || 'Unknown';
                const authors = (m.developers || []).slice(0, 2).map(d => d.display_name || d.username).join(', ');
                const updated = m.updated_at ? new Date(m.updated_at).toLocaleDateString() : 'Unknown';
                html += `<div class="col-12"><a class="card mod-card h-100 p-3 text-decoration-none text-body" href="/ui/mod/${encodeURIComponent(modId)}">
                    <div class="d-flex gap-3 align-items-start">
                        <div class="mod-logo-wrap"><img src="${esc(logo)}" alt="" data-ogi-fallback></div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap align-items-center gap-2"><h3 class="m-0 fs-4">${esc(name)}</h3>${m.featured ? '<span class="badge text-bg-warning">Featured</span>' : ''}</div>
                            <div class="small text-secondary mb-2"><code>${esc(modId)}</code>${authors ? ' · by ' + esc(authors) : ''}</div>
                            <p class="mod-description mb-2">${esc(strip(desc))}</p>
                            <div class="tags-row">${tags.map(t=>`<span class="tag-badge">${esc(t)}</span>`).join('')}</div>
                            <div class="d-flex flex-wrap gap-3 small text-secondary mt-2"><span><i class="bi bi-download"></i> ${downloads} downloads</span><span><i class="bi bi-box"></i> v${esc(version)}</span><span><i class="bi bi-clock"></i> Updated ${esc(updated)}</span><span><i class="bi bi-layers"></i> ${(m.versions || []).length} versions</span></div>
                        </div>
                        <i class="bi bi-chevron-right text-secondary mt-2"></i>
                    </div>
                </a></div>`;
            }
            grid.innerHTML = html;
        }

        function updatePagination() {
            const totalPages = Math.ceil(state.total / state.perPage) || 1;
            pageInfo.textContent = `Showing ${state.data.length} of ${state.total} mods · Page ${state.page} of ${totalPages}`;
            prevBtn.disabled = state.page <= 1 || state.total === 0;
            nextBtn.disabled = state.page >= totalPages || state.total === 0;
            if (statTotal) statTotal.textContent = state.total;
        }

        async function fetchAvailableTags() {
            try {
                const r = await fetch('/v1/detailed-tags');
                if (!r.ok) return;
                const d = await window.ogiReadResponse(r);
                if (d.error) return;
                state.availableTags = d.payload || [];
                renderTagButtons();
            } catch (e) { tagsContainer.innerHTML = '<span class="text-danger small">Tags unavailable.</span>'; }
        }

        function renderTagButtons() {
            if (!state.availableTags.length) { tagsContainer.innerHTML = '<span class="text-secondary small">No tags available.</span>'; return; }
            let html = '';
            for (const t of state.availableTags) {
                const name = typeof t === 'string' ? t : (t.name || t.display_name || '');
                if (!name) continue;
                const active = state.tags.includes(name) ? 'active' : '';
                html += `<button type="button" class="tag-btn ${active}" data-tag="${esc(name)}" aria-pressed="${active ? 'true' : 'false'}">${esc(name)}</button>`;
            }
            tagsContainer.innerHTML = html;
            clearTagsBtn.style.display = state.tags.length ? 'inline-block' : 'none';
            tagsContainer.querySelectorAll('.tag-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const tag = this.dataset.tag;
                    const idx = state.tags.indexOf(tag);
                    if (idx >= 0) state.tags.splice(idx, 1); else state.tags.push(tag);
                    state.page = 1; updateUrl(); fetchMods();
                });
            });
        }

        async function fetchMods() {
            if (activeModsRequest) activeModsRequest.abort();
            const controller = new AbortController();
            activeModsRequest = controller;
            state.loading = true;
            grid.setAttribute('aria-busy', 'true');
            renderSkeletons();
            applyBtn.disabled = true;
            try {
                const resp = await fetch(buildUrl(), { signal: controller.signal });
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                const data = await window.ogiReadResponse(resp);
                if (data.error) throw new Error(data.error);
                if (activeModsRequest !== controller) return;
                state.total = data.payload?.count ?? 0;
                state.data = data.payload?.data || [];
                renderMods(state.data);
                updatePagination();
                renderTagButtons();
            } catch (err) {
                if (err.name === 'AbortError') return;
                if (activeModsRequest !== controller) return;
                grid.innerHTML = `<div class="alert alert-danger text-center" role="alert"><div class="mb-2">Could not load the catalogue.</div><button class="btn btn-sm btn-outline-danger" id="retry-load-mods" type="button">Try again</button></div>`;
                document.getElementById('retry-load-mods')?.addEventListener('click', fetchMods);
                pageInfo.textContent = 'Error loading mods';
            } finally {
                if (activeModsRequest === controller) {
                    activeModsRequest = null;
                    state.loading = false;
                    grid.removeAttribute('aria-busy');
                    applyBtn.disabled = false;
                }
            }
        }

        function updateUrl() {
            const p = new URLSearchParams();
            if (state.query) p.set('query', state.query);
            if (state.tags.length) p.set('tags', state.tags.join(','));
            if (state.sort && state.sort !== 'downloads') p.set('sort', state.sort);
            Object.entries(state.filters).forEach(([key, value]) => { if (value !== '' && value !== false && value !== null && value !== undefined) p.set(key, value === true ? 'true' : value); });
            if (state.perPage && state.perPage !== 6) p.set('per_page', state.perPage);
            if (state.page > 1) p.set('page', state.page);
            window.history.replaceState({}, '', window.location.pathname + (p.toString() ? '?' + p.toString() : ''));
        }

        function loadFromUrl() {
            const p = new URLSearchParams(window.location.search);
            if (p.get('query')) { state.query = p.get('query'); searchInput.value = state.query; }
            if (p.get('tags')) state.tags = p.get('tags').split(',').filter(Boolean);
            if (p.get('sort') && ['downloads','downloads_asc','recently_updated','recently_published','name','name_reverse','oldest'].includes(p.get('sort'))) { state.sort = p.get('sort'); sortSelect.value = state.sort; }
            ['developer','version','tag_mode','gd','platform','geode','min_downloads','max_downloads'].forEach(key => { if (p.has(key)) state.filters[key] = p.get(key); });
            ['featured','api','early_load','requires_patching'].forEach(key => { if (p.get(key) === 'true') state.filters[key] = true; });
            Object.entries({'developer':'filter-developer','version':'filter-version','tag_mode':'filter-tag-mode','gd':'filter-gd','platform':'filter-platform','geode':'filter-geode','min_downloads':'filter-min-downloads','max_downloads':'filter-max-downloads','featured':'filter-featured','api':'filter-api','early_load':'filter-early-load','requires_patching':'filter-patching'}).forEach(([key,id]) => { const el = document.getElementById(id); if (el && state.filters[key] !== undefined) { if (el.type === 'checkbox') el.checked = !!state.filters[key]; else el.value = state.filters[key]; } });
            if (Object.keys(state.filters).length) document.getElementById('advanced-filters-details').open = true;
            if ([6,8,12,24,48,96].includes(parseInt(p.get('per_page'), 10))) { state.perPage = parseInt(p.get('per_page'), 10); perPageSelect.value = state.perPage; }
            if (parseInt(p.get('page'), 10) > 0) state.page = parseInt(p.get('page'), 10);
        }

        function readAdvancedFilters() {
            state.filters = {
                developer: document.getElementById('filter-developer').value.trim(),
                version: document.getElementById('filter-version').value.trim(),
                tag_mode: document.getElementById('filter-tag-mode').value,
                gd: document.getElementById('filter-gd').value.trim(),
                platform: document.getElementById('filter-platform').value,
                geode: document.getElementById('filter-geode').value.trim(),
                min_downloads: document.getElementById('filter-min-downloads').value,
                max_downloads: document.getElementById('filter-max-downloads').value,
                featured: document.getElementById('filter-featured').checked,
                api: document.getElementById('filter-api').checked,
                early_load: document.getElementById('filter-early-load').checked,
                requires_patching: document.getElementById('filter-patching').checked
            };
            Object.keys(state.filters).forEach(key => { if (state.filters[key] === '' || state.filters[key] === false || (key === 'tag_mode' && state.filters[key] === 'all' && state.tags.length === 0)) delete state.filters[key]; });
        }
        function resetFilters() {
            state.query = ''; state.tags = []; state.filters = {}; state.sort = 'downloads'; state.perPage = 6; state.page = 1;
            searchInput.value = ''; sortSelect.value = state.sort; perPageSelect.value = '6';
            document.querySelectorAll('#advanced-filters input').forEach(el => { if (el.type === 'checkbox') el.checked = false; else el.value = ''; });
            document.getElementById('filter-platform').value = '';
            document.getElementById('filter-tag-mode').value = 'all';
            updateUrl(); renderTagButtons(); fetchMods();
        }
        function applyFilters() {
            state.query = searchInput.value.trim();
            state.sort = sortSelect.value;
            state.perPage = parseInt(perPageSelect.value, 10) || 6;
            readAdvancedFilters();
            state.page = 1; updateUrl(); fetchMods();
        }

        async function init() {
            loadFromUrl();
            await fetchAvailableTags();
            await fetchMods();
            searchInput.addEventListener('keydown', e => { if (e.key === 'Enter') applyFilters(); });
            applyBtn.addEventListener('click', applyFilters);
            sortSelect.addEventListener('change', function() { state.sort = this.value; state.page = 1; updateUrl(); fetchMods(); });
            perPageSelect.addEventListener('change', function() { state.perPage = parseInt(this.value, 10) || 6; state.page = 1; updateUrl(); fetchMods(); });
            prevBtn.addEventListener('click', function() { if (state.page > 1) { state.page--; updateUrl(); fetchMods(); } });
            nextBtn.addEventListener('click', function() { const t = Math.ceil(state.total / state.perPage) || 1; if (state.page < t) { state.page++; updateUrl(); fetchMods(); } });
            clearTagsBtn.addEventListener('click', function() { state.tags = []; state.page = 1; updateUrl(); fetchMods(); renderTagButtons(); });
            document.querySelectorAll('#advanced-filters input, #advanced-filters select').forEach(el => { if (el.type === 'checkbox') el.addEventListener('change', applyFilters); else el.addEventListener('keydown', e => { if (e.key === 'Enter') applyFilters(); }); });
        }
        init();
    })();
    </script>
    <?php
    ui_footer();
}


function render_mod_page($id) {
    $mods = db_read('mods.php') ?: [];
    $mod = null;
    foreach ($mods as $m) if ($m['id'] === $id) { $mod = $m; break; }
    $user = current_user();
    $is_admin = is_admin();

    if (!$mod) {
        http_response_code(404);
        echo "<script>window.location.replace('https://geode-sdk.org/mods/" . htmlspecialchars($id, ENT_QUOTES) . "');</script>";
        exit;
    }

    ui_header(
        ($mod['versions'][0]['name'] ?? $mod['id']) . ' on Open Geode Index',
        $mod['versions'][0]['description'] ?? '',
        $mod['logo_url'] ?? ''
    );

    if ((empty($mod['about']) || !empty($mod['prefer_github_info'])) && !empty($mod['repo'])) {
        $text = fetch_github_raw_text($mod['repo'], 'README.md');
        if ($text === null) $text = fetch_github_raw_text($mod['repo'], 'about.md');
        if ($text !== null) $mod['about'] = $text;
    }

    $owner_allowed = is_admin();
    if (!$owner_allowed && $user) {
        foreach ($mod['developers'] as $dev) if (!empty($dev['username']) && $dev['username'] === $user && !empty($dev['is_owner'])) { $owner_allowed = true; break; }
    }

    $owner_display = '';
    foreach ($mod['developers'] as $d) if (!empty($d['is_owner'])) { $owner_display = $d['display_name'] ?? ($d['username'] ?? ''); break; }
    ?>
<style>
    .mod-developer-list{display:flex;flex-direction:column;}
    .mod-developer-row{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--bs-border-color);min-width:0;}
    .mod-developer-row:first-child{border-top:1px solid var(--bs-border-color);}
    .mod-developer-row .dev-avatar{width:32px;height:32px;flex:0 0 32px;object-fit:cover;border-radius:6px;background:#21262d;}
    .mod-developer-name{min-width:0;overflow-wrap:anywhere;line-height:1.35;}
    .mod-developer-name a:hover{text-decoration:underline!important;}
    .mod-developer-role{font-size:.75rem;color:var(--bs-secondary-color);white-space:nowrap;}
    .mod-fact { border:1px solid var(--bs-border-color);border-radius:6px;padding:10px; }
    .tab-content { min-height:0; max-height: 45vh; overflow-y: auto; padding-right:0; line-height:1.6; }
    .mod-heading { display:flex; gap:16px; align-items:flex-start; }
    .mod-identity { width:112px; flex:0 0 112px; text-align:center; }
    .mod-identity img { max-width:100%; max-height:96px; object-fit:contain; }
    .mod-main-title { min-width:0; overflow-wrap:anywhere; }
    .mod-stat { border-radius:6px;background:#161b22;border:1px solid var(--bs-border-color); }
    .mod-tag { display:inline-block; font-size:.72rem; padding:3px 8px; border-radius:4px; background:var(--bs-secondary-bg); color:var(--bs-secondary-color); text-transform:capitalize; margin:0 3px 5px 0; }
    .mod-version-list { max-height: 182px; overflow-y: auto; }
    .mod-sidebar .card { border-radius:6px; background:#0d1117; }
    .mod-developers-heading{min-height:34px;line-height:1.2;margin-top:1.25rem!important;padding-bottom:8px;border-bottom:1px solid var(--bs-border-color);}
    .mod-developers-heading h5{font-size:1rem;font-weight:600;line-height:1.2;}
    .owner-manage-btn{align-self:center;margin:0;padding:4px 10px;font-size:.8rem;white-space:nowrap;}
    .mod-vote{display:flex;justify-content:center;gap:5px;margin-top:8px;width:100%;}
    .mod-vote-button{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-width:48px;padding:5px 9px;border:1px solid #30363d;border-radius:6px;background:#161b22;color:var(--bs-secondary-color);font-size:.82rem;line-height:1.2;}
    .mod-vote-button:hover{background:#21262d;border-color:#8b949e;color:var(--bs-body-color);}
    .mod-vote-button.is-like{color:#3fb950;border-color:#238636;background:rgba(35,134,54,.10);}
    .mod-vote-button.is-dislike{color:#f85149;border-color:#da3633;background:rgba(218,54,51,.10);}
    .mod-vote-button:disabled{opacity:.55;cursor:wait;}
    .mod-vote-button i{font-size:.9rem;}
    @media (max-width:575.98px){.mod-vote-button{min-width:42px;padding:5px 7px;}}
    @media (max-width:575.98px) { .mod-heading { gap:12px; } .mod-identity { width:76px; flex-basis:76px; } .mod-identity img { max-height:76px; } }
</style>

<script>window.__CSRF__ = <?=json_encode(CSRF_TOKEN)?>;</script>

<div class="row g-4 align-items-start">
  <div class="col-lg-8">
    <div class="mod-heading">
        <div class="mod-identity">
            <img src="<?=htmlspecialchars((string)($mod['logo_url'] ?? ''), ENT_QUOTES, 'UTF-8')?>" alt="Mod logo" data-ogi-fallback>
            <?php $mod_vote = mod_vote_summary((string)$mod['id']); ?>
            <div class="mod-vote" data-mod-vote data-mod-id="<?=htmlspecialchars((string)$mod['id'], ENT_QUOTES)?>" data-csrf="<?=htmlspecialchars(CSRF_TOKEN, ENT_QUOTES)?>">
                <button type="button" class="mod-vote-button <?=($mod_vote['my_vote'] ?? null) === 'like' ? 'is-active is-like' : ''?>" data-vote="like" aria-pressed="<?=($mod_vote['my_vote'] ?? null) === 'like' ? 'true' : 'false'?>" title="Like this mod"><i class="bi bi-hand-thumbs-up<?=($mod_vote['my_vote'] ?? null) === 'like' ? '-fill' : ''?>"></i><span data-vote-count="likes"><?=number_format((int)$mod_vote['likes'])?></span></button>
                <button type="button" class="mod-vote-button <?=($mod_vote['my_vote'] ?? null) === 'dislike' ? 'is-active is-dislike' : ''?>" data-vote="dislike" aria-pressed="<?=($mod_vote['my_vote'] ?? null) === 'dislike' ? 'true' : 'false'?>" title="Dislike this mod"><i class="bi bi-hand-thumbs-down<?=($mod_vote['my_vote'] ?? null) === 'dislike' ? '-fill' : ''?>"></i><span data-vote-count="dislikes"><?=number_format((int)$mod_vote['dislikes'])?></span></button>
            </div>
        </div>
        <div class="mod-main-title flex-grow-1">
            <h2 class="h3 m-0"><?=htmlspecialchars($mod['versions'][0]['name'] ?? $mod['id'])?></h2>
            <?php $author_names = []; foreach ((array)($mod['developers'] ?? []) as $author) if (!empty($author['username'])) $author_names[] = (string)$author['username']; $author_names = array_values(array_unique($author_names)); ?>
            <?php if ($author_names): ?><div class="small text-body-tertiary mb-1">By: <?php foreach ($author_names as $author_index => $author_name): ?><?= $author_index ? ', ' : '' ?><a class="link-secondary" href="/ui/user/<?=rawurlencode($author_name)?>"><?=htmlspecialchars($author_name)?></a><?php endforeach; ?></div><?php endif; ?>
            <?php if (!empty($mod['versions'][0]['description'])): ?>
                <p class="text-body-secondary mb-0 mt-1"><?=htmlspecialchars($mod['versions'][0]['description'])?></p>
            <?php endif; ?>
            <?php if (!empty($mod['tags']) && is_array($mod['tags'])): ?>
                <?php foreach ($mod['tags'] as $tag): ?>
                    <span class="mod-tag"><?=htmlspecialchars($tag)?></span>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-2 mt-1 mb-2">
        <div class="col-6 col-lg-3"><div class="card mod-stat p-2 h-100"><div class="small text-secondary">Total downloads</div><div class="fs-5 fw-semibold"><i class="bi bi-download me-1"></i><?=number_format((int)($mod['download_count'] ?? 0))?></div></div></div>
        <div class="col-6 col-lg-3"><div class="card mod-stat p-2 h-100"><div class="small text-secondary">Releases</div><div class="fs-5 fw-semibold"><i class="bi bi-box-seam me-1"></i><?=count((array)($mod['versions'] ?? []))?></div></div></div>
        <div class="col-6 col-lg-3"><div class="card mod-stat p-2 h-100"><div class="small text-secondary">Published</div><div class="fw-semibold"><?=htmlspecialchars(!empty($mod['created_at']) ? date('M j, Y', strtotime($mod['created_at'])) : 'Unknown')?></div></div></div>
        <div class="col-6 col-lg-3"><div class="card mod-stat p-2 h-100"><div class="small text-secondary">Last updated</div><div class="fw-semibold"><?=htmlspecialchars(!empty($mod['updated_at']) ? date('M j, Y', strtotime($mod['updated_at'])) : 'Unknown')?></div></div></div>
    </div>
    <div class="d-flex flex-wrap gap-2 mb-2 small">
        <?php if (!empty($mod['repository'])): ?><a class="btn btn-sm btn-dark" href="<?=htmlspecialchars($mod['repository'], ENT_QUOTES)?>" target="_blank" rel="noopener"><i class="bi bi-github me-1"></i>Source repository</a><?php endif; ?>
        <?php if (!empty($mod['links']) && is_array($mod['links'])): foreach ($mod['links'] as $link_name => $link_url): if (is_string($link_url) && filter_var($link_url, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($link_url, PHP_URL_SCHEME)), ['http','https'], true)): ?><a class="btn btn-sm btn-dark" href="<?=htmlspecialchars($link_url, ENT_QUOTES)?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?=htmlspecialchars(is_string($link_name) ? $link_name : 'External link')?></a><?php endif; endforeach; endif; ?>
    </div>

    <ul class="nav nav-underline mx-0 mt-3 mb-2">
        <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#about" role="tab">About</a></li>
        <li class="nav-item"><a class="nav-link <?php if (empty($mod['changelog'])): ?>disabled<?php endif; ?>" data-bs-toggle="tab" href="#changelog" role="tab">Changelog</a></li>
    </ul>

    <div class="tab-content mt-1">
        <div class="tab-pane active" id="about"><div class="mb-0"><?=md($mod['about'] ?? '')?></div></div>
        <?php if (!empty($mod['changelog'])): ?>
            <div class="tab-pane" id="changelog"><div class="mb-0"><?=md($mod['changelog'])?></div></div>
        <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4 mod-sidebar">
    <div class="card p-3 mb-3">
        <h5 class="h6 mb-2">Package information</h5>
        <div class="small d-flex justify-content-between gap-2 py-1"><span class="text-secondary">Mod ID</span><code><?=htmlspecialchars($mod['id'])?></code></div>
        <div class="small d-flex justify-content-between gap-2 py-1"><span class="text-secondary">Metadata source</span><span><?=htmlspecialchars(($mod['metadata_source'] ?? '') === 'github_repository' ? 'GitHub repository' : 'Geode package')?></span></div>
        <div class="small d-flex justify-content-between gap-2 py-1"><span class="text-secondary">Submitted by</span><?php if (!empty($mod['submitted_by'])): ?><a href="/ui/user/<?=rawurlencode($mod['submitted_by'])?>"><?=htmlspecialchars($mod['submitted_by'])?></a><?php else: ?><span>Unknown</span><?php endif; ?></div>
        <?php if (!empty($mod['repository'])): ?><div class="small d-flex justify-content-between gap-2 py-1"><span class="text-secondary">Repository</span><a href="<?=htmlspecialchars($mod['repository'], ENT_QUOTES)?>" target="_blank" rel="noopener">Open GitHub <i class="bi bi-box-arrow-up-right"></i></a></div><?php endif; ?>
        <?php if (!empty($mod['metadata_warning'])): ?><div class="alert alert-warning small py-2 mt-2 mb-0"><?=htmlspecialchars($mod['metadata_warning'])?></div><?php endif; ?>
    </div>
    <hr>
    <h4 class="mt-2">Versions</h4>
    <ul class="list-group mb-2 mod-version-list">
      <?php foreach ($mod['versions'] as $v): ?>
        <li class="list-group-item">
          <div class="d-flex justify-content-between align-items-center gap-2"><div><strong><?=htmlspecialchars($v['version'])?></strong><?php if (!empty($v['status'])): ?> <span class="badge text-bg-secondary"><?=htmlspecialchars($v['status'])?></span><?php endif; ?></div><div class="d-flex align-items-center gap-2"><span class="small text-secondary"><i class="bi bi-download"></i> <?=number_format((int)($v['download_count'] ?? 0))?></span><a class="btn btn-sm btn-success" href="/v1/mods/<?=urlencode($mod['id'])?>/versions/<?=urlencode($v['version'])?>/download">Download</a></div></div>
          <div class="small text-secondary mt-2 d-flex flex-wrap gap-2">
            <?php if (!empty($v['geode'])): ?><span><i class="bi bi-box"></i> Geode <?=htmlspecialchars(is_scalar($v['geode']) ? (string)$v['geode'] : json_encode($v['geode']))?></span><?php endif; ?>
            <?php if (!empty($v['gd'])): ?><span><i class="bi bi-controller"></i> GD <?php if (is_array($v['gd'])): ?><?php $gd_parts = []; foreach ($v['gd'] as $platform_name => $gd_version) if (is_scalar($gd_version) && trim((string)$gd_version) !== '') $gd_parts[] = $platform_name . ': ' . $gd_version; ?><?=htmlspecialchars(implode(' · ', $gd_parts) ?: 'Platform-specific')?><?php else: ?><?=htmlspecialchars((string)$v['gd'])?><?php endif; ?></span><?php endif; ?>
            <?php if (!empty($v['api'])): ?><span class="badge text-bg-info">API</span><?php endif; ?>
            <?php if (!empty($v['early_load'])): ?><span class="badge text-bg-warning">Early load</span><?php endif; ?>
            <?php if (!empty($v['requires_patching'])): ?><span class="badge text-bg-danger">Requires patching</span><?php endif; ?>
          </div>
          <?php if (!empty($v['description'])): ?><div class="small mt-2"><?=htmlspecialchars($v['description'])?></div><?php endif; ?>
          <?php if (!empty($v['hash'])): ?><details class="mt-2 small"><summary class="text-secondary">Package SHA-256</summary><div class="d-flex gap-2 align-items-start mt-1"><code class="text-break"><?=htmlspecialchars($v['hash'])?></code><button type="button" class="btn btn-sm btn-dark py-0 copy-hash" data-hash="<?=htmlspecialchars($v['hash'], ENT_QUOTES)?>">Copy</button></div></details><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>

    <div class="mod-developers-heading d-flex justify-content-between align-items-center gap-2 mb-2">
      <h5 class="mb-0">Developers</h5>
      <?php if ($owner_allowed): ?><button type="button" class="btn btn-sm btn-outline-secondary owner-manage-btn flex-shrink-0" data-bs-toggle="modal" data-bs-target="#mod-owner-modal"><i class="bi bi-pencil me-1"></i>Manage</button><?php endif; ?>
    </div>
    <div class="mod-developer-list">
      <?php foreach ((array)($mod['developers'] ?? []) as $d): ?>
        <?php $dev_username = (string)($d['username'] ?? ''); $dev_name = (string)($d['display_name'] ?? $dev_username); $dev_role = (string)($d['role'] ?? (!empty($d['is_owner']) ? 'Owner' : 'Developer')); ?>
        <div class="mod-developer-row">
          <img src="https://github.com/<?=rawurlencode($dev_username)?>.png" class="dev-avatar" alt="" loading="lazy" data-ogi-fallback>
          <div class="mod-developer-name flex-grow-1">
            <a href="/ui/user/<?=rawurlencode($dev_username)?>" class="link-body-emphasis text-decoration-none"><?=htmlspecialchars($dev_name)?></a>
            <div class="small text-secondary">@<?=htmlspecialchars($dev_username)?></div>
          </div>
          <span class="mod-developer-role"><?=htmlspecialchars($dev_role)?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($owner_allowed): ?>
    <div class="modal fade mod-owner-modal" id="mod-owner-modal" tabindex="-1" aria-labelledby="mod-owner-title" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <div>
              <h5 class="modal-title" id="mod-owner-title">Edit mod</h5>
              <div class="small text-secondary mt-1"><?=htmlspecialchars($mod['id'])?></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <p class="small text-secondary mb-3">Manage collaborators and update the information shown on this mod page.</p>
            <div class="row g-4">
              <section class="col-lg-5 owner-team-section">
                <div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0">Collaborators</h6><span class="small text-secondary"><?=count((array)($mod['developers'] ?? []))?> total</span></div>
                <div class="owner-team-list mb-3">
                  <?php foreach ((array)($mod['developers'] ?? []) as $d): ?>
                    <div class="owner-team-item d-flex align-items-center gap-2">
                      <img src="https://github.com/<?=rawurlencode((string)($d['username'] ?? ''))?>.png" alt="" loading="lazy">
                      <div class="min-w-0 flex-grow-1"><a class="text-body text-decoration-none fw-semibold" href="/ui/user/<?=rawurlencode((string)($d['username'] ?? ''))?>"><?=htmlspecialchars((string)($d['display_name'] ?? $d['username'] ?? 'Unknown'))?></a><div class="small text-secondary">@<?=htmlspecialchars((string)($d['username'] ?? ''))?> · <?=htmlspecialchars((string)($d['role'] ?? (!empty($d['is_owner']) ? 'Owner' : 'Developer')))?></div></div>
                      <button type="button" class="btn btn-sm btn-outline-danger" data-remove-developer="<?=htmlspecialchars((string)($d['username'] ?? ''), ENT_QUOTES)?>" aria-label="Remove developer"><i class="bi bi-x-lg"></i></button>
                    </div>
                  <?php endforeach; ?>
                </div>
                <form id="mod-dev-form" class="owner-add-form">
                  <label class="form-label small" for="owner-dev-username">Add developer</label>
                  <input id="owner-dev-username" name="username" class="form-control form-control-sm mb-2" placeholder="GitHub username" required maxlength="39" autocomplete="off">
                  <select name="role" class="form-select form-select-sm mb-2"><option value="Developer">Developer</option><option value="Owner">Owner</option><option value="Porter">Porter</option><option value="Contributor">Contributor</option></select>
                  <button class="btn btn-sm btn-outline-secondary" type="submit">Add developer</button>
                  <div class="small mt-2" id="mod-dev-status" role="status"></div>
                </form>
              </section>
              <section class="col-lg-7">
                <h6 class="owner-section-heading">Mod details</h6>
                <form id="mod-update-form" method="post" action="/v1/mods/<?=urlencode($mod['id'])?>">
                  <input type="hidden" name="csrf" value="<?=htmlspecialchars(CSRF_TOKEN, ENT_QUOTES)?>">
                  <div class="row g-2">
                    <div class="col-md-6"><label class="form-label small">Tags (comma separated)</label><input name="tags" class="form-control form-control-sm" value="<?=htmlspecialchars(implode(', ', $mod['tags'] ?? []))?>" placeholder="utility, library, fun"></div>
                    <div class="col-md-6"><label class="form-label small">Text source</label><select name="prefer_github_info" class="form-select form-select-sm"><option value="0" <?=empty($mod['prefer_github_info']) ? 'selected' : ''?>>From .geode file</option><option value="1" <?=!empty($mod['prefer_github_info']) ? 'selected' : ''?>>From GitHub Repository</option></select></div>
                    <div class="col-md-6"><label class="form-label small">Owner display name</label><input name="owner_display_name" class="form-control form-control-sm" value="<?=htmlspecialchars($owner_display)?>"></div>
                    <div class="col-md-6"><label class="form-label small">Logo URL</label><input name="logo_url" class="form-control form-control-sm" value="<?=htmlspecialchars($mod['logo_url'] ?? '')?>"></div>
                    <div class="col-12">
                      <div class="owner-md-editor" data-owner-md-editor>
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2"><label class="form-label small mb-0">About / page text</label><div class="btn-group btn-group-sm" role="group" aria-label="About editor mode"><button type="button" class="btn btn-outline-secondary active" data-md-mode="write"><i class="bi bi-pencil me-1"></i>Write</button><button type="button" class="btn btn-outline-secondary" data-md-mode="preview"><i class="bi bi-eye me-1"></i>Preview</button></div></div>
                        <textarea name="about" class="form-control form-control-sm" rows="7" data-md-input><?=htmlspecialchars($mod['about'] ?? '')?></textarea>
                        <div class="owner-md-preview d-none" data-md-preview aria-live="polite"></div>
                        <div class="form-text">Geode Markdown supported.</div>
                      </div>
                    </div>
                    <div class="col-12">
                      <div class="owner-md-editor" data-owner-md-editor>
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2"><label class="form-label small mb-0">Changelog</label><div class="btn-group btn-group-sm" role="group" aria-label="Changelog editor mode"><button type="button" class="btn btn-outline-secondary active" data-md-mode="write"><i class="bi bi-pencil me-1"></i>Write</button><button type="button" class="btn btn-outline-secondary" data-md-mode="preview"><i class="bi bi-eye me-1"></i>Preview</button></div></div>
                        <textarea name="changelog" class="form-control form-control-sm" rows="5" data-md-input><?=htmlspecialchars($mod['changelog'] ?? '')?></textarea>
                        <div class="owner-md-preview d-none" data-md-preview aria-live="polite"></div>
                      </div>
                    </div>
                    <div class="col-md-7"><label class="form-label small">New version download link</label><input name="download_link" class="form-control form-control-sm" placeholder="https://..."></div>
                    <div class="col-md-5 d-flex align-items-end"><div class="form-check mb-2"><input type="checkbox" id="refresh_metadata" name="refresh_metadata" value="1" class="form-check-input"><label for="refresh_metadata" class="form-check-label small">Re-sync from .geode</label></div></div>
                    <div class="col-12 d-flex justify-content-end"><button class="btn btn-primary btn-sm px-3" type="submit">Save changes</button></div>
                  </div>
                </form>
                <?=asAPIReqForm('#mod-update-form')?>
              </section>
            </div>
          </div>
          <div class="modal-footer d-flex justify-content-between">
            <form id="mod-delete-form" method="post" action="/v1/mods/<?=urlencode($mod['id'])?>" class="me-auto">
              <input type="hidden" name="_method" value="DELETE"><input type="hidden" name="csrf" value="<?=htmlspecialchars(CSRF_TOKEN, ENT_QUOTES)?>">
              <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash3 me-1"></i>Delete mod</button>
            </form>
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>
    <style>
      .mod-owner-modal .modal-dialog{max-width:1040px;}
      .mod-owner-modal .modal-content{background:#0d1117;border:1px solid #30363d;border-radius:6px;box-shadow:0 12px 32px rgba(1,4,9,.45);}
      .mod-owner-modal .modal-header,.mod-owner-modal .modal-footer{background:#161b22;border-color:#30363d;padding:14px 18px;}
      .mod-owner-modal .modal-header{border-radius:6px 6px 0 0;}
      .mod-owner-modal .modal-footer{border-radius:0 0 6px 6px;}
      .mod-owner-modal .modal-title{font-size:1rem;font-weight:600;}
      .mod-owner-modal .modal-body{padding:20px;}
      .owner-section-heading{font-size:.95rem;font-weight:600;padding-bottom:9px;margin:0 0 14px;border-bottom:1px solid #30363d;}
      .owner-team-list{overflow:visible;padding-right:0;}
      .owner-team-item{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid #21262d;}
      .owner-team-item:first-child{border-top:1px solid #21262d;}
      .owner-team-item img{width:32px;height:32px;object-fit:cover;flex:0 0 32px;border-radius:6px;background:#21262d;}
      .owner-team-item a{color:#e6edf3!important;}
      .owner-team-item a:hover{color:#4493f8!important;text-decoration:underline!important;}
      .owner-team-item .btn{padding:.2rem .45rem;opacity:.72;}
      .owner-team-item .btn:hover{opacity:1;}
      .owner-add-form{padding-top:14px;margin-top:12px;border-top:1px solid #30363d;}
      .owner-add-form .form-label,.mod-owner-modal .form-label{font-weight:600;color:#e6edf3;}
      .owner-md-editor{padding:0;border:0;}
      .owner-md-editor .btn-group .btn{font-size:.78rem;padding:.25rem .55rem;}
      .owner-md-editor textarea{min-height:150px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:.84rem;line-height:1.55;}
      .owner-md-preview{min-height:120px;max-height:none;overflow:visible;padding:12px;border:1px solid #30363d;border-radius:6px;line-height:1.6;overflow-wrap:anywhere;background:#0d1117;}
      .owner-md-preview>:last-child{margin-bottom:0;}
      .owner-md-preview h1,.owner-md-preview h2,.owner-md-preview h3,.owner-md-preview h4{padding-bottom:.3em;border-bottom:1px solid #30363d;}
      .owner-md-preview img{max-width:100%;height:auto;}
      .owner-md-preview pre{max-width:100%;overflow:auto;padding:12px;border:1px solid #30363d;border-radius:6px;background:#161b22;}
      .owner-md-preview code{overflow-wrap:anywhere;}
      .owner-md-preview table{display:block;max-width:100%;overflow-x:auto;}
      .owner-md-preview blockquote{border-left:3px solid #3d444d;background:#161b22;padding:.25rem .9rem;color:#9198a1;}
      .owner-md-preview .geode-md-table th{background:#161b22;}
      .mod-owner-modal .modal-footer .btn{min-width:84px;}
      @media(min-width:992px){.owner-team-section{padding-right:1.5rem;border-right:1px solid #30363d;}}
      @media(max-width:575.98px){.mod-owner-modal .modal-body{padding:14px;}.mod-owner-modal .modal-header,.mod-owner-modal .modal-footer{padding:12px 14px;}}
    </style>
    <script>
    (() => {
      const modal = document.getElementById('mod-owner-modal');
      const csrf = window.__CSRF__;
      const base = '/v1/mods/' + encodeURIComponent(<?=json_encode((string)$mod['id'])?>);
      const teamForm = document.getElementById('mod-dev-form');
      const teamStatus = document.getElementById('mod-dev-status');
      const previewMarkdown = async (source, target) => {
        if (!source.trim()) { target.innerHTML = '<span class="small text-secondary">Nothing to preview yet.</span>'; return; }
        target.innerHTML = '<span class="small text-secondary">Rendering Markdown…</span>';
        try {
          const response = await fetch('/v1/markdown/preview', {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'Accept':'application/json'},body:JSON.stringify({body:source})});
          const data = await window.ogiReadResponse(response);
          if (!response.ok || data.error) throw new Error(data.error || 'Preview failed');
          target.innerHTML = data.payload?.html || '';
        } catch (error) { target.textContent = error.message; }
      };
      modal.querySelectorAll('[data-owner-md-editor]').forEach(editor => {
        const input = editor.querySelector('[data-md-input]');
        const preview = editor.querySelector('[data-md-preview]');
        editor.querySelectorAll('[data-md-mode]').forEach(button => button.addEventListener('click', async () => {
          const showPreview = button.dataset.mdMode === 'preview';
          editor.querySelectorAll('[data-md-mode]').forEach(item => item.classList.toggle('active', item === button));
          input.classList.toggle('d-none', showPreview);
          preview.classList.toggle('d-none', !showPreview);
          if (showPreview) await previewMarkdown(input.value, preview);
        }));
      });
      modal.addEventListener('click', async event => {
        const button = event.target.closest('[data-remove-developer]');
        if (!button) return;
        const username = button.dataset.removeDeveloper;
        if (!confirm('Remove ' + username + ' from this mod?')) return;
        button.disabled = true;
        try {
          const response = await fetch(base + '/developers/' + encodeURIComponent(username), {method:'DELETE',headers:{'X-CSRF-Token':csrf,'Accept':'application/json'}});
          const data = await window.ogiReadResponse(response);
          if (!response.ok || data.error) throw new Error(data.error || 'Failed to remove developer');
          location.reload();
        } catch (error) { alert(error.message); button.disabled = false; }
      });
      teamForm.addEventListener('submit', async event => {
        event.preventDefault();
        const button = teamForm.querySelector('button[type=submit]');
        button.disabled = true; teamStatus.textContent = 'Saving…';
        try {
          const response = await fetch(base + '/developers', {method:'POST',body:new FormData(teamForm),headers:{'X-CSRF-Token':csrf,'Accept':'application/json'}});
          const data = await window.ogiReadResponse(response);
          if (!response.ok || data.error) throw new Error(data.error || 'Failed to add developer');
          location.reload();
        } catch (error) { teamStatus.textContent = error.message; button.disabled = false; }
      });
      document.getElementById('mod-delete-form').addEventListener('submit', async event => {
        event.preventDefault();
        if (!confirm('Delete ' + <?=json_encode((string)$mod['id'])?> + '?\nAction can\'t be undone...')) return;
        const button = event.currentTarget.querySelector('button[type=submit]'); button.disabled = true;
        try {
          const response = await fetch(event.currentTarget.action, {method:'POST',body:new FormData(event.currentTarget),headers:{'X-CSRF-Token':csrf,'Accept':'application/json'}});
          const data = await window.ogiReadResponse(response);
          if (!response.ok || data.error) throw new Error(data.error || 'Failed to delete mod');
          window.location.href = '/browse';
        } catch (error) { alert(error.message); button.disabled = false; }
      });
    })();
    </script>
    <?php endif; ?>
  </div>
</div>
<script>
(() => {
  document.querySelectorAll('[data-mod-vote]').forEach(widget => {
    const modId = widget.dataset.modId;
    const csrf = widget.dataset.csrf;
    const buttons = [...widget.querySelectorAll('[data-vote]')];
    const update = payload => {
      ['like','dislike'].forEach(kind => {
        const button = widget.querySelector(`[data-vote="${kind}"]`);
        const active = payload.my_vote === kind;
        button.classList.toggle('is-active', active);
        button.classList.toggle('is-like', active && kind === 'like');
        button.classList.toggle('is-dislike', active && kind === 'dislike');
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        const icon = button.querySelector('i');
        icon.className = `bi bi-hand-thumbs-${kind === 'like' ? 'up' : 'down'}${active ? '-fill' : ''}`;
        widget.querySelector(`[data-vote-count="${kind === 'like' ? 'likes' : 'dislikes'}"]`).textContent = Number(payload[kind === 'like' ? 'likes' : 'dislikes'] || 0).toLocaleString();
      });
    };
    buttons.forEach(button => button.addEventListener('click', async () => {
      if (button.disabled) return;
      buttons.forEach(item => item.disabled = true);
      try {
        const response = await fetch(`/v1/mods/${encodeURIComponent(modId)}/vote`, {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'Accept':'application/json'},body:JSON.stringify({vote:button.dataset.vote})});
        const data = await window.ogiReadResponse(response);
        if (!response.ok || data.error) throw new Error(data.error || 'Could not save vote');
        update(data.payload || {});
      } catch (error) { alert(error.message); }
      finally { buttons.forEach(item => item.disabled = false); }
    }));
  });
})();
</script>

<section class="mt-4 pt-3 border-top" id="community-comments">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
        <h3 class="h4 mb-0">Comments <span id="comment-count" class="text-secondary fs-6">…</span></h3>
    </div>
    <?php if ($user): ?>
    <form id="comment-form" class="card p-3 mb-3">
        <label for="comment-body" class="form-label">Join the discussion as <a href="/ui/user/<?=rawurlencode($user)?>"><?=htmlspecialchars($user)?></a></label>
        <div class="d-flex gap-2 mb-2"><button type="button" class="btn btn-sm btn-dark active" data-comment-mode="write">Write</button><button type="button" class="btn btn-sm btn-dark" data-comment-mode="preview">Preview</button><span class="small text-secondary ms-auto align-self-center">Markdown supported</span></div>
        <textarea id="comment-body" class="form-control" rows="3" maxlength="12000" placeholder="Share feedback, report an issue, or ask the developer…" required></textarea>
        <div id="comment-preview" class="markdown-preview d-none"></div>
        <div class="d-flex justify-content-between align-items-center mt-2"><span class="small text-secondary">Be constructive. Max 12,000 bytes.</span><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-send me-1"></i> Post comment</button></div>
        <div id="comment-status" class="small mt-2" role="status"></div>
    </form>
    <?php else: ?>
    <div class="alert alert-secondary"><a href="/login">Sign in with GitHub</a> to comment.</div>
    <?php endif; ?>
    <div id="comments-list" class="comment-list"><div class="text-secondary small">Loading discussion…</div></div>
    <?php if ($user): ?>
    <div class="modal fade" id="comment-editor-modal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form id="comment-editor-form"><div class="modal-header"><h5 class="modal-title" id="comment-editor-title">Edit comment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="d-flex gap-2 mb-2"><button type="button" class="btn btn-sm btn-dark active" data-editor-mode="write">Write</button><button type="button" class="btn btn-sm btn-dark" data-editor-mode="preview">Preview</button><span class="small text-secondary ms-auto align-self-center">Markdown supported</span></div><textarea class="form-control" id="comment-editor-body" rows="5" maxlength="12000" required></textarea><div id="comment-editor-preview" class="markdown-preview d-none mt-2"></div><div id="comment-editor-status" class="small text-secondary mt-2"></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary btn-sm">Save</button></div></form></div></div></div>
    <?php endif; ?>
</section>
<script>
(() => {
    const modId = <?=json_encode((string)$mod['id'])?>;
    const csrf = <?=json_encode(CSRF_TOKEN)?>;
    const signedIn = <?=json_encode((bool)$user)?>;
    const list = document.getElementById('comments-list');
    const count = document.getElementById('comment-count');
    const form = document.getElementById('comment-form');
    const status = document.getElementById('comment-status');
    const esc = value => { const d = document.createElement('div'); d.textContent = value == null ? '' : String(value); return d.innerHTML; };
    const date = value => { const d = value ? new Date(value) : null; return d && !isNaN(d) ? d.toLocaleString() : 'Just now'; };
    let comments = [];
    let totalComments = 0;
    const commentPreview=document.getElementById('comment-preview');
    async function previewMarkdown(text,target){if(!text.trim()){target.innerHTML='<span class="text-secondary small">Nothing to preview.</span>';return;}try{const p=await request('/v1/markdown/preview',{method:'POST',body:JSON.stringify({body:text})});target.innerHTML=p.html||'';}catch(e){target.textContent=e.message;}}
    document.querySelectorAll('[data-comment-mode]').forEach(button=>button.addEventListener('click',async()=>{const preview=button.dataset.commentMode==='preview';document.querySelectorAll('[data-comment-mode]').forEach(x=>x.classList.toggle('active',x===button));document.getElementById('comment-body').classList.toggle('d-none',preview);commentPreview.classList.toggle('d-none',!preview);if(preview)await previewMarkdown(document.getElementById('comment-body').value,commentPreview);}));
    const editorModalEl=document.getElementById('comment-editor-modal');
    let editorAction=null;
    function openCommentEditor(mode,comment){editorAction={mode,comment};document.getElementById('comment-editor-title').textContent=mode==='reply'?'Reply to @'+comment.username:'Edit comment';document.getElementById('comment-editor-body').value=mode==='edit'?comment.body:'';document.getElementById('comment-editor-status').textContent='';document.getElementById('comment-editor-body').classList.remove('d-none');document.getElementById('comment-editor-preview').classList.add('d-none');document.querySelectorAll('[data-editor-mode]').forEach(x=>x.classList.toggle('active',x.dataset.editorMode==='write'));bootstrap.Modal.getOrCreateInstance(editorModalEl).show();}
    document.querySelectorAll('[data-editor-mode]').forEach(button=>button.addEventListener('click',async()=>{const preview=button.dataset.editorMode==='preview';document.querySelectorAll('[data-editor-mode]').forEach(x=>x.classList.toggle('active',x===button));const textarea=document.getElementById('comment-editor-body'),target=document.getElementById('comment-editor-preview');textarea.classList.toggle('d-none',preview);target.classList.toggle('d-none',!preview);if(preview)await previewMarkdown(textarea.value,target);}));
    if(editorModalEl)document.getElementById('comment-editor-form').addEventListener('submit',async event=>{event.preventDefault();if(!editorAction)return;const button=event.currentTarget.querySelector('button[type=submit]'),status=document.getElementById('comment-editor-status');button.disabled=true;status.textContent='Saving…';try{const body=document.getElementById('comment-editor-body').value;const c=editorAction.comment;if(editorAction.mode==='edit')await request(`/v1/mods/${encodeURIComponent(modId)}/comments/${c.id}`,{method:'PUT',body:JSON.stringify({body})});else await request(`/v1/mods/${encodeURIComponent(modId)}/comments`,{method:'POST',body:JSON.stringify({body,parent_id:c.id})});bootstrap.Modal.getOrCreateInstance(editorModalEl).hide();await load();}catch(e){status.textContent=e.message;}finally{button.disabled=false;}});
    function actions(c) {
        return `<div class="d-flex flex-wrap align-items-center gap-3 mt-2">${signedIn ? `<button class="btn btn-sm ${c.liked_by_me ? 'btn-primary' : 'btn-dark'} comment-like" data-id="${c.id}"><i class="bi bi-heart${c.liked_by_me ? '-fill' : ''}"></i> ${c.likes || 0}</button>` : `<span class="small text-secondary"><i class="bi bi-heart"></i> ${c.likes || 0}</span>`}${signedIn && c.parent_id == null ? `<button class="btn btn-sm btn-link text-secondary p-0 comment-reply" data-id="${c.id}">Reply</button>` : ''}${c.can_edit ? `<button class="btn btn-sm btn-link text-secondary p-0 comment-edit" data-id="${c.id}">Edit</button>` : ''}${c.can_delete ? `<button class="btn btn-sm btn-link text-danger p-0 comment-delete" data-id="${c.id}">Delete</button>` : ''}</div>`;
    }
    function card(c, reply = false) {
        return `<article class="comment-card ${reply ? 'comment-reply-card' : ''} card p-3 mb-2" data-comment="${c.id}"><div class="d-flex gap-2"><a href="/ui/user/${encodeURIComponent(c.username)}"><img src="${esc(c.avatar_url)}" class="comment-avatar" alt="" data-ogi-fallback></a><div class="flex-grow-1 min-w-0"><div class="d-flex flex-wrap align-items-center gap-2"><a class="fw-semibold text-body text-decoration-none" href="/ui/user/${encodeURIComponent(c.username)}">${esc(c.display_name || c.username)}</a>${c.verified ? '<span class="badge text-bg-success">verified</span>' : ''}<span class="small text-secondary">@${esc(c.username)} · ${esc(date(c.created_at))}${c.updated_at ? ' · edited' : ''}</span></div><div class="comment-body mt-2">${c.body_html || esc(c.body).replace(/\n/g,'<br>')}</div>${actions(c)}</div></div></article>`;
    }
    function render() {
        count.textContent = `(${totalComments})`;
        if (!comments.length) { list.innerHTML = '<div class="card p-4 text-center text-secondary"><i class="bi bi-chat-square-text fs-2 mb-2"></i>No comments yet. Start the discussion.</div>'; return; }
        const roots = comments.filter(c => !c.parent_id);
        list.innerHTML = roots.map(root => card(root) + comments.filter(reply => Number(reply.parent_id) === Number(root.id)).map(reply => card(reply, true)).join('')).join('');
    }
    async function request(url, options = {}) {
        const headers = Object.assign({'Accept':'application/json','X-CSRF-Token':csrf}, options.headers || {});
        if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, Object.assign({}, options, {headers}));
        let data; try { data = await window.ogiReadResponse(response); } catch (_) { throw new Error('Server returned an invalid response'); }
        if (!response.ok || data.error) throw new Error(data.error || `HTTP ${response.status}`);
        return data.payload;
    }
    async function load() {
        try { const payload = await request(`/v1/mods/${encodeURIComponent(modId)}/comments`); comments = payload.data || []; totalComments = Number(payload.count || comments.length); render(); }
        catch (error) { list.innerHTML = `<div class="alert alert-danger">${esc(error.message)}</div>`; }
    }
    if (form) form.addEventListener('submit', async event => {
        event.preventDefault(); const textarea = document.getElementById('comment-body'); const button = form.querySelector('button[type=submit]');
        button.disabled = true; status.textContent = 'Posting…';
        try { await request(`/v1/mods/${encodeURIComponent(modId)}/comments`, {method:'POST', body:JSON.stringify({body:textarea.value})}); textarea.value = ''; status.textContent = 'Comment posted.'; await load(); }
        catch (error) { status.textContent = error.message; }
        finally { button.disabled = false; }
    });
    document.addEventListener('click', event => {
        const copy = event.target.closest('.copy-hash');
        if (!copy) return;
        const value = copy.dataset.hash || '';
        if (navigator.clipboard && value) navigator.clipboard.writeText(value).then(() => { copy.textContent = 'Copied'; }).catch(() => alert('Could not copy the checksum'));
    });
    list.addEventListener('click', async event => {
        const button = event.target.closest('button[data-id]'); if (!button) return;
        const id = Number(button.dataset.id); const comment = comments.find(c => Number(c.id) === id); if (!comment) return;
        try {
            if (button.classList.contains('comment-like')) { await request(`/v1/mods/${encodeURIComponent(modId)}/comments/${id}/reaction`, {method:'POST', body:'{}'}); }
            else if (button.classList.contains('comment-delete')) { if (!confirm('Delete this comment?')) return; await request(`/v1/mods/${encodeURIComponent(modId)}/comments/${id}`, {method:'DELETE'}); }
            else if (button.classList.contains('comment-edit')) { openCommentEditor('edit', comment); return; }
            else if (button.classList.contains('comment-reply')) { openCommentEditor('reply', comment); return; }
            await load();
        } catch (error) { alert(error.message); }
    });
    load();
})();
</script>
<style>
    .comment-list { padding-right:0; }
    .comment-avatar { width:38px;height:38px;object-fit:cover;border-radius:9px;border:0; }
    .comment-body { white-space:normal;overflow-wrap:anywhere;line-height:1.55; }
    .markdown-preview{min-height:76px;max-height:220px;overflow-y:auto;padding:9px 12px;border:1px solid var(--bs-border-color);border-radius:var(--bs-border-radius);overflow-wrap:anywhere;}
    .markdown-preview>:last-child{margin-bottom:0;}
    .comment-body pre,.profile-comment-body pre{max-width:100%;overflow:auto;padding:8px;background:rgba(0,0,0,.25);border-radius:4px;}
    .comment-body img,.profile-comment-body img{max-width:100%;height:auto;}
    .comment-reply-card { margin-left:clamp(20px,5vw,52px);border-left:2px solid var(--bs-primary); }
</style>
    <?php
    ui_footer();
}


function render_devs() {
    $stats = api_stats_payload();
    ui_header('Users - Open Geode Index');
    ?>
    <h3>Users</h3>
    <hr>
    <p class="text-muted">Total registered users: <b><?=htmlspecialchars($stats['total_registered_developers'] ?? 0)?></b></p>
    <div class="row g-2 mb-3"><div class="col-md-7"><input id="users-search" class="form-control" placeholder="Search GitHub username or display name"></div><div class="col-md-3"><select id="users-sort" class="form-select"><option value="newest">Recently joined</option><option value="oldest">Oldest members</option><option value="name">Name A–Z</option></select></div><div class="col-md-2"><button id="users-apply" class="btn btn-primary w-100">Search</button></div></div>
    <div id="devs-list" class="row g-2">
      <div class="skeleton-card" style="height:60px;"></div>
    </div>
    <script>
    (() => {
        const el = document.getElementById('devs-list');
        const esc = v => { const d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; };
        async function load() {
            el.innerHTML = '<div class="col-12 text-secondary">Loading users…</div>';
            try {
                const p = new URLSearchParams({per_page:'200',query:document.getElementById('users-search').value.trim(),sort:document.getElementById('users-sort').value});
                const r = await fetch('/v1/developers?' + p); const d = await window.ogiReadResponse(r); if (!r.ok || d.error) throw new Error(d.error || 'Request failed');
                const data = d.payload?.data || [];
                if (!data.length) { el.innerHTML = '<div class="col-12 alert alert-secondary">No users found.</div>'; return; }
                el.innerHTML = data.map(x => `<div class="col-md-6 col-xl-4"><a class="card p-3 d-flex flex-row align-items-center gap-3 text-decoration-none text-body h-100 user-directory-card" href="/ui/user/${encodeURIComponent(x.username)}"><img src="https://github.com/${encodeURIComponent(x.username)}.png" class="user-directory-avatar" alt="" data-ogi-fallback><div class="min-w-0"><div class="fw-semibold text-truncate">${esc(x.display_name || x.username)}</div><div class="small text-secondary">@${esc(x.username)}</div><div class="small text-secondary mt-1">${Number(x.stats?.mods || 0)} mods · ${Number(x.stats?.downloads || 0).toLocaleString()} downloads · ${Number(x.stats?.comments || 0)} comments</div><div class="d-flex flex-wrap gap-1 mt-1">${x.verified ? '<span class="badge text-bg-success">Verified</span>' : ''}${x.admin ? '<span class="badge text-bg-danger">Admin</span>' : ''}${x.legacy ? '<span class="badge text-bg-warning">Old-timer</span>' : ''}</div></div><i class="bi bi-chevron-right ms-auto text-secondary"></i></a></div>`).join('');
            } catch(e) { el.innerHTML = `<div class="col-12 alert alert-danger">${esc(e.message)}</div>`; }
        }
        document.getElementById('users-apply').addEventListener('click', load);
        document.getElementById('users-search').addEventListener('keydown', e => { if (e.key === 'Enter') load(); });
        document.getElementById('users-sort').addEventListener('change', load);
        load();
    })();
    </script>
    <style>.user-directory-card:hover{border-color:#8b949e;background:#161b22;filter:none;}.user-directory-avatar{width:52px;height:52px;object-fit:cover;border-radius:6px;border:0}</style>
    <?php
    ui_footer();
}


function render_install() {
    ui_header('Installing Open Geode Index...');
    ?>
    <h3>How to install</h3>
    <hr>
    <div class="row">
        <div class="col-md-5 fs-5" style="
            display: flex;
            flex-wrap: wrap;
        ">
            <ol>
              <li><a class="" href="https://github.com/lil2kki/Open-Geode-Index/releases/latest">Download</a> latest version of mod</li>
              <li>Open settings of Geode Loader</li>
              <li>Click the "Install From File" button</li>
              <li>Select downloaded file and confirm</li>
              <li>Restart game</li>
              <li>Check if there is new option in search filters</li>
            </ol>
            <img style="max-width: 100%;" src="https://github.com/user-attachments/assets/b70d4d57-bfdc-4acb-902f-bb77da7bfd41">
        </div>
        <div class="col-md-7" style="
            display: flex;
            align-items: flex-end;
        ">
            <img style="max-width: 100%;" src="https://github.com/user-attachments/assets/dc4987df-b2fa-430f-8610-66bf4ce64862"/>
        </div>
    </div>
    <?php
    ui_footer();
}
