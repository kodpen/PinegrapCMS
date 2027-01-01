<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Fix the selected, in the Maintenance scan: the plan of one run (which
 * ticked lines run, in which order, which are refused and why), the confirm
 * that names what a run moves, and the run itself. A run fixes exactly the
 * ids the request sent, reads each line again from the scan's current
 * result and calls what the single buttons call: the jobs below, shared
 * with the System Status widget's actions (includes/panel/system.php), and
 * pg_security_finding_act() for a finding.
 *
 * Only a person in the panel runs a fix: a scheduled scan, the API and MCP
 * never call this module.
 *
 * Everything above the "Disk and database" line is pure but for lang()
 * and h().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');

// Seconds one Fix the selected request works; what it does not reach is
// answered "Not run yet" and sent again by the client.
define('PG_MAINTENANCE_SCAN_FIX_SECONDS', 8);

// Lines the confirm names before it counts the rest as "+N more".
define('PG_MAINTENANCE_SCAN_FIX_CONFIRM_LINES', 10);

/**
 * The finding ids a security line acts on: its own, or each of its group.
 *
 * @param array $line
 * @return int[]
 */
function pg_maintenance_scan_fix_findings(array $line)
{
    if (!empty($line['finding'])) {
        return array((int) $line['finding']);
    }

    $ids = array();

    foreach (isset($line['items']) ? (array) $line['items'] : array() as $item) {
        if (is_array($item) && !empty($item['finding'])) {
            $ids[] = (int) $item['finding'];
        }
    }

    return $ids;
}

/**
 * The plan of one run: the ticked ids that run, safe fixes first and then
 * the ones that ask, each kind in the list's order; the others refused with
 * their reason. Only the ids sent are looked at, never the rest of the list.
 *
 * Reasons: settled (the id is no longer a line), none (no fix with one
 * click), role (the fix is above the person's role), protected (a server
 * settings file is never quarantined), note (Ignore without its note).
 *
 * @param mixed   $ids   the ticked ids of the request
 * @param array[] $lines the scan's current lines as an administrator sees them
 * @param int     $role  the person's role
 * @param mixed   $note  the Ignore note of the request
 * @return array run (ids in order), lines (id => line), refused (id => reason), asks (bool)
 */
function pg_maintenance_scan_fix_plan($ids, array $lines, $role, $note)
{
    $by_id = array();

    foreach ($lines as $line) {
        $by_id[$line['id']] = $line;
    }

    $wanted = array();

    foreach (is_array($ids) ? $ids : array() as $id) {
        if (is_string($id) && ($id !== '')) {
            $wanted[$id] = true;
        }
    }

    $has_note = function_exists('pg_security_note_clean') ? (pg_security_note_clean($note) !== '') : (trim((string) $note) !== '');
    $refused = array();
    $chosen = array();

    foreach (array_keys($wanted) as $id) {
        if (!isset($by_id[$id])) {
            $refused[$id] = 'settled';
            continue;
        }

        $fix = $by_id[$id]['fix'];

        if (!in_array($fix['kind'], array('safe', 'asks'), true)) {
            $refused[$id] = 'none';
        } elseif ((int) $role > (int) $fix['role']) {
            $refused[$id] = 'role';
        } elseif (($fix['action'] === 'quarantine') && ($by_id[$id]['key'] === 'file_server_config')) {
            $refused[$id] = 'protected';
        } elseif (($fix['action'] === 'ignore') && !$has_note) {
            $refused[$id] = 'note';
        } else {
            $chosen[$id] = true;
        }
    }

    $run = array();
    $picked = array();

    foreach (array('safe', 'asks') as $kind) {
        foreach ($lines as $line) {
            if (isset($chosen[$line['id']]) && ($line['fix']['kind'] === $kind)) {
                $run[] = $line['id'];
                $picked[$line['id']] = $line;
            }
        }
    }

    return array(
        'run'     => $run,
        'lines'   => $picked,
        'refused' => $refused,
        'asks'    => in_array(true, array_map(function ($line) {
            return $line['fix']['kind'] === 'asks';
        }, array_values($picked)), true),
    );
}

/**
 * Why a line was not run, in the person's words.
 *
 * @param string $reason a reason of pg_maintenance_scan_fix_plan(), or later
 * @param array  $line   the line, for role
 * @return string
 */
function pg_maintenance_scan_fix_refusal($reason, array $line)
{
    switch ((string) $reason) {
        case 'settled':
            return lang('Already settled');
        case 'role':
            return pg_maintenance_scan_who_can(isset($line['fix']['role']) ? (int) $line['fix']['role'] : 0);
        case 'protected':
            return lang('A server settings file is never moved to quarantine.');
        case 'note':
            return lang('Write why they are ignored first.');
        case 'later':
            return lang('Not run yet');
    }

    return lang('Not fixed with one click.');
}

/**
 * The line above the list when a run ends: "3 fixed, 1 could not be fixed".
 *
 * @param array $counts fixed, failed, refused
 * @return string
 */
function pg_maintenance_scan_fix_summary(array $counts)
{
    $fixed = (int) $counts['fixed'];
    $parts = array(($fixed > 0) ? lang(array('string' => '{var:1} fixed', 'vars' => $fixed)) : lang('Nothing was fixed'));

    if ((int) $counts['failed'] > 0) {
        $parts[] = lang(array('string' => '{var:1} could not be fixed', 'vars' => (int) $counts['failed']));
    }

    if ((int) $counts['refused'] > 0) {
        $parts[] = lang(array('string' => '{var:1} refused', 'vars' => (int) $counts['refused']));
    }

    return implode(', ', $parts);
}

/**
 * The result above the list when a run ends: teal when nothing failed,
 * amber otherwise.
 *
 * @param array $counts fixed, failed, refused of the whole run
 * @return string HTML
 */
function pg_maintenance_scan_fix_result_html(array $counts)
{
    $clean = ((int) $counts['failed'] === 0) && ((int) $counts['refused'] === 0) && ((int) $counts['fixed'] > 0);

    return '<div class="pg-result mb-3"><span class="pg-icon-tile ' . ($clean ? 'pg-tone-teal' : 'pg-tone-amber') . '" aria-hidden="true"><i class="bi ' . ($clean ? 'bi-check-lg' : 'bi-exclamation-triangle') . '"></i></span>'
        . '<div><span class="pg-result-title">' . h(pg_maintenance_scan_fix_summary($counts)) . '</span></div></div>';
}

/**
 * What a ticked line moves, for the confirm: a red line for each file that
 * goes to quarantine or is deleted and for a setting that is turned off. A
 * safe fix and an Ignore move nothing.
 *
 * @param array $line
 * @return array[] kind (go), text
 */
function pg_maintenance_scan_fix_effects(array $line)
{
    $action = isset($line['fix']['action']) ? (string) $line['fix']['action'] : '';
    $effects = array();

    if ($action === 'quarantine') {
        $places = ((string) $line['place'] !== '') ? array((string) $line['place']) : array();

        foreach (isset($line['items']) ? (array) $line['items'] : array() as $item) {
            if (is_array($item) && ((string) $item['place'] !== '')) {
                $places[] = (string) $item['place'];
            }
        }

        foreach (array_unique($places) as $place) {
            // A file at the root or under includes/ sits among the software's
            // own files: the confirm says so, as moving one of those stops the site.
            $effects[] = array('kind' => 'go', 'text' => pg_security_place_in_reference_scope($place)
                ? lang(array('string' => '{var:1} is moved to quarantine out of the software\'s own folder; the site stops working if the software needs it', 'vars' => $place))
                : lang(array('string' => '{var:1} is moved to quarantine', 'vars' => $place)));
        }
    } elseif ($action === 'turn_off') {
        $effects[] = array('kind' => 'go', 'text' => lang('The System Info page is closed to all but Administrators'));
    } elseif ($action === 'clean_up') {
        // Clean Up deletes its whole list, as its own button does: the
        // retired places by name, a folder with the count of the files it
        // holds (the confirm shows no list), the rest in one line.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');
        $root = rtrim(PG_FUNCTIONS_DIR, '/\\') . '/';

        foreach (isset($line['items']) ? (array) $line['items'] : array() as $item) {
            if (is_string($item) && ($item !== '')) {
                $folder = is_dir($root . $item) && !is_link($root . $item);
                $effects[] = array('kind' => 'go', 'text' => pg_clean_up_deleted_text($item, $folder ? count(pg_clean_up_folder_files($root, $item)) : null));
            }
        }

        $effects[] = array('kind' => 'go', 'text' => lang('The rest of the Clean Up list is deleted too: cache files and files with no record in the file library'));
    } elseif ($action === 'visitor_cleanup') {
        foreach (isset($line['rows']) ? (array) $line['rows'] : array() as $row) {
            $effects[] = array('kind' => 'go', 'text' => lang(array('string' => '{var:1}: {var:2} are removed', 'vars' => array($row['label'], $row['when']))));
        }
    }

    return $effects;
}

/**
 * The confirm of a run with a line that asks, copied from "Confirm with its
 * effects", in the dialog's head, body and foot so the panel's rule scrolls
 * the body: the rose tile, the question, the effects (filled by the client
 * from the ticked rows; the first PG_MAINTENANCE_SCAN_FIX_CONFIRM_LINES by
 * name, then "+N more"), the note for an Ignore, Cancel quiet and the
 * danger button that names the count.
 *
 * @return string HTML
 */
function pg_maintenance_scan_fix_confirm_html()
{
    $effect = function ($kind, $icon, $text) {
        return '<li class="pg-effect pg-effect-' . $kind . '" data-pg-mscan-effect="' . $kind . '"><i class="bi ' . $icon . '" aria-hidden="true"></i><div>' . h($text) . '</div></li>';
    };

    return '
            <dialog class="dialog pg-dialog-centered" id="pg_mscan_confirm" aria-labelledby="pg_mscan_confirm_title" data-pg-question aria-modal="true" role="dialog"'
        . ' data-pg-title-one="' . h(lang('Fix 1 problem?')) . '" data-pg-title-many="' . h(lang('Fix {var:1} problems?')) . '"'
        . ' data-pg-button-one="' . h(lang('Fix 1 problem')) . '" data-pg-button-many="' . h(lang('Fix {var:1} problems')) . '"'
        . ' data-pg-lines="' . PG_MAINTENANCE_SCAN_FIX_CONFIRM_LINES . '" data-pg-more="' . h(lang('+{var:1} more')) . '">
                <div class="dialog-header align-items-start gap-3">
                    <span class="pg-icon-tile pg-icon-tile-lg pg-tone-rose" aria-hidden="true"><i class="bi bi-wrench-adjustable"></i></span>
                    <h5 class="dialog-title min-w-0" id="pg_mscan_confirm_title"></h5>
                </div>
                <div class="dialog-body">
                    <ul class="pg-card-inner pg-effects" id="pg_mscan_effects"></ul>
                    <template id="pg_mscan_effect_go">' . $effect('go', 'bi-x-circle-fill', '') . '</template>
                    <ul hidden>' . $effect('keep', 'bi-check-circle-fill', lang('Safe fixes run as they are'))
        . $effect('info', 'bi-info-circle-fill', lang('A quarantined file can be put back with Restore')) . '</ul>
                    <div class="mt-4" id="pg_mscan_note_box" hidden>
                        <label class="form-label" for="pg_mscan_note">' . h(lang('Why are they ignored?')) . '</label>
                        <input type="text" class="form-control" id="pg_mscan_note" maxlength="255"/>
                    </div>
                </div>
                <div class="dialog-footer">
                    <button type="button" class="pg-button pg-button-quiet no-submit" data-pg-mscan-cancel>' . h(lang('Cancel')) . '</button>
                    <button type="button" class="pg-button pg-button-danger no-submit" data-pg-mscan-go></button>
                </div>
            </dialog>';
}

/**
 * The state after fixed lines: they leave the stored lines at once, so the
 * head, the row's pill and a second person read them as settled. A fixed
 * check counts as clean.
 *
 * @param array    $state pg_maintenance_scan_state()
 * @param string[] $fixed ids
 * @return array
 */
function pg_maintenance_scan_fix_state_after(array $state, array $fixed)
{
    $gone = array_flip($fixed);
    $kept = array();

    foreach ($state['lines'] as $line) {
        if (!is_array($line) || !isset($line['id']) || !isset($gone[$line['id']])) {
            $kept[] = $line;
            continue;
        }

        if ($line['source'] === 'check') {
            $state['counts']['clean'] = min((int) $state['counts']['checks'], (int) $state['counts']['clean'] + 1);
        }

        unset($state['found_at'][$line['id']]);
    }

    $state['lines'] = $kept;

    return $state;
}

// ── Disk and database ──

/**
 * Write the missing web server rules: the job of the Web Server Rules
 * button and of a ticked line.
 *
 * @return array status (success, error), message, summary
 */
function pg_maintenance_job_server_config()
{
    $result = pg_server_config_repair(true);
    $scan_server = pg_server_config_detect_server();

    // The status widget renders from a ten-minute cache and would keep
    // reporting the rules as missing until it expired.
    pg_system_status_forget();

    if ($result['status'] !== 'success') {
        return array('status' => 'error', 'message' => $result['message'], 'summary' => lang('Failed'));
    }

    // Shown relative to the web root: an absolute path names the account and
    // the folder the site lives in. Separators are normalised first: on
    // Windows dirname() answers in backslashes.
    $backup = str_replace('\\', '/', $result['backup']);
    $root = rtrim(str_replace('\\', '/', dirname(PG_FUNCTIONS_DIR)), '/') . '/';

    if (strpos($backup, $root) === 0) {
        $backup = substr($backup, strlen($root));
    }

    // What was written and what the server follows are two things. On nginx
    // the message above already says that nothing is applied yet.
    $said = '';

    if ($scan_server !== 'nginx') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

        $asked = pg_server_rules_ask();

        // OpenLiteSpeed may follow the rules it had and not the new ones.
        $said = ' ' . ((($asked['state'] === 'run') && $result['applied'] && pg_server_config_openlitespeed())
            ? pg_server_rules_ask_remedy($scan_server)
            : pg_server_rules_ask_text($asked));
    }

    return array(
        'status'  => 'success',
        'message' => $result['message'] . $said . (($result['backup'] !== '') ? ' ' . lang(array('string' => 'The previous file was kept as {var:1}.', 'vars' => $backup)) : ''),
        'summary' => lang('Done'),
    );
}

/**
 * Open the folders and files the web server cannot write to.
 *
 * @return array status (success, partial, error), message, summary
 */
function pg_maintenance_job_write_permissions()
{
    $result = pg_write_permission_repair();

    log_activity(
        lang(array('string' => 'Write permissions repaired from the dashboard ({var:1}).', 'vars' => array($result['message']))),
        $_SESSION['sessionusername'] ?? ''
    );

    pg_system_status_forget();

    return array(
        'status'  => $result['status'],
        'message' => $result['message'],
        'summary' => ($result['status'] === 'success') ? lang('Done') : (($result['status'] === 'partial') ? lang('Partly') : lang('Failed')),
    );
}

/**
 * Replace data/cacert.pem with the current root certificate list.
 *
 * @return array status (success, unchanged, error), message, summary
 */
function pg_maintenance_job_ca_bundle()
{
    $result = pg_ca_bundle_update();

    log_activity(
        lang(array('string' => 'CA bundle update from the dashboard ({var:1}).', 'vars' => array($result['message']))),
        $_SESSION['sessionusername'] ?? ''
    );

    return array(
        'status'  => $result['status'],
        'message' => $result['message'],
        'summary' => ($result['status'] === 'error') ? lang('Failed') : (($result['status'] === 'unchanged') ? lang('Already current') : lang('Updated')),
    );
}

/**
 * The full CHECK TABLE sweep of the Tools row's table scan, repairing what it
 * can. It reads every row of every table, so the execution limit is lifted:
 * a sweep killed halfway leaves its report unwritten. A ticked Database
 * Health line runs pg_maintenance_job_database_fix() instead.
 *
 * @return array status (success, error), message, summary
 */
function pg_maintenance_job_database_deep()
{
    if (function_exists('set_time_limit')) { // disable_functions on some hosts
        pg_time_limit(0);
    }

    return pg_maintenance_database_job_result(check_and_repair_database_tables(true));
}

/**
 * The tables the Database Health fix checks again and repairs: those the
 * report marks broken ('error', or 'check_failed' where the check could not
 * run). A healthy or repaired table is never in the list, because CHECK TABLE
 * on a MyISAM or Aria table holds every write to it (an API call's log line
 * among them) for the whole read. With no report the light sweep runs first
 * and marks them. No database access but through $sweep.
 *
 * @param array|null $report table => list of states; null when there is none
 * @param callable   $sweep  the light sweep, called only without a report
 * @return string[] table names, sorted
 */
function pg_maintenance_database_fix_tables($report, $sweep)
{
    if (!is_array($report)) {
        $report = call_user_func($sweep);
    }

    $tables = array();

    foreach ((array) $report as $table => $states) {
        if (array_intersect((array) $states, array('error', 'check_failed'))) {
            $tables[] = (string) $table;
        }
    }

    sort($tables, SORT_STRING);

    return $tables;
}

/**
 * The report the Database Health line rests on: the last table sweep, read
 * from its cache whatever its age, without running one.
 *
 * @return array|null table => list of states; null when none was written
 */
function pg_maintenance_database_cached_report()
{
    $cache_file = PG_FUNCTIONS_DIR . '/data/temp/db_health_cache.json';

    if (!is_file($cache_file)) {
        return null;
    }

    $cache = json_decode((string) @file_get_contents($cache_file), true);

    return (is_array($cache) && isset($cache['report']) && is_array($cache['report'])) ? $cache['report'] : null;
}

/**
 * The Database Health fix of a ticked Maintenance scan line: the full CHECK
 * TABLE, and REPAIR where the engine has one, on the tables found broken
 * only. A healthy table stays unlocked; a broken one is locked while it is
 * repaired. The Tools row's table scan is pg_maintenance_job_database_deep().
 *
 * @return array status (success, error), message, summary
 */
function pg_maintenance_job_database_fix()
{
    $tables = pg_maintenance_database_fix_tables(pg_maintenance_database_cached_report(), function () {
        return check_and_repair_database_tables();
    });

    if (count($tables) === 0) {
        pg_system_status_forget();

        return array(
            'status'  => 'success',
            'message' => lang('No table was found broken.'),
            'summary' => lang(array('string' => '{var:1} issue(s)', 'vars' => array(pg_format_number(0, 0)))),
        );
    }

    if (function_exists('set_time_limit')) { // disable_functions on some hosts
        pg_time_limit(0);
    }

    // A sweep already running answers with the cached report: only the
    // listed tables count.
    $report = array_intersect_key(check_and_repair_database_tables(true, $tables), array_flip($tables));

    return pg_maintenance_database_job_result($report);
}

/**
 * The answer of a table sweep's job: a table left broken is an issue, a
 * repaired one is not.
 *
 * @param array $report table => list of states
 * @return array status (success, error), message, summary
 */
function pg_maintenance_database_job_result(array $report)
{
    $issues = 0;
    $repairs = 0;

    foreach ($report as $messages) {
        foreach ((array) $messages as $message) {
            $issues += ($message === 'error') ? 1 : 0;
            $repairs += ($message === 'repaired') ? 1 : 0;
        }
    }

    pg_system_status_forget();

    return array(
        'status'  => ($issues === 0) ? 'success' : 'error',
        'message' => lang(array(
            'string' => '{var:1} table(s) checked, {var:2} issue(s) found, {var:3} repaired.',
            'vars'   => array(pg_format_number(count($report), 0), pg_format_number($issues, 0), pg_format_number($repairs, 0)),
        )),
        'summary' => lang(array('string' => '{var:1} issue(s)', 'vars' => array(pg_format_number($issues, 0)))),
    );
}

/**
 * Run the fix of one line.
 *
 * @param array  $line
 * @param string $note    the Ignore note
 * @param int    $user_id
 * @return array ok (bool), message, unchecked (a settings field the client unticks, '' for none),
 *               later (true: a step left more to do; sent again)
 */
function pg_maintenance_scan_fix_one(array $line, $note, $user_id)
{
    $jobs = array(
        'server_config_repair'     => 'pg_maintenance_job_server_config',
        'write_permissions_repair' => 'pg_maintenance_job_write_permissions',
        'ca_bundle_update'         => 'pg_maintenance_job_ca_bundle',
        'database_deep_check'      => 'pg_maintenance_job_database_fix',
    );
    $action = $line['fix']['action'];

    if (isset($jobs[$action])) {
        $result = call_user_func($jobs[$action]);

        return array('ok' => in_array($result['status'], array('success', 'unchanged'), true), 'message' => (string) $result['message'], 'unchecked' => '');
    }

    // Clean Up's delete, as its own button runs it: fixed only when no path
    // stays. The caller holds the scan's lock.
    if ($action === 'clean_up') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');
        $said = pg_clean_up_run_answer(pg_clean_up_delete());

        return array('ok' => $said['ok'], 'message' => trim($said['message'] . ' ' . $said['warning']), 'unchecked' => '');
    }

    // The visitor records older than the kept period, a step a call as
    // Database Engine's own button takes them: a step that leaves older
    // records answers later, and the client sends the line again.
    if ($action === 'visitor_cleanup') {
        if (!function_exists('pg_visitor_cleanup_run')) {
            return array('ok' => false, 'message' => lang('Not fixed with one click.'), 'unchecked' => '');
        }

        $run = pg_visitor_cleanup_run(PG_MAINTENANCE_SCAN_FIX_SECONDS);

        if ($run['state'] === 'more') {
            return array('ok' => false, 'later' => true, 'message' => '', 'unchecked' => '');
        }

        return array('ok' => ($run['state'] === 'done'), 'message' => pg_visitor_cleanup_result_text($run), 'unchecked' => '');
    }

    // A finding, or each finding of a group, one by one. One that is no
    // longer open (moved with another of its place, or settled by someone
    // else) is passed over.
    $failed = array();
    $done = '';
    $unchecked = '';

    foreach (pg_maintenance_scan_fix_findings($line) as $id) {
        if ((int) db_value("SELECT state FROM security_finding WHERE id = '" . (int) $id . "'") !== PG_SECURITY_STATE_OPEN) {
            continue;
        }

        $result = pg_security_finding_act($id, $action, $note, $user_id);

        if ($result['ok']) {
            $done = $result['message'];
            $unchecked = isset($result['unchecked']) ? (string) $result['unchecked'] : $unchecked;
        } else {
            $failed[] = $result['message'];
        }
    }

    if ($failed) {
        return array('ok' => false, 'message' => implode(' ', array_unique($failed)), 'unchecked' => $unchecked);
    }

    return array('ok' => true, 'message' => ($done !== '') ? $done : lang('Already settled'), 'unchecked' => $unchecked);
}

/**
 * Fix the ticked lines, inside a time budget. Each id is read again from
 * the scan's current result; what the budget did not reach is answered
 * later and sent again by the client. Fixed lines leave the stored state at
 * once. One run at a time, and never while a scan writes its state.
 *
 * @param mixed $ids    the ticked ids of the request
 * @param mixed $note   the Ignore note of the request
 * @param array $user   the session user (id, role)
 * @param int   $budget seconds
 * @return array busy (bool), results (id => state: fixed, failed, refused, later; message), counts, unchecked
 */
function pg_maintenance_scan_fix_run($ids, $note, array $user, $budget)
{
    $answer = array('busy' => false, 'results' => array(), 'counts' => array('fixed' => 0, 'failed' => 0, 'refused' => 0), 'unchecked' => '');

    // A scan in progress holds the lock for a few seconds a call: wait that
    // long, then answer busy and let the client ask again.
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_maintenance_scan_', MD5(DATABASE())), " . (PG_MAINTENANCE_SCAN_FIX_SECONDS + 2) . ")") !== 1) {
        $answer['busy'] = true;

        return $answer;
    }

    $state = pg_maintenance_scan_state(json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_MAINTENANCE_SCAN_STATE) . "'"), true));
    $list = pg_maintenance_scan_list(0, $state);
    $note = function_exists('pg_security_note_clean') ? pg_security_note_clean($note) : '';
    $plan = pg_maintenance_scan_fix_plan($ids, $list['lines'], (int) $user['role'], $note);
    $deadline = microtime(true) + max(1, (int) $budget);
    $fixed = array();

    foreach ($plan['refused'] as $id => $reason) {
        $line = isset($plan['lines'][$id]) ? $plan['lines'][$id] : array();

        foreach ($list['lines'] as $one) {
            $line = ($one['id'] === $id) ? $one : $line;
        }

        $answer['results'][$id] = array('state' => ($reason === 'settled') ? 'settled' : 'refused', 'message' => pg_maintenance_scan_fix_refusal($reason, $line));
        $answer['counts']['refused'] += ($reason === 'settled') ? 0 : 1;
    }

    foreach ($plan['run'] as $index => $id) {
        // At least one fix a call, so a slow one cannot stall the run.
        if (($index > 0) && (microtime(true) >= $deadline)) {
            $answer['results'][$id] = array('state' => 'later', 'message' => pg_maintenance_scan_fix_refusal('later', array()));
            continue;
        }

        $result = pg_maintenance_scan_fix_one($plan['lines'][$id], $note, (int) $user['id']);

        // A fix of many steps that has more to do goes on at the next call.
        if (!empty($result['later'])) {
            $answer['results'][$id] = array('state' => 'later', 'message' => pg_maintenance_scan_fix_refusal('later', array()));
            continue;
        }

        if ($result['ok']) {
            $fixed[] = $id;
            $answer['counts']['fixed']++;
        } else {
            $answer['counts']['failed']++;
        }

        $answer['unchecked'] = ($result['unchecked'] !== '') ? $result['unchecked'] : $answer['unchecked'];
        $answer['results'][$id] = array('state' => $result['ok'] ? 'fixed' : 'failed', 'message' => $result['message']);
    }

    // The row is read again before it is written: the dialog's Save writes
    // the schedule into it without the scan's lock, and a fix may have run
    // for minutes (the table scan lifts the time limit). No scan wrote it
    // meanwhile, as this run holds the lock.
    if ($fixed) {
        $now = pg_maintenance_scan_state(json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_MAINTENANCE_SCAN_STATE) . "'"), true));
        pg_config_text_save(PG_MAINTENANCE_SCAN_STATE, json_encode(pg_maintenance_scan_fix_state_after($now, $fixed)));
    }

    db_value("SELECT RELEASE_LOCK(CONCAT('pg_maintenance_scan_', MD5(DATABASE())))");

    pg_system_status_forget();

    if ($answer['counts']['fixed'] + $answer['counts']['failed'] > 0) {
        log_activity('ran Fix the selected in the Maintenance scan: ' . $answer['counts']['fixed'] . ' fixed, ' . $answer['counts']['failed'] . ' could not be fixed, ' . $answer['counts']['refused'] . ' refused');
    }

    return $answer;
}
