<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Maintenance scan screen writes: the schedule of
 * the scheduled scan (daily, weekly, monthly or by hand only) into the scan's
 * config_text row. Scan now, a finding's buttons and the tools each go to
 * their own api.php action.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');

// Only a posted choice is written: a form drawn before the row existed, or
// without it, leaves the stored schedule alone. The row is read as it is
// now, so a scan that ran since the page was drawn keeps its lines.
$mscan_posted = post_value('maintenance_scan_schedule');

if (is_string($mscan_posted) && ($mscan_posted !== '') && pg_schema_has('config_text')) {
    $mscan_state = pg_maintenance_scan_state(json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_MAINTENANCE_SCAN_STATE) . "'"), true));
    $mscan_schedule = pg_maintenance_scan_schedule_value($mscan_posted);

    if ($mscan_state['schedule'] !== $mscan_schedule) {
        $mscan_state['schedule'] = $mscan_schedule;
        pg_config_text_save(PG_MAINTENANCE_SCAN_STATE, json_encode($mscan_state));
    }
}
