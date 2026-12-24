<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Scheduled job: overdue receivable reminders. Sends the period's digest of
 * sales invoices that have newly passed the reminder threshold, over the
 * channels chosen on the ERP settings card, and, with ERP_OVERDUE_FOLLOWUP on,
 * opens a Workspace collection follow-up for each. The decision and the wording live
 * in includes/erp/notify.php; this script only decides who may start it.
 *
 * Runs from the job dispatcher, from a crontab line, or by hand from the
 * panel by somebody who may use the ERP.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// A background run (crontab, or the general job's dispatcher) has no user.
// Every other request is a web request and must come from a signed-in user
// who may use the ERP, the same gate the ERP screens use.
if (!pg_cron_is_background_run()) {
    $user = validate_user();

    if (!validate_erp_access($user, 'write')) {
        exit();
    }
}

// While maintenance mode holds, the reminders wait (pg_cron_waits()): nothing
// is stamped or recorded, and the first run after it sends this period's.
pg_cron_wait_for_maintenance('erp_overdue_job');

// One run at a time, whoever starts it: a crontab line and a request from the
// panel take the job's lock in cron_runs as the general job's dispatcher does
// (it has taken it already for a dispatched run, and releases it
// itself). The run is stamped as sent only at its end, so two runs side by
// side both found the reminders due and mailed and texted every customer twice.
// A request from the panel while a run is working goes to its screen.
if (!defined('PG_CRON_DISPATCH')) {
    if (!pg_cron_claim('erp_overdue_job')) {
        if (!pg_cron_is_background_run()) {
            go(PATH . SOFTWARE_DIRECTORY . '/erp_dashboard.php');
        }

        exit();
    }

    register_shutdown_function('pg_cron_release', 'erp_overdue_job');
}

$result = array('ran' => false, 'reason' => 'off');

// The module switched off is not a failure: the run is recorded so the
// scheduled-task health indicator stays green, and nothing else happens.
if (defined('ERP_ENABLED') && ERP_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    // An invoice of 0 owes nothing: one still stored as issued is marked paid,
    // whether or not the reminders are on. Both writers store it paid, so a
    // count in the log after the first run names a writer that does not.
    $zero_invoices = erp_zero_invoices_settle();

    if ($zero_invoices > 0) {
        log_activity(lang(array('string' => 'daily ERP job marked {var:1} issued invoice(s) of 0 as paid', 'vars' => array($zero_invoices))), 'UNKNOWN');
    }

    $result = erp_overdue_check(false, true);
}

// Scheduled-task health, the same as the other jobs record.
if (function_exists('pg_cron_ran')) {
    pg_cron_ran('erp_overdue_job');
}

// The summary is for a person running the script by hand; under the general
// job's dispatcher printed text goes to the site log (pg_cron_dispatch_output()).
if ((php_sapi_name() === 'cli') && !defined('PG_CRON_DISPATCH')) {
    print 'overdue reminders: ' . ($result['ran']
        ? ('sent, ' . count($result['new']) . ' new, ' . count($result['second'] ?? array()) . ' second, ' . (int) ($result['customers']['sent'] ?? 0) . ' customer(s) e-mailed, ' . (int) ($result['customers']['texted'] ?? 0) . ' texted')
        : ('skipped (' . $result['reason'] . ')')) . "\n";
    print 'collection follow-ups: ' . ((defined('ERP_OVERDUE_FOLLOWUP') && ERP_OVERDUE_FOLLOWUP) ? ((int) ($result['followups'] ?? 0) . ' opened') : 'off') . "\n";
} elseif (!pg_cron_is_background_run()) {
    // Started by hand from the panel: back to the dashboard, which shows the
    // standing overdue total whether or not a digest went out.
    go(PATH . SOFTWARE_DIRECTORY . '/erp_dashboard.php');
}
