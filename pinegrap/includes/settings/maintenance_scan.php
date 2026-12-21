<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - the Maintenance scan: the head with what the last scan
 * found and Scan now, then the rows Problems, Tools, Quarantine and ignored
 * and Schedule.
 *
 * Problems lists only what a check found wrong (includes/fn/maintenance_scan.php);
 * the Tools row is the maintenance tools' list (includes/fn/maintenance_tools.php);
 * Quarantine and ignored holds the Security Scan's findings that are no
 * longer open. The pane's form saves only the Schedule: Scan now goes to
 * api.php maintenance_scan_step, a finding's buttons to security_scan_act,
 * a tool's button to its own job. Every button is type="button" with
 * no-submit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');

$mscan_view = pg_maintenance_scan_view((int) $user['role'], $user);
$mscan_parts = array();

// ── The head ──
$pg_settings_cards[] = '
    <div class="pg-set-card mb-3">' . $mscan_view['head'] . '
    </div>';

// ── Problems ──
// Read only: the lines, a single finding's own buttons, a grouped line's
// findings, where a line with no fix is settled.
$mscan_parts['scan'] = array('html' => '
    <div id="pgset-scan" class="pg-set-card">
        <div class="card">
            <div class="card-body" id="pg_mscan_problems">' . ($mscan_view['ready'] ? $mscan_view['problems'] : '
                <p class="pg-text-2 mb-0">' . h(lang('The scan is ready once the upgrade has run.')) . '</p>') . '
            </div>
        </div>
    </div>') + $mscan_view['faces']['scan'];

// ── Tools ──
// The maintenance tools of the old dashboard's System Status widget, from the
// same list: one line a tool, its button answering under it. The row is left
// out when a person may see none of them.
//
// Two lines of the row come from the system status checks, whose ten-minute
// cache is rebuilt inside the request that finds it stale: the file hashes,
// the write permission walk and the CA store probe took 12 s there. The
// dialog (and its search index, which draws every pane) is drawn from the
// cache alone; without it the row arrives after the pane through api.php
// maintenance_tools_row. The page path has no script and reads the checks.
$mscan_status = !empty($pg_settings_in_dialog) ? pg_system_status_cache_read() : null;

if (!empty($pg_settings_in_dialog) && ($mscan_status === null)) {
    $mscan_tools = array(
        'html' => pg_maintenance_tools_row_later_html(),
        'face' => pg_maintenance_tools_row_later_face(),
        'later' => true,
    );
} else {
    $mscan_tools = pg_maintenance_tools_row_part($mscan_status, (int) $user['role']);
}

if ($mscan_tools) {
    $mscan_parts['tools'] = array('html' => '
    <div id="pgset-tools" class="pg-set-card">
        <div class="card">
            <div class="card-body" id="pg_mscan_tools"' . (!empty($mscan_tools['later']) ? ' data-pg-later aria-busy="true"' : '') . '>
                ' . $mscan_tools['html'] . '
            </div>
        </div>
    </div>') + $mscan_tools['face'];
}

// ── Quarantine and ignored ──
$mscan_parts['scan-kept'] = array('html' => '
    <div id="pgset-scan-kept" class="pg-set-card">
        <div class="card">
            <div class="card-body">
                <p class="pg-text-2 mb-3">' . h(lang('A quarantined file is kept where the server never runs it; Restore puts it back. An ignored finding is not listed as a problem until you reopen it.')) . '</p>
                <div id="pg_scan_list">' . $mscan_view['list'] . '</div>
            </div>
        </div>
    </div>') + $mscan_view['faces']['scan-kept'];

// ── Schedule ──
// The one thing the dialog's Save writes (maintenance_scan.save.php).
$mscan_parts['scan-schedule'] = array('html' => '
    <div id="pgset-scan-schedule" class="pg-set-card">
        <div class="card">
            <div class="card-body">' . $mscan_view['schedule'] . '
            </div>
        </div>
    </div>') + $mscan_view['faces']['scan-schedule'];

// ── The rows ──
$mscan_rows = array();

foreach (pg_maintenance_scan_fold_order() as $mscan_key) {
    if (isset($mscan_parts[$mscan_key])) {
        $mscan_rows[] = array('key' => $mscan_key) + $mscan_parts[$mscan_key] + pg_maintenance_scan_fold_face($mscan_key);
    }
}

$pg_settings_cards[] = pg_settings_fold($mscan_rows);
