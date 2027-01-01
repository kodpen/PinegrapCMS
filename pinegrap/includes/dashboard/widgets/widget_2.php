<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widget 2 - System Status: the health score and the actions an operator can take.
 *
 * Loaded and called by includes/dashboard/widgets.php; see that file for the
 * contract every widget follows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_WIDGETS')) {
    exit;
}

function pg_dashboard_widget_2($request, $user)
{
    // ── System status ───────────────────────────────────────
    //
    // Two panels across a double-width card. On the left one score
    // for "is this installation healthy", drawn as a gauge, over a
    // tile per reading. On the right the things an operator can
    // actually do about it, one to a line.
    //
    // The split is the point. This was a single grid in which
    // "SSL · OK" and "Cache · Clear" were the same shape --
    // a reading and a button drawn identically, four characters
    // wide. A reading is read; a job is pressed, and a job needs
    // room for a verb and for the sentence that says what pressing
    // it will do.
    //
    // Order on the right is by state, not by run order: whatever
    // has a problem is the first line. Anything that opens -- a
    // per-job run list, the answer from a sweep -- opens directly
    // under its own line and pushes the rest down, instead of in a
    // box at the foot of the card that several rows pointed at.
    //
    // The checks themselves are in functions.php and are cached
    // there for ten minutes -- several of them stat the filesystem
    // or open a socket. This widget only renders.
    //
    // Role gate matches the screens the rows link to: software_update.php
    // requires manager or above; the Backup line links to backups.php for
    // the Administrator only (pg_maintenance_tools_list()).
    if ($user['role'] < 3) {

        $status = get_system_status_checks();

        $health_score = isset($status['score']) ? (int) $status['score'] : 0;
        $health_checks = isset($status['checks']) && is_array($status['checks'])
            ? $status['checks']
            : array();

        // The gauge -- its colour band, the gradient laid along the
        // arc, the pixel matrix and the glow layers -- is drawn by
        // pg_health_gauge() (includes/fn/health_gauge.php), which the
        // new dashboard's System Status card draws too.

        // ── Which side a check lands on ─────────────────────
        //
        // functions.php marks the four that are jobs rather than
        // readings ($job_titles there): the rules file, the backup,
        // the update and the scheduled tasks. Each has somewhere to
        // go or something to press, so each becomes a line on the
        // right. Everything else is a reading and stays a tile.
        $reading_checks = array();

        foreach ($health_checks as $health_check) {
            if (empty($health_check['job'])) {
                $reading_checks[] = $health_check;
            }
        }

        // ── Readings ────────────────────────────────────────
        //
        // One chip a reading, drawn by pg_system_status_chips()
        // (includes/fn/health_gauge.php), which the new dashboard's
        // System Status card draws too.
        //
        // The Mailboxes card is gated by the Workspace settings right, not
        // by a role, so the reader's answer is passed in.
        $mailboxes_open = pg_system_status_mailboxes_open($user);
        $output_checks = pg_system_status_chips($reading_checks, $user['role'], 'system_status_detail_', array(), $mailboxes_open);

        // ── The jobs column ─────────────────────────────────
        //
        // The checks that are jobs, the tools, storage and the device's
        // notifications, one line each, from the one list Site Settings'
        // Tools row reads too (includes/fn/maintenance_tools.php). Who may
        // press what is decided there, by the role each endpoint asks for.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

        $output_jobs = pg_maintenance_tools_widget_html(
            pg_maintenance_tools_list(pg_maintenance_tools_facts($status), (int) $user['role'], null, $mailboxes_open)
        );

        $output_data = '
        <div class="card-body p-0 pg-split">
            <div class="pg-split-half pg-split-pinned">
                ' . pg_health_gauge($health_score, 'classic', pg_system_status_security_problem($health_checks)) . pg_health_gauge_flow_script() . '
                <div class="pg-checks pg-split-scroll">
                    ' . $output_checks . '
                </div>
            </div>
            <div class="pg-split-half pg-split-pinned">
                <div class="pg-jobs-heading">' . lang('Maintenance and tools') . '</div>
                <div class="pg-jobs pg-split-scroll">
                    ' . $output_jobs . '
                </div>
            </div>
        </div>' . pg_server_rules_ask_script($user['role']);

        $response = array(
            'status' => 'success',
            'message' => 'Action Success',
            'data' => $output_data,
        );
        return $response;
    } else {
        $response = array(
            'status' => 'error',
            'message' => 'Access denied'
        );
        return $response;
    }
}
