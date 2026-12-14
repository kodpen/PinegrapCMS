<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Maintenance scan, the scheduled run: when the schedule of Site Settings ›
 * Maintenance scan says a scan is due (a day, seven days or a calendar month
 * after the last one; never while it is "By hand only"), one run of the
 * System Status checks, the maintenance tools and the Security Scan
 * (includes/fn/maintenance_scan.php). It fixes nothing: it writes the lines
 * to the scan's state and sends one operations alert for the lines not told
 * yet.
 *
 * Run by the general job's dispatcher (heavy lane) or from the command line.
 * A run stops after its time budget, or at once while Scan now holds the
 * scan, and the next one carries on where it stopped: an unfinished run asks
 * to be due again in a minute. A tick when nothing is due ends at once.
 *
 * security_scan_job.php runs this script: the Security Scan follows this
 * schedule and its files are walked once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once('init.php');

// A web request must come from a signed-in manager, the gate of the scan's
// own Scan now: anybody else could make the server read its files for the
// whole budget.
if (!pg_cron_is_background_run()) {
    $user = validate_user();
    validate_area_access($user, 'manager');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');

if (!pg_maintenance_scan_due(pg_maintenance_scan_stored_state(), time())) {
    pg_cron_ran('maintenance_scan_job');
    return;
}

$maintenance_scan = pg_maintenance_scan_run(pg_cron_time_left(defined('SEO_ANALYZE_TIME_BUDGET') ? (int) SEO_ANALYZE_TIME_BUDGET : 120), true);

// Busy: Scan now holds the scan and carries it to its end.
if ($maintenance_scan['done'] || $maintenance_scan['busy']) {
    pg_cron_ran('maintenance_scan_job');
} else {
    pg_cron_due_again('maintenance_scan_job', 60);
}
