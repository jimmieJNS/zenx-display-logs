<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX Display Logs — admin (Tools > zenX Display Logs).
 * List, view (search / severity filter / pagination / highlighting),
 * download (redacted), delete one / older-than / all (confirmed),
 * auto-refresh, stats and settings. Original zenX code.
 */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/ZenxDisplayLogsManager.php';

function zdl_e($v) { return ZenxDisplayLogsManager::e($v); }

// zen_href_link() already returns &amp;-escaped URLs; escaping again turns
// &action= into amp;action= and the action never arrives. Normalize to one level.
function zdl_link(string $params): string
{
    return htmlspecialchars(
        html_entity_decode(zen_href_link(FILENAME_ZENX_DISPLAY_LOGS, $params), ENT_QUOTES, 'UTF-8'),
        ENT_QUOTES, 'UTF-8');
}

$tab = (string)($_GET['tab'] ?? 'logs');
if (!in_array($tab, ['logs', 'view', 'settings'], true)) $tab = 'logs';
$action = (string)($_GET['action'] ?? '');
$file = trim((string)($_GET['file'] ?? ($_POST['file'] ?? '')));
$q = trim((string)($_GET['q'] ?? ''));
$severity = (string)($_GET['severity'] ?? 'all');
if (!in_array($severity, array_merge(['all'], ZenxDisplayLogsManager::SEVERITIES), true)) $severity = 'all';
$typeFilter = (string)($_GET['type'] ?? 'all');
if (!in_array($typeFilter, ['all', 'admin', 'catalog', 'other'], true)) $typeFilter = 'all';
$pageNum = max(1, (int)($_GET['page'] ?? 1));
$token = $_SESSION['securityToken'] ?? '';

$enabled = ZenxDisplayLogsManager::boolSetting('ZENX_DISPLAY_LOGS_ENABLED', true);
$perPage = ZenxDisplayLogsManager::intSetting('ZENX_DISPLAY_LOGS_LINES_PER_PAGE', 200, 10, 1000);
$redactDefault = ZenxDisplayLogsManager::boolSetting('ZENX_DISPLAY_LOGS_REDACT_DEFAULT', true);
$keepDays = ZenxDisplayLogsManager::intSetting('ZENX_DISPLAY_LOGS_KEEP_DAYS', 30, 0, 3650);
$showAdmin = ZenxDisplayLogsManager::boolSetting('ZENX_DISPLAY_LOGS_SHOW_ADMIN', true);
$showCatalog = ZenxDisplayLogsManager::boolSetting('ZENX_DISPLAY_LOGS_SHOW_CATALOG', true);
$showOther = ZenxDisplayLogsManager::boolSetting('ZENX_DISPLAY_LOGS_SHOW_OTHER', true);
$refreshSeconds = ZenxDisplayLogsManager::intSetting('ZENX_DISPLAY_LOGS_REFRESH_SECONDS', 30, 5, 300);
$autoRefresh = !empty($_GET['refresh']);
$redact = isset($_GET['redact']) ? ($_GET['redact'] === '1') : $redactDefault;

function zdl_redirect(string $params): void
{
    zen_redirect(html_entity_decode(zen_href_link(FILENAME_ZENX_DISPLAY_LOGS, $params), ENT_QUOTES, 'UTF-8'));
}

function zdl_check_token(): bool
{
    return !empty($_POST['securityToken']) && isset($_SESSION['securityToken'])
        && hash_equals((string)$_SESSION['securityToken'], (string)$_POST['securityToken']);
}

// ---- Download one log (always redacted) ----
if ($action === 'download') {
    if (!$enabled) {
        $messageStack->add_session('zenX Display Logs is disabled in Settings.', 'error');
        zdl_redirect('tab=settings');
    }
    if (empty($_GET['securityToken']) || !isset($_SESSION['securityToken'])
        || !hash_equals((string)$_SESSION['securityToken'], (string)$_GET['securityToken'])) {
        $messageStack->add_session('Security token mismatch', 'error');
        zdl_redirect('tab=logs');
    }
    $path = ZenxDisplayLogsManager::resolveSafe($file);
    if ($path === null) {
        $messageStack->add_session('Log file not found or not allowed: ' . $file, 'error');
        zdl_redirect('tab=logs');
    }
    [$text] = ZenxDisplayLogsManager::downloadText($path);
    $downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($path));
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . strlen($text));
    header('X-Content-Type-Options: nosniff');
    echo $text;
    exit;
}

// ---- POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!zdl_check_token()) {
        $messageStack->add_session('Security token mismatch', 'error');
        zdl_redirect('tab=' . $tab);
    }

    if ($action === 'delete_single') {
        if (!$enabled) {
            $messageStack->add_session('zenX Display Logs is disabled in Settings.', 'error');
            zdl_redirect('tab=settings');
        }
        if (($_POST['confirm'] ?? '') !== '1') {
            $messageStack->add_session('Delete not confirmed — nothing was deleted.', 'error');
            zdl_redirect('tab=logs');
        }
        if (ZenxDisplayLogsManager::deleteOne($file)) {
            $messageStack->add_session('Deleted log: ' . $file, 'success');
        } else {
            $messageStack->add_session('Could not delete (not found or not allowed): ' . $file, 'error');
        }
        zdl_redirect('tab=logs');
    }

    if ($action === 'delete_older') {
        if (!$enabled) {
            $messageStack->add_session('zenX Display Logs is disabled in Settings.', 'error');
            zdl_redirect('tab=settings');
        }
        if (($_POST['confirm'] ?? '') !== '1') {
            $messageStack->add_session('Delete not confirmed — nothing was deleted.', 'error');
            zdl_redirect('tab=logs');
        }
        $days = max(0, min(36500, (int)($_POST['days'] ?? $keepDays)));
        $deleted = ZenxDisplayLogsManager::deleteOlderThan($days);
        $messageStack->add_session('Deleted ' . number_format($deleted)
            . ' log file(s) older than ' . number_format($days) . ' day(s).', 'success');
        zdl_redirect('tab=logs');
    }

    if ($action === 'delete_all') {
        if (!$enabled) {
            $messageStack->add_session('zenX Display Logs is disabled in Settings.', 'error');
            zdl_redirect('tab=settings');
        }
        if (($_POST['confirm'] ?? '') !== '1'
            || strtoupper(trim((string)($_POST['confirm_text'] ?? ''))) !== 'DELETE') {
            $messageStack->add_session('Delete-all not confirmed (tick the box and type DELETE) — nothing was deleted.', 'error');
            zdl_redirect('tab=logs');
        }
        $deleted = ZenxDisplayLogsManager::deleteAll();
        $messageStack->add_session('Deleted all ' . number_format($deleted) . ' log file(s).', 'success');
        zdl_redirect('tab=logs');
    }

    if ($action === 'save_settings') {
        $bools = ['ZENX_DISPLAY_LOGS_ENABLED', 'ZENX_DISPLAY_LOGS_REDACT_DEFAULT',
            'ZENX_DISPLAY_LOGS_SHOW_ADMIN', 'ZENX_DISPLAY_LOGS_SHOW_CATALOG',
            'ZENX_DISPLAY_LOGS_SHOW_OTHER'];
        $ints = [
            'ZENX_DISPLAY_LOGS_LINES_PER_PAGE' => [10, 1000],
            'ZENX_DISPLAY_LOGS_KEEP_DAYS' => [0, 3650],
            'ZENX_DISPLAY_LOGS_REFRESH_SECONDS' => [5, 300],
        ];
        $groupId = 0;
        $r = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
            . " WHERE configuration_group_title = 'zenX Display Logs' LIMIT 1");
        if (!$r->EOF) $groupId = (int)$r->fields['configuration_group_id'];
        $save = static function (string $key, string $value, ?string $setFunction) use ($db, $groupId): void {
            $r = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
                . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
            if (!$r->EOF) {
                $db->Execute("UPDATE " . TABLE_CONFIGURATION
                    . " SET configuration_value = '" . zen_db_input($value) . "', last_modified = NOW()"
                    . " WHERE configuration_key = '" . zen_db_input($key) . "'");
            } elseif ($groupId > 0) {
                $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
                    . " (configuration_title, configuration_key, configuration_value,"
                    . " configuration_description, configuration_group_id, sort_order, date_added"
                    . ($setFunction !== null ? ", set_function" : "") . ")"
                    . " VALUES ('" . zen_db_input($key) . "', '" . zen_db_input($key) . "', '"
                    . zen_db_input($value) . "', '', " . $groupId . ", 99, NOW()"
                    . ($setFunction !== null ? ", '" . zen_db_input($setFunction) . "'" : "") . ")");
            }
        };
        $boolFn = "zen_cfg_select_option(['true', 'false'], ";
        foreach ($bools as $key) {
            if (isset($_POST[$key])) $save($key, $_POST[$key] === 'true' ? 'true' : 'false', $boolFn);
        }
        foreach ($ints as $key => [$lo, $hi]) {
            if (isset($_POST[$key])) $save($key, (string)max($lo, min($hi, (int)$_POST[$key])), null);
        }
        $messageStack->add_session('zenX Display Logs settings saved.', 'success');
        zdl_redirect('tab=settings');
    }
}

$stats = ZenxDisplayLogsManager::stats();
$logsDir = ZenxDisplayLogsManager::logsDir();
$tabs = ['logs' => 'Logs', 'settings' => 'Settings'];
if ($tab === 'view') $tabs = ['logs' => 'Logs', 'view' => 'View Log', 'settings' => 'Settings'];
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zdl-admin form { display: block; }
.zdl-admin .zdl-entry { border: 1px solid rgba(128,128,128,.35); border-left: 5px solid rgba(128,128,128,.6);
  border-radius: .375rem; padding: .5rem .75rem; margin-bottom: .5rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: .82rem; white-space: pre-wrap; word-break: break-word; overflow-wrap: anywhere; }
.zdl-admin .zdl-fatal { border-left-color: #dc3545; background: rgba(220,53,69,.10); }
.zdl-admin .zdl-warning { border-left-color: #fd7e14; background: rgba(253,126,20,.10); }
.zdl-admin .zdl-notice { border-left-color: #0d6efd; background: rgba(13,110,253,.08); }
.zdl-admin .zdl-deprecated { border-left-color: #6f42c1; background: rgba(111,66,193,.10); }
.zdl-admin .zdl-badge { font-family: inherit; }
@media (prefers-color-scheme: dark) {
  .zdl-admin .zdl-entry { border-color: rgba(255,255,255,.25); }
  .zdl-admin .zdl-fatal { background: rgba(220,53,69,.22); }
  .zdl-admin .zdl-warning { background: rgba(253,126,20,.20); }
  .zdl-admin .zdl-notice { background: rgba(13,110,253,.20); }
  .zdl-admin .zdl-deprecated { background: rgba(111,66,193,.24); }
}
[data-bs-theme="dark"] .zdl-admin .zdl-entry,
body.dark .zdl-admin .zdl-entry { border-color: rgba(255,255,255,.25); }
[data-bs-theme="dark"] .zdl-admin .zdl-fatal, body.dark .zdl-admin .zdl-fatal { background: rgba(220,53,69,.22); }
[data-bs-theme="dark"] .zdl-admin .zdl-warning, body.dark .zdl-admin .zdl-warning { background: rgba(253,126,20,.20); }
[data-bs-theme="dark"] .zdl-admin .zdl-notice, body.dark .zdl-admin .zdl-notice { background: rgba(13,110,253,.20); }
[data-bs-theme="dark"] .zdl-admin .zdl-deprecated, body.dark .zdl-admin .zdl-deprecated { background: rgba(111,66,193,.24); }
.zxmg-help{border:1px solid #dbe3ec;border-radius:12px;background:#fff;color:#1c2733;padding:12px 16px;margin:14px 0}
.zxmg-help>summary{cursor:pointer;font-weight:700;font-size:16px;list-style:none}
.zxmg-help>summary::-webkit-details-marker{display:none}
.zxmg-help>summary:before{content:"\25B8 ";color:#2b6cb0}
.zxmg-help[open]>summary:before{content:"\25BE "}
.zxmg-help div{margin-top:8px}
.zxmg-badge{display:inline-block;padding:3px 10px;border-radius:999px;background:#e8eef5;color:#1b3a5c;font-size:12px;font-weight:700;white-space:nowrap}
.zxmg-badge.good{background:#dff2e2;color:#14532d}
.zxmg-badge.warn{background:#fdf0d3;color:#713f12}
.zxmg-badge.bad{background:#fbe0e0;color:#7f1d1d}
.zxmg-badge.muted{background:#e5e7eb;color:#374151}
.zxmg-savebar{position:sticky;bottom:0;z-index:25;display:flex;gap:14px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:13px 16px;margin-top:16px;box-shadow:0 -2px 10px rgba(0,0,0,.08);color:#1c2733}
.zxmg-unsaved{display:none;font-weight:700;color:#92400e;background:#fef3c7;border-radius:999px;padding:5px 13px}
.zxmg-unsaved.on{display:inline-block}
body.zenx-admin-skin.zenx-dark .zxmg-help{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-badge{background:#31435a;color:#d6e7f8}
body.zenx-admin-skin.zenx-dark .zxmg-badge.good{background:#1d4028;color:#b7e4c7}
body.zenx-admin-skin.zenx-dark .zxmg-badge.warn{background:#4a3a17;color:#f5dfae}
body.zenx-admin-skin.zenx-dark .zxmg-badge.bad{background:#4a2222;color:#f3c2c2}
body.zenx-admin-skin.zenx-dark .zxmg-badge.muted{background:#374151;color:#e5e7eb}
body.zenx-admin-skin.zenx-dark .zxmg-savebar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zxmg-unsaved{color:#fde68a;background:#4a3a17}
.zdl-admin .zxmg-logbar{position:sticky;top:0;z-index:20;background:#fff;border:1px solid #dbe3ec;border-radius:12px;padding:12px 16px;margin:0 0 14px;color:#1c2733}
body.zenx-admin-skin.zenx-dark .zdl-admin .zxmg-logbar{background:#232b36;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zdl-admin .card{background:#1e242e;border-color:#39434f;color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zdl-admin .zdl-entry{border-color:rgba(255,255,255,.25);color:#e2e8f0}
body.zenx-admin-skin.zenx-dark .zdl-admin .zdl-fatal{background:rgba(220,53,69,.22)}
body.zenx-admin-skin.zenx-dark .zdl-admin .zdl-warning{background:rgba(253,126,20,.20)}
body.zenx-admin-skin.zenx-dark .zdl-admin .zdl-notice{background:rgba(13,110,253,.20)}
body.zenx-admin-skin.zenx-dark .zdl-admin .zdl-deprecated{background:rgba(111,66,193,.24)}
body.zenx-admin-skin.zenx-dark .zdl-admin .form-control,body.zenx-admin-skin.zenx-dark .zdl-admin .form-select{background:#232b36;color:#dde3ea;border-color:#3a4452}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zdl-admin">
  <h1 class="h3">zenX Display Logs <small class="text-muted"><?= ZenxDisplayLogsManager::VERSION ?></small></h1>
  <p class="text-muted">Browse and clean up the store <code>logs/</code> folder. Newest first.
     Passwords, tokens and keys are <?= $redactDefault ? 'redacted by default' : 'shown (redaction default is off in Settings)' ?>;
     downloads are always redacted.</p>

  <div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($stats['count']) ?></div>
      <div class="text-muted small">Log files (<?= number_format($stats['by_type']['admin']) ?> admin,
        <?= number_format($stats['by_type']['catalog']) ?> catalog,
        <?= number_format($stats['by_type']['other']) ?> other)</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= zdl_e(ZenxDisplayLogsManager::humanSize($stats['total_size'])) ?></div>
      <div class="text-muted small">Total log size</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($stats['fatal_today']) ?></div>
      <div class="text-muted small">Fatal entries in logs touched today</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= zdl_e(ZenxDisplayLogsManager::humanAge($stats['newest_mtime'])) ?></div>
      <div class="text-muted small">Newest log<?= $stats['newest_mtime'] ? ' (' . zdl_e(date('Y-m-d H:i:s', $stats['newest_mtime'])) . ')' : '' ?></div>
    </div></div></div>
  </div>

  <ul class="nav nav-tabs mb-3">
    <?php foreach ($tabs as $key => $label) { ?>
    <li class="nav-item"><a class="nav-link<?= $tab === $key ? ' active' : '' ?>"
      href="<?= zdl_link('tab=' . $key . ($key === 'view' && $file !== '' ? '&file=' . urlencode($file) : '')) ?>"><?= zdl_e($label) ?></a></li>
    <?php } ?>
  </ul>

<?php if ($logsDir === '') { ?>
  <div class="alert alert-danger">Logs folder not found. Check that the store <code>logs/</code> directory exists and is readable.</div>
<?php } elseif (!$enabled && $tab !== 'settings') { ?>
  <div class="alert alert-warning">zenX Display Logs is disabled. Turn it back on in
    <a href="<?= zdl_link('tab=settings') ?>">Settings</a>.</div>
<?php } elseif ($tab === 'logs') {
    $rows = ZenxDisplayLogsManager::listLogs($showAdmin, $showCatalog, $showOther);
    if ($typeFilter !== 'all') {
        $rows = array_values(array_filter($rows, static fn($r) => $r['type'] === $typeFilter));
    }
    if ($q !== '') {
        $rows = array_values(array_filter($rows,
            static fn($r) => stripos($r['name'], $q) !== false));
    }
    $listPerPage = 100;
    $total = count($rows);
    $pages = max(1, (int)ceil($total / $listPerPage));
    if ($pageNum > $pages) $pageNum = $pages;
    $pageRows = array_slice($rows, ($pageNum - 1) * $listPerPage, $listPerPage);
    $olderCount = 0;
    $cutoff = time() - $keepDays * 86400;
    foreach (ZenxDisplayLogsManager::listLogs(true, true, true) as $r) {
        if ($r['mtime'] < $cutoff) $olderCount++;
    }
?>
  <form method="get" class="row g-2 mb-3">
    <input type="hidden" name="cmd" value="zenx_display_logs">
    <input type="hidden" name="tab" value="logs">
    <div class="col-md-5"><label class="form-label">Search file name</label>
      <input class="form-control" name="q" value="<?= zdl_e($q) ?>" placeholder="myDEBUG, adm, deprecated…"></div>
    <div class="col-md-3"><label class="form-label">Type</label>
      <select class="form-select" name="type">
        <?php foreach (['all' => 'All types', 'admin' => 'Admin (myDEBUG-adm)', 'catalog' => 'Catalog (myDEBUG)', 'other' => 'Other .log'] as $v => $label) { ?>
        <option value="<?= $v ?>"<?= $typeFilter === $v ? ' selected' : '' ?>><?= zdl_e($label) ?></option>
        <?php } ?>
      </select></div>
    <div class="col-md-2"><label class="form-label">Auto-refresh</label>
      <select class="form-select" name="refresh">
        <option value="0"<?= !$autoRefresh ? ' selected' : '' ?>>Off</option>
        <option value="1"<?= $autoRefresh ? ' selected' : '' ?>>Every <?= $refreshSeconds ?> sec</option>
      </select></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100">Filter</button></div>
  </form>
  <p class="text-muted"><?= number_format($total) ?> log file(s) shown — page <?= $pageNum ?> of <?= $pages ?>.
     Hidden types can be turned back on in Settings.</p>
  <div class="zxmg-logbar"><label class="form-label" for="zxmgLogSearch">Search this page instantly</label>
<input class="form-control" type="search" id="zxmgLogSearch" placeholder="Type to filter the rows / entries shown below&hellip;">
<small>Instant filter of what is on this page. Use Search + Filter above to search every log file / entry.</small></div>
  <div class="table-responsive">
  <table class="table table-sm table-striped align-middle" id="zxmgLogTable">
    <thead><tr><th>File</th><th>Type</th><th>Size</th><th>Modified</th><th>Age</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php if (!$pageRows) { ?><tr><td colspan="6" class="text-muted">No log files match.</td></tr><?php } ?>
    <?php foreach ($pageRows as $row) { ?>
      <tr>
        <td><a href="<?= zdl_link('tab=view&file=' . urlencode($row['name'])) ?>"><?= zdl_e($row['name']) ?></a></td>
        <td><span class="badge bg-secondary"><?= zdl_e($row['type']) ?></span></td>
        <td><?= zdl_e(ZenxDisplayLogsManager::humanSize($row['size'])) ?></td>
        <td><?= zdl_e(date('Y-m-d H:i:s', $row['mtime'])) ?></td>
        <td><?= zdl_e(ZenxDisplayLogsManager::humanAge($row['mtime'])) ?></td>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-outline-primary" href="<?= zdl_link('tab=view&file=' . urlencode($row['name'])) ?>">View</a>
          <a class="btn btn-sm btn-outline-secondary" href="<?= zdl_link('action=download&file=' . urlencode($row['name']) . '&securityToken=' . urlencode($token)) ?>">Download</a>
          <form method="post" class="d-inline" action="<?= zdl_link('tab=logs&action=delete_single') ?>"
                onsubmit="return confirm('Delete this log file?\n<?= zdl_e(addslashes($row['name'])) ?>');">
            <input type="hidden" name="securityToken" value="<?= zdl_e($token) ?>">
            <input type="hidden" name="file" value="<?= zdl_e($row['name']) ?>">
            <input type="hidden" name="confirm" value="1">
            <button class="btn btn-sm btn-outline-danger">Delete</button>
          </form>
        </td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  </div>
  <?php if ($pages > 1) { ?>
  <nav><ul class="pagination">
    <?php for ($i = 1; $i <= $pages; $i++) { ?>
    <li class="page-item<?= $i === $pageNum ? ' active' : '' ?>"><a class="page-link"
      href="<?= zdl_link('tab=logs&page=' . $i . '&type=' . $typeFilter . ($q !== '' ? '&q=' . urlencode($q) : '') . ($autoRefresh ? '&refresh=1' : '')) ?>"><?= $i ?></a></li>
    <?php } ?>
  </ul></nav>
  <?php } ?>

  <div class="card mt-4"><div class="card-body">
    <h2 class="h5">Housekeeping</h2>
    <div class="row g-3">
      <div class="col-md-6">
        <form method="post" action="<?= zdl_link('tab=logs&action=delete_older') ?>"
              onsubmit="return confirm('Delete logs older than the chosen number of days? This cannot be undone.');">
          <input type="hidden" name="securityToken" value="<?= zdl_e($token) ?>">
          <label class="form-label">Delete logs older than (days)</label>
          <div class="input-group">
            <input class="form-control" type="number" name="days" min="0" max="36500" value="<?= $keepDays ?>">
            <button class="btn btn-warning">Delete older</button>
          </div>
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="confirm" value="1" id="zdlOlderConfirm" required>
            <label class="form-check-label" for="zdlOlderConfirm">I understand — about <?= number_format($olderCount) ?> file(s) are older than <?= $keepDays ?> day(s) right now.</label>
          </div>
        </form>
      </div>
      <div class="col-md-6">
        <form method="post" action="<?= zdl_link('tab=logs&action=delete_all') ?>"
              onsubmit="return confirm('Delete ALL log files? This cannot be undone.');">
          <input type="hidden" name="securityToken" value="<?= zdl_e($token) ?>">
          <label class="form-label">Delete all <?= number_format($stats['count']) ?> log file(s)</label>
          <div class="input-group">
            <input class="form-control" name="confirm_text" placeholder="Type DELETE to confirm" autocomplete="off">
            <button class="btn btn-danger">Delete all</button>
          </div>
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="confirm" value="1" id="zdlAllConfirm" required>
            <label class="form-check-label" for="zdlAllConfirm">I understand every .log file in logs/ will be deleted.</label>
          </div>
        </form>
      </div>
    </div>
  </div></div>

<?php } elseif ($tab === 'view') {
    $path = ZenxDisplayLogsManager::resolveSafe($file);
    if ($path === null) { ?>
  <div class="alert alert-danger">Log file not found or not allowed: <?= zdl_e($file) ?></div>
  <p><a class="btn btn-secondary" href="<?= zdl_link('tab=logs') ?>">Back to logs</a></p>
<?php } else {
    [$entries, $truncated, $bytesRead] = ZenxDisplayLogsManager::readEntries($path);
    $counts = array_fill_keys(array_merge(['all'], ZenxDisplayLogsManager::SEVERITIES), 0);
    foreach ($entries as $entry) { $counts['all']++; $counts[$entry['severity']]++; }
    $filtered = $entries;
    if ($severity !== 'all') {
        $filtered = array_values(array_filter($filtered, static fn($e) => $e['severity'] === $severity));
    }
    if ($q !== '') {
        $filtered = array_values(array_filter($filtered,
            static fn($e) => stripos($e['text'], $q) !== false));
    }
    $total = count($filtered);
    $pages = max(1, (int)ceil($total / $perPage));
    if ($pageNum > $pages) $pageNum = $pages;
    $pageEntries = array_slice($filtered, ($pageNum - 1) * $perPage, $perPage);
    $size = (int)@filesize($path);
    $mtime = (int)@filemtime($path);
    $baseParams = 'tab=view&file=' . urlencode($file) . '&severity=' . $severity
        . ($q !== '' ? '&q=' . urlencode($q) : '') . '&redact=' . ($redact ? '1' : '0')
        . ($autoRefresh ? '&refresh=1' : '');
?>
  <h2 class="h5"><?= zdl_e($file) ?></h2>
  <p class="text-muted"><?= zdl_e(ZenxDisplayLogsManager::humanSize($size)) ?> ·
     modified <?= zdl_e(date('Y-m-d H:i:s', $mtime)) ?> (<?= zdl_e(ZenxDisplayLogsManager::humanAge($mtime)) ?>) ·
     <?= number_format($counts['all']) ?> entries read<?= $truncated ? ' (huge log: showing the last ' . zdl_e(ZenxDisplayLogsManager::humanSize(ZenxDisplayLogsManager::MAX_VIEW_BYTES)) . ' only)' : '' ?>,
     newest first.</p>
  <?php if (!$redact) { ?>
  <div class="alert alert-warning">Redaction is OFF for this view — passwords, tokens and keys in the log may be visible. Downloads stay redacted.</div>
  <?php } ?>
  <form method="get" class="row g-2 mb-3">
    <input type="hidden" name="cmd" value="zenx_display_logs">
    <input type="hidden" name="tab" value="view">
    <input type="hidden" name="file" value="<?= zdl_e($file) ?>">
    <div class="col-md-4"><label class="form-label">Search in log</label>
      <input class="form-control" name="q" value="<?= zdl_e($q) ?>" placeholder="text, file name, error…"></div>
    <div class="col-md-2"><label class="form-label">Severity</label>
      <select class="form-select" name="severity">
        <?php foreach (['all' => 'All', 'fatal' => 'Fatal', 'warning' => 'Warning', 'notice' => 'Notice', 'deprecated' => 'Deprecated', 'other' => 'Other'] as $v => $label) { ?>
        <option value="<?= $v ?>"<?= $severity === $v ? ' selected' : '' ?>><?= $label ?> (<?= number_format($counts[$v]) ?>)</option>
        <?php } ?>
      </select></div>
    <div class="col-md-2"><label class="form-label">Redact credentials</label>
      <select class="form-select" name="redact">
        <option value="1"<?= $redact ? ' selected' : '' ?>>On</option>
        <option value="0"<?= !$redact ? ' selected' : '' ?>>Off</option>
      </select></div>
    <div class="col-md-2"><label class="form-label">Auto-refresh</label>
      <select class="form-select" name="refresh">
        <option value="0"<?= !$autoRefresh ? ' selected' : '' ?>>Off</option>
        <option value="1"<?= $autoRefresh ? ' selected' : '' ?>>Every <?= $refreshSeconds ?> sec</option>
      </select></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100">Filter</button></div>
  </form>
  <p>
    <a class="btn btn-sm btn-secondary" href="<?= zdl_link('tab=logs') ?>">Back to logs</a>
    <a class="btn btn-sm btn-outline-secondary" href="<?= zdl_link('action=download&file=' . urlencode($file) . '&securityToken=' . urlencode($token)) ?>">Download (redacted)</a>
  </p>
  <form method="post" class="mb-3" action="<?= zdl_link('tab=logs&action=delete_single') ?>"
        onsubmit="return confirm('Delete this log file?\n<?= zdl_e(addslashes($file)) ?>');">
    <input type="hidden" name="securityToken" value="<?= zdl_e($token) ?>">
    <input type="hidden" name="file" value="<?= zdl_e($file) ?>">
    <input type="hidden" name="confirm" value="1">
    <button class="btn btn-sm btn-outline-danger">Delete this log</button>
  </form>
  <p class="text-muted"><?= number_format($total) ?> matching entr<?= $total === 1 ? 'y' : 'ies' ?> — page <?= $pageNum ?> of <?= $pages ?> (<?= $perPage ?> per page).</p>
  <div class="zxmg-logbar"><label class="form-label" for="zxmgLogSearch">Search this page instantly</label>
<input class="form-control" type="search" id="zxmgLogSearch" placeholder="Type to filter the rows / entries shown below&hellip;">
<small>Instant filter of what is on this page. Use Search + Filter above to search every log file / entry.</small></div>
  <?php if (!$pageEntries) { ?><div class="alert alert-info">No entries match this filter.</div><?php } ?>
  <?php foreach ($pageEntries as $entry) {
      $text = $redact ? ZenxDisplayLogsManager::redact($entry['text']) : $entry['text'];
      $badge = ['fatal' => 'bg-danger', 'warning' => 'bg-warning text-dark',
          'notice' => 'bg-primary', 'deprecated' => 'bg-secondary', 'other' => 'bg-light text-dark'][$entry['severity']];
  ?>
  <div class="zdl-entry zdl-<?= zdl_e($entry['severity']) ?>"><span class="badge zdl-badge <?= $badge ?>"><?= zdl_e($entry['severity']) ?></span> <?= zdl_e($text) ?></div>
  <?php } ?>
  <?php if ($pages > 1) { ?>
  <nav><ul class="pagination">
    <?php if ($pageNum > 1) { ?><li class="page-item"><a class="page-link" href="<?= zdl_link($baseParams . '&page=' . ($pageNum - 1)) ?>">« Newer</a></li><?php } ?>
    <?php for ($i = 1; $i <= $pages; $i++) { ?>
    <li class="page-item<?= $i === $pageNum ? ' active' : '' ?>"><a class="page-link" href="<?= zdl_link($baseParams . '&page=' . $i) ?>"><?= $i ?></a></li>
    <?php } ?>
    <?php if ($pageNum < $pages) { ?><li class="page-item"><a class="page-link" href="<?= zdl_link($baseParams . '&page=' . ($pageNum + 1)) ?>">Older »</a></li><?php } ?>
  </ul></nav>
  <?php } ?>
<?php } ?>

<?php } elseif ($tab === 'settings') {
    $boolFields = [
        'ZENX_DISPLAY_LOGS_ENABLED' => ['Display Logs Enabled', $enabled],
        'ZENX_DISPLAY_LOGS_REDACT_DEFAULT' => ['Redact Credentials By Default', $redactDefault],
        'ZENX_DISPLAY_LOGS_SHOW_ADMIN' => ['Show Admin Logs (myDEBUG-adm)', $showAdmin],
        'ZENX_DISPLAY_LOGS_SHOW_CATALOG' => ['Show Catalog Logs (myDEBUG)', $showCatalog],
        'ZENX_DISPLAY_LOGS_SHOW_OTHER' => ['Show Other .log Files', $showOther],
    ];
?>
  <form method="post" action="<?= zdl_link('tab=settings&action=save_settings') ?>">
    <input type="hidden" name="securityToken" value="<?= zdl_e($token) ?>">
    <div class="row g-3">
      <?php foreach ($boolFields as $key => [$label, $value]) { ?>
      <div class="col-md-4"><label class="form-label"><?= zdl_e($label) ?></label>
        <select class="form-select" name="<?= $key ?>">
          <option value="true"<?= $value ? ' selected' : '' ?>>Yes</option>
          <option value="false"<?= !$value ? ' selected' : '' ?>>No</option>
        </select></div>
      <?php } ?>
      <div class="col-md-4"><label class="form-label">Entries per page (10–1000)</label>
        <input class="form-control" type="number" min="10" max="1000" name="ZENX_DISPLAY_LOGS_LINES_PER_PAGE" value="<?= $perPage ?>"></div>
      <div class="col-md-4"><label class="form-label">Keep logs / delete-older default (days)</label>
        <input class="form-control" type="number" min="0" max="3650" name="ZENX_DISPLAY_LOGS_KEEP_DAYS" value="<?= $keepDays ?>">
        <div class="form-text">Nothing is deleted automatically — this only sets the housekeeping default.</div></div>
      <div class="col-md-4"><label class="form-label">Auto-refresh interval (seconds, 5–300)</label>
        <input class="form-control" type="number" min="5" max="300" name="ZENX_DISPLAY_LOGS_REFRESH_SECONDS" value="<?= $refreshSeconds ?>"></div>
    </div>
    <p class="text-muted mt-3">Downloads are always redacted, even when display redaction is off.
       Only files inside the store <code>logs/</code> folder can be viewed or deleted;
       symlinks pointing outside that folder are never followed, and huge logs are
       tail-read (last <?= zdl_e(ZenxDisplayLogsManager::humanSize(ZenxDisplayLogsManager::MAX_VIEW_BYTES)) ?>).</p>
    <button class="btn btn-success">Save settings</button>
  </form>
<?php } ?>

  <p class="text-muted small mt-4">zenX Display Logs <?= ZenxDisplayLogsManager::VERSION ?> · Tools &gt; zenX Display Logs</p>
</div>
<?php if ($autoRefresh && $enabled && $tab !== 'settings') { ?>
<script>setTimeout(function(){ window.location.reload(); }, <?= $refreshSeconds * 1000 ?>);</script>
<?php } ?>
<script>
(function(){var i=document.getElementById('zxmgLogSearch');if(!i)return;
i.addEventListener('input',function(){var q=i.value.toLowerCase();
document.querySelectorAll('#zxmgLogTable tbody tr,.zdl-entry').forEach(function(r){
r.style.display=(!q||r.textContent.toLowerCase().indexOf(q)>-1)?'':'none';});});})();
</script>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
