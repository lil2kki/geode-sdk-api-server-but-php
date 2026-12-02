<?php

/**
 * Open Geode Index
 * Module: Views/Admin
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function admin_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


function render_admin_page() {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    if (!is_admin()) { http_response_code(403); echo '<h1>403 Forbidden</h1>'; exit; }

    $stats = api_stats_payload();
    $mods = db_read('mods.php');
    $devs = db_read('developers.php');
    $comments = db_read('comments.php');
    $deprecations = db_read('deprecations.php');
    $activity = db_read('access.php');
    if (!is_array($mods)) $mods = [];
    if (!is_array($devs)) $devs = [];
    if (!is_array($comments)) $comments = [];
    if (!is_array($deprecations)) $deprecations = [];
    if (!is_array($activity)) $activity = [];

    $q = isset($_GET['q']) && is_scalar($_GET['q']) ? trim((string)$_GET['q']) : '';
    $filter = isset($_GET['filter']) && is_scalar($_GET['filter']) ? (string)$_GET['filter'] : 'all';
    if (!in_array($filter, ['all', 'featured', 'standard'], true)) $filter = 'all';
    $sort = isset($_GET['sort']) && is_scalar($_GET['sort']) ? (string)$_GET['sort'] : 'updated';
    if (!in_array($sort, ['updated', 'downloads', 'name', 'created'], true)) $sort = 'updated';
    $pageSize = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    if (!in_array($pageSize, [25, 50, 100, 250], true)) $pageSize = 50;
    $page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
    $needle = text_lower($q);

    $allMods = array_values(array_filter($mods, 'is_array'));
    $totalDownloads = 0;
    $latestUpdate = 0;
    foreach ($allMods as $mod) {
        $totalDownloads += max(0, (int)($mod['download_count'] ?? 0));
        $updated = strtotime((string)($mod['updated_at'] ?? ''));
        if ($updated) $latestUpdate = max($latestUpdate, $updated);
    }

    $filteredMods = array_values(array_filter($allMods, function ($mod) use ($needle, $filter) {
        $featured = !empty($mod['featured']);
        if ($filter === 'featured' && !$featured) return false;
        if ($filter === 'standard' && $featured) return false;
        if ($needle === '') return true;
        $version = is_array($mod['versions'][0] ?? null) ? $mod['versions'][0] : [];
        $owners = [];
        foreach ((array)($mod['developers'] ?? []) as $developer) {
            if (is_array($developer)) $owners[] = (string)($developer['username'] ?? '');
            elseif (is_string($developer)) $owners[] = $developer;
        }
        $haystack = text_lower(implode(' ', [
            (string)($mod['id'] ?? ''), (string)($version['name'] ?? ''),
            (string)($version['version'] ?? ''), (string)($mod['repository'] ?? ''),
            implode(' ', $owners),
        ]));
        return strpos($haystack, $needle) !== false;
    }));

    usort($filteredMods, function ($a, $b) use ($sort) {
        if ($sort === 'downloads') return (int)($b['download_count'] ?? 0) <=> (int)($a['download_count'] ?? 0);
        if ($sort === 'name') {
            $an = (string)($a['versions'][0]['name'] ?? $a['id'] ?? '');
            $bn = (string)($b['versions'][0]['name'] ?? $b['id'] ?? '');
            return strnatcasecmp($an, $bn);
        }
        $field = $sort === 'created' ? 'created_at' : 'updated_at';
        return (strtotime((string)($b[$field] ?? '')) ?: 0) <=> (strtotime((string)($a[$field] ?? '')) ?: 0);
    });

    $filteredTotal = count($filteredMods);
    $pages = max(1, (int)ceil($filteredTotal / $pageSize));
    $page = min($page, $pages);
    $visibleMods = array_slice($filteredMods, ($page - 1) * $pageSize, $pageSize);

    $devQuery = isset($_GET['dq']) && is_scalar($_GET['dq']) ? trim((string)$_GET['dq']) : '';
    $devNeedle = text_lower($devQuery);
    $filteredDevs = array_values(array_filter(array_filter($devs, 'is_array'), function ($dev) use ($devNeedle) {
        if ($devNeedle === '') return true;
        $haystack = text_lower(implode(' ', [(string)($dev['username'] ?? ''), (string)($dev['display_name'] ?? ''), (string)($dev['id'] ?? '')]));
        return strpos($haystack, $devNeedle) !== false;
    }));
    usort($filteredDevs, function ($a, $b) { return strnatcasecmp((string)($a['username'] ?? ''), (string)($b['username'] ?? '')); });
    $visibleDevs = array_slice($filteredDevs, 0, 100);

    $activity = array_slice($activity, -40);
    $activity = array_reverse($activity);
    $featuredCount = (int)($stats['featured_count'] ?? 0);
    $notice = $_SESSION['admin_notice'] ?? null;
    unset($_SESSION['admin_notice']);
    $downloadsTotalLabel = number_format($totalDownloads);
    $queryBase = ['q' => $q, 'filter' => $filter, 'sort' => $sort, 'limit' => $pageSize];

    ui_header('Admin workspace - Open Geode Index');
    ?>
    <style>
      .admin-shell{display:grid;gap:1rem}
      .admin-top{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap}
      .admin-stat{height:100%;border:1px solid rgba(255,255,255,.09);background:linear-gradient(145deg,rgba(255,255,255,.055),rgba(255,255,255,.018))}
      .admin-stat .value{font-size:clamp(1.45rem,3vw,2rem);font-weight:750;line-height:1.15;letter-spacing:-.04em}
      .admin-stat .label{font-size:.77rem;color:var(--bs-secondary-color)}
      .admin-panel{border:1px solid rgba(255,255,255,.1);border-radius:.85rem;overflow:hidden;background:rgba(255,255,255,.018)}
      .admin-panel-head{padding:1rem 1.1rem;border-bottom:1px solid rgba(255,255,255,.08);display:flex;justify-content:space-between;align-items:center;gap:.8rem;flex-wrap:wrap}
      .admin-panel-body{padding:1rem 1.1rem}
      .admin-table{font-size:.84rem;vertical-align:middle}
      .admin-table th{font-size:.72rem;text-transform:uppercase;letter-spacing:.045em;color:var(--bs-secondary-color);white-space:nowrap}
      .admin-table td{max-width:320px}
      .admin-mono{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.78rem}
      .admin-muted{color:var(--bs-secondary-color)}
      .admin-actions{display:flex;gap:.35rem;align-items:center;flex-wrap:wrap}
      .admin-tools{display:flex;gap:.5rem;flex-wrap:wrap;align-items:center}
      .admin-tools .form-control,.admin-tools .form-select{min-width:130px}
      .admin-nav .nav-link{font-size:.85rem}
      @media(max-width:600px){.admin-panel-body{padding:.75rem}.admin-panel-head{padding:.8rem}.admin-table{font-size:.78rem}}
    </style>
    <div class="admin-shell">
      <div class="admin-top">
        <div>
          <div class="text-info small text-uppercase fw-semibold mb-1"><i class="bi bi-shield-lock me-1"></i>Administration</div>
          <h1 class="h3 mb-1">Admin workspace</h1>
          <div class="admin-muted small">Moderation, account verification, activity and dataset tools</div>
        </div>
        <div class="admin-actions">
          <a class="btn btn-sm btn-outline-light" href="/[ADMIN]%20Tiny%20File%20Manager.php"><i class="bi bi-folder2-open me-1"></i>Files</a>
          <a class="btn btn-sm btn-outline-light" href="/db.php"><i class="bi bi-database me-1"></i>Datasets</a>
          <a class="btn btn-sm btn-outline-info" href="/db.php?table=access.php"><i class="bi bi-journal-text me-1"></i>Access log</a>
          <a class="btn btn-sm btn-primary" href="/submit"><i class="bi bi-plus-lg me-1"></i>Publish flow</a>
        </div>
      </div>

      <?php if (is_array($notice) && !empty($notice['message'])): ?>
        <div class="alert alert-<?=admin_escape($notice['type'] ?? 'success')?> alert-dismissible fade show mb-0" role="alert">
          <?=admin_escape($notice['message'])?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <div class="row g-2 g-lg-3">
        <div class="col-6 col-xl-2"><div class="card admin-stat p-3"><div class="label">Mods</div><div class="value"><?=number_format(count($allMods))?></div><div class="small admin-muted mt-1">Published entries</div></div></div>
        <div class="col-6 col-xl-2"><div class="card admin-stat p-3"><div class="label">Developers</div><div class="value"><?=number_format(count($devs))?></div><div class="small admin-muted mt-1">Registered accounts</div></div></div>
        <div class="col-6 col-xl-2"><div class="card admin-stat p-3"><div class="label">Featured</div><div class="value"><?=number_format($featuredCount)?></div><div class="small admin-muted mt-1">Pinned mods</div></div></div>
        <div class="col-6 col-xl-2"><div class="card admin-stat p-3"><div class="label">Comments</div><div class="value"><?=number_format(count($comments))?></div><div class="small admin-muted mt-1">Community posts</div></div></div>
        <div class="col-6 col-xl-2"><div class="card admin-stat p-3"><div class="label">Deprecations</div><div class="value"><?=number_format(count($deprecations))?></div><div class="small admin-muted mt-1">Compatibility notes</div></div></div>
        <div class="col-6 col-xl-2"><div class="card admin-stat p-3"><div class="label">Downloads</div><div class="value"><?=admin_escape($downloadsTotalLabel)?></div><div class="small admin-muted mt-1">Recorded total</div></div></div>
      </div>

      <ul class="nav nav-pills admin-nav gap-1" role="tablist">
        <li class="nav-item"><a class="nav-link active" href="#admin-mods"><i class="bi bi-grid me-1"></i>Mods <span class="badge text-bg-secondary ms-1"><?=number_format($filteredTotal)?></span></a></li>
        <li class="nav-item"><a class="nav-link" href="#admin-developers"><i class="bi bi-people me-1"></i>Developers</a></li>
        <li class="nav-item"><a class="nav-link" href="#admin-activity"><i class="bi bi-activity me-1"></i>Activity</a></li>
      </ul>

      <section id="admin-mods" class="admin-panel">
        <div class="admin-panel-head">
          <div><h2 class="h5 mb-1">Mod moderation</h2><div class="small admin-muted">Search by name, ID, version or developer. Bulk feature actions apply only to selected rows.</div></div>
          <span class="badge text-bg-dark"><?=number_format($filteredTotal)?> results</span>
        </div>
        <div class="admin-panel-body">
          <form method="get" action="/ui/admin" class="admin-tools mb-3">
            <div class="flex-grow-1"><input class="form-control form-control-sm" type="search" name="q" value="<?=admin_escape($q)?>" placeholder="Search mods, IDs, developers…"></div>
            <select class="form-select form-select-sm" name="filter" aria-label="Featured filter">
              <option value="all" <?=$filter === 'all' ? 'selected' : ''?>>All mods</option>
              <option value="featured" <?=$filter === 'featured' ? 'selected' : ''?>>Featured only</option>
              <option value="standard" <?=$filter === 'standard' ? 'selected' : ''?>>Not featured</option>
            </select>
            <select class="form-select form-select-sm" name="sort" aria-label="Sort mods">
              <option value="updated" <?=$sort === 'updated' ? 'selected' : ''?>>Recently updated</option>
              <option value="created" <?=$sort === 'created' ? 'selected' : ''?>>Recently added</option>
              <option value="downloads" <?=$sort === 'downloads' ? 'selected' : ''?>>Most downloads</option>
              <option value="name" <?=$sort === 'name' ? 'selected' : ''?>>Name A–Z</option>
            </select>
            <select class="form-select form-select-sm" name="limit" aria-label="Rows per page">
              <?php foreach ([25,50,100,250] as $limit): ?><option value="<?=$limit?>" <?=$pageSize === $limit ? 'selected' : ''?>><?=$limit?> / page</option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-search me-1"></i>Apply</button>
            <a class="btn btn-sm btn-outline-secondary" href="/ui/admin#admin-mods">Reset</a>
          </form>

          <form id="bulkModsForm" method="post" action="/ui/admin" class="d-flex flex-wrap gap-2 align-items-center mb-3">
            <input type="hidden" name="csrf" value="<?=admin_escape(CSRF_TOKEN)?>">
            <input type="hidden" name="action" value="bulk_featured">
            <select class="form-select form-select-sm" style="width:auto;min-width:155px" name="featured_value" aria-label="Bulk featured action">
              <option value="1">Feature selected</option><option value="0">Unfeature selected</option>
            </select>
            <button class="btn btn-sm btn-outline-info" type="submit" onclick="return confirm('Apply this featured setting to all selected mods?')"><i class="bi bi-check2-square me-1"></i>Apply to selected</button>
            <span class="small admin-muted">Select rows using the checkboxes.</span>
          </form>

          <div class="table-responsive">
            <table class="table table-dark table-hover admin-table mb-0">
              <thead><tr><th><input type="checkbox" class="form-check-input" id="adminSelectAll" aria-label="Select visible mods"></th><th>Mod</th><th>Developer</th><th>Versions</th><th>Downloads</th><th>Updated</th><th>State</th><th>Actions</th></tr></thead>
              <tbody>
              <?php if (!$visibleMods): ?><tr><td colspan="8" class="text-center admin-muted py-4">No mods match this filter.</td></tr><?php endif; ?>
              <?php foreach ($visibleMods as $mod):
                $id = (string)($mod['id'] ?? '');
                $latest = is_array($mod['versions'][0] ?? null) ? $mod['versions'][0] : [];
                $owners = [];
                foreach ((array)($mod['developers'] ?? []) as $developer) {
                    if (is_array($developer) && !empty($developer['username'])) $owners[] = (string)$developer['username'];
                    elseif (is_string($developer) && $developer !== '') $owners[] = $developer;
                }
                $updatedAt = strtotime((string)($mod['updated_at'] ?? ''));
              ?>
                <tr>
                  <td><input type="checkbox" class="form-check-input admin-mod-check" name="mod_ids[]" value="<?=admin_escape($id)?>" form="bulkModsForm" aria-label="Select <?=admin_escape($id)?>"></td>
                  <td><div class="fw-semibold"><a class="link-light text-decoration-none" href="/ui/mod/<?=rawurlencode($id)?>"><?=admin_escape($latest['name'] ?? $id)?></a></div><div class="admin-mono admin-muted"><?=admin_escape($id)?> · <?=admin_escape($latest['version'] ?? 'no version')?></div></td>
                  <td class="small"><?=admin_escape($owners ? implode(', ', array_unique($owners)) : '—')?></td>
                  <td><?=number_format(count(is_array($mod['versions'] ?? null) ? $mod['versions'] : []))?></td>
                  <td class="text-nowrap"><?=number_format(max(0, (int)($mod['download_count'] ?? 0)))?></td>
                  <td class="small text-nowrap"><?=$updatedAt ? admin_escape(gmdate('Y-m-d', $updatedAt)) : '—'?></td>
                  <td><?=!empty($mod['featured']) ? '<span class="badge text-bg-info">Featured</span>' : '<span class="badge text-bg-secondary">Standard</span>'?></td>
                  <td><div class="admin-actions">
                    <form method="post" action="/ui/admin" class="d-inline">
                      <input type="hidden" name="csrf" value="<?=admin_escape(CSRF_TOKEN)?>"><input type="hidden" name="action" value="toggle_featured"><input type="hidden" name="mod_id" value="<?=admin_escape($id)?>">
                      <button class="btn btn-sm btn-outline-<?=!empty($mod['featured']) ? 'secondary' : 'info'?>" type="submit" title="<?=!empty($mod['featured']) ? 'Remove featured' : 'Set featured'?>"><i class="bi bi-star<?=!empty($mod['featured']) ? '-fill' : ''?>"></i></button>
                    </form>
                    <a class="btn btn-sm btn-outline-light" href="/ui/mod/<?=rawurlencode($id)?>" title="Open mod page"><i class="bi bi-box-arrow-up-right"></i></a>
                  </div></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3">
            <span class="small admin-muted">Showing <?=number_format($filteredTotal ? (($page - 1) * $pageSize + 1) : 0)?>–<?=number_format(min($page * $pageSize, $filteredTotal))?> of <?=number_format($filteredTotal)?></span>
            <nav aria-label="Mod pages"><ul class="pagination pagination-sm mb-0">
              <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): $url = '/ui/admin?' . http_build_query(array_merge($queryBase, ['page' => $p])) . '#admin-mods'; ?>
                <li class="page-item <?=$p === $page ? 'active' : ''?>"><a class="page-link" href="<?=admin_escape($url)?>"><?=$p?></a></li>
              <?php endfor; ?>
            </ul></nav>
          </div>
        </div>
      </section>

      <section id="admin-developers" class="admin-panel">
        <div class="admin-panel-head"><div><h2 class="h5 mb-1">Developer accounts</h2><div class="small admin-muted">Review accounts and toggle public verification status. Admin privileges remain controlled by the server's existing admin list.</div></div><span class="badge text-bg-dark"><?=number_format(count($filteredDevs))?> results</span></div>
        <div class="admin-panel-body">
          <form method="get" action="/ui/admin#admin-developers" class="admin-tools mb-3">
            <input type="search" name="dq" value="<?=admin_escape($devQuery)?>" class="form-control form-control-sm" placeholder="Search username, display name or ID…">
            <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-search me-1"></i>Search</button>
            <a class="btn btn-sm btn-outline-secondary" href="/ui/admin#admin-developers">Reset</a>
          </form>
          <div class="table-responsive"><table class="table table-dark table-hover admin-table mb-0">
            <thead><tr><th>Account</th><th>Created</th><th>Status</th><th>Mods</th><th>Action</th></tr></thead><tbody>
            <?php if (!$visibleDevs): ?><tr><td colspan="5" class="text-center admin-muted py-4">No developers found.</td></tr><?php endif; ?>
            <?php foreach ($visibleDevs as $dev):
              $username = (string)($dev['username'] ?? '');
              $owned = 0;
              foreach ($allMods as $mod) foreach ((array)($mod['developers'] ?? []) as $developer) {
                  $devName = is_array($developer) ? (string)($developer['username'] ?? '') : (is_string($developer) ? $developer : '');
                  if ($devName !== '' && strcasecmp($devName, $username) === 0) { $owned++; break; }
              }
              $created = strtotime((string)($dev['created_at'] ?? ''));
            ?>
              <tr><td><div class="fw-semibold"><a class="link-light text-decoration-none" href="/ui/user/<?=rawurlencode($username)?>"><?=admin_escape($dev['display_name'] ?? $username)?></a></div><div class="admin-mono admin-muted">@<?=admin_escape($username)?> · #<?=admin_escape($dev['id'] ?? '—')?></div></td>
                <td class="small"><?=$created ? admin_escape(gmdate('Y-m-d', $created)) : '—'?></td>
                <td><?=!empty($dev['verified']) ? '<span class="badge text-bg-success">Verified</span>' : '<span class="badge text-bg-secondary">Unverified</span>'?></td>
                <td><?=number_format($owned)?></td>
                <td><form method="post" action="/ui/admin" class="d-inline"><input type="hidden" name="csrf" value="<?=admin_escape(CSRF_TOKEN)?>"><input type="hidden" name="action" value="toggle_verified"><input type="hidden" name="username" value="<?=admin_escape($username)?>"><button class="btn btn-sm btn-outline-<?=!empty($dev['verified']) ? 'warning' : 'success'?>" type="submit"><?=!empty($dev['verified']) ? 'Remove verification' : 'Verify account'?></button></form></td>
              </tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php if (count($filteredDevs) > 100): ?><div class="small admin-muted mt-2">Showing the first 100 matches. Narrow the search to find a specific account.</div><?php endif; ?>
        </div>
      </section>

      <section id="admin-activity" class="admin-panel">
        <div class="admin-panel-head"><div><h2 class="h5 mb-1">Recent activity</h2><div class="small admin-muted">Latest recorded application events from the PHP access dataset.</div></div><a class="btn btn-sm btn-outline-light" href="/db.php?table=access.php">Open complete log</a></div>
        <div class="table-responsive"><table class="table table-dark table-hover admin-table mb-0"><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Request</th><th>IP</th></tr></thead><tbody>
          <?php if (!$activity): ?><tr><td colspan="5" class="text-center admin-muted py-4">No activity has been recorded yet.</td></tr><?php endif; ?>
          <?php foreach ($activity as $event): if (!is_array($event)) continue; ?>
            <tr><td class="small text-nowrap"><?=admin_escape($event['ts'] ?? '—')?></td><td><?=admin_escape($event['user'] ?? '—')?></td><td><span class="badge text-bg-secondary"><?=admin_escape($event['action'] ?? 'event')?></span></td><td class="admin-mono"><?=admin_escape(($event['method'] ?? '') . ' ' . ($event['uri'] ?? ''))?></td><td class="admin-mono admin-muted"><?=admin_escape($event['ip'] ?? '—')?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      </section>
    </div>
    <script>
    (() => {
      const all = document.getElementById('adminSelectAll');
      if (all) all.addEventListener('change', () => document.querySelectorAll('.admin-mod-check').forEach(box => { box.checked = all.checked; }));
      const bulk = document.getElementById('bulkModsForm');
      if (bulk) bulk.addEventListener('submit', event => {
        if (!document.querySelector('.admin-mod-check:checked')) { event.preventDefault(); alert('Select at least one mod first.'); }
      });
    })();
    </script>
    <?php
    ui_footer();
}


function handle_admin_form() {
    if (!is_admin()) { http_response_code(403); echo '<h1>403 Forbidden</h1>'; exit; }
    csrf_check_if_session();
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $message = '';

    if ($action === 'toggle_featured') {
        $id = isset($_POST['mod_id']) && is_string($_POST['mod_id']) ? $_POST['mod_id'] : '';
        if (!valid_mod_id($id)) { http_response_code(400); exit('Invalid mod ID'); }
        $changed = false;
        $ok = db_update('mods.php', function ($mods) use ($id, &$changed) {
            if (!is_array($mods)) throw new RuntimeException('Mods dataset is invalid');
            foreach ($mods as $index => $mod) {
                if (is_array($mod) && (string)($mod['id'] ?? '') === $id) {
                    $mods[$index]['featured'] = empty($mod['featured']);
                    $changed = true;
                    break;
                }
            }
            return $mods;
        }, []);
        if (!$ok || !$changed) { http_response_code($ok ? 404 : 500); exit($ok ? 'Mod not found' : 'Could not save featured status'); }
        api_log('admin.mod.featured', ['id' => $id]);
        $message = 'Featured status updated for ' . $id . '.';
    } elseif ($action === 'bulk_featured') {
        $ids = isset($_POST['mod_ids']) && is_array($_POST['mod_ids']) ? array_slice($_POST['mod_ids'], 0, 250) : [];
        $ids = array_values(array_unique(array_filter($ids, function ($id) { return is_string($id) && valid_mod_id($id); })));
        if (!$ids) { http_response_code(400); exit('Select at least one valid mod'); }
        $featured = isset($_POST['featured_value']) && (string)$_POST['featured_value'] === '1';
        $changed = 0;
        $ok = db_update('mods.php', function ($mods) use ($ids, $featured, &$changed) {
            if (!is_array($mods)) throw new RuntimeException('Mods dataset is invalid');
            foreach ($mods as $index => $mod) {
                if (is_array($mod) && in_array((string)($mod['id'] ?? ''), $ids, true)) {
                    if (!array_key_exists('featured', $mod) || (bool)$mod['featured'] !== $featured) $changed++;
                    $mods[$index]['featured'] = $featured;
                }
            }
            return $mods;
        }, []);
        if (!$ok) { http_response_code(500); exit('Could not update selected mods'); }
        api_log('admin.mods.bulk_featured', ['count' => $changed, 'featured' => $featured]);
        $message = number_format($changed) . ' mod(s) updated.';
    } elseif ($action === 'toggle_verified') {
        $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        if ($username === '' || !preg_match('/^[A-Za-z0-9-]{1,39}$/', $username)) { http_response_code(400); exit('Invalid username'); }
        $changed = false;
        $ok = db_update('developers.php', function ($developers) use ($username, &$changed) {
            if (!is_array($developers)) throw new RuntimeException('Developers dataset is invalid');
            foreach ($developers as $index => $developer) {
                if (is_array($developer) && strcasecmp((string)($developer['username'] ?? ''), $username) === 0) {
                    $developers[$index]['verified'] = empty($developer['verified']);
                    $changed = true;
                    break;
                }
            }
            return $developers;
        }, []);
        if (!$ok || !$changed) { http_response_code($ok ? 404 : 500); exit($ok ? 'Developer not found' : 'Could not update verification'); }
        api_log('admin.developer.verified', ['username' => $username]);
        $message = 'Verification updated for @' . $username . '.';
    } else {
        http_response_code(400);
        exit('Unknown admin action');
    }

    $_SESSION['admin_notice'] = ['type' => 'success', 'message' => $message];
    header('Location: /ui/admin', true, 303);
    exit;
}
