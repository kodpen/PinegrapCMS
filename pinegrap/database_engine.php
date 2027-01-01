<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Database Engine: what the database holds and how it is doing. The findings
 * worth acting on, the visitor records with their retention period and a
 * cleanup to start by hand, the tables still on MyISAM with a button to move
 * each of them to InnoDB, the result of the table health check, every table
 * with its size and free space and an OPTIMIZE button, and the facts of the
 * database server.
 *
 * The 2026.4.8 upgrade converts every table it can within its limits; a table
 * over them, or one an earlier attempt did not finish, is left here. Moving a
 * large table copies it whole while writes to it wait, which can take minutes,
 * so the operator chooses the moment: one table per click, at a quiet hour,
 * after a backup. The work is pg_innodb_convert_table() (includes/fn/innodb.php),
 * the same function the upgrade uses, without the size limits. OPTIMIZE, CHECK
 * and REPAIR TABLE go through includes/fn/db_maintenance.php in the same way:
 * one table per request, never two statements on one table at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

// A visitor cleanup step (ajax=1) is read by the page's script as JSON. An
// ended session, a missing right or a stale token is answered here in the
// step's own shape: validate_user() would redirect to the sign-in page, which
// fetch follows as a 200, and validate_area_access() and
// validate_token_field() print HTML pages.
if (($_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['ajax']) && ($_POST['ajax'] === '1')) {

    $engine_refuse = function ($text, $status) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(array('ok' => false, 'state' => 'stopped', 'deleted' => 0, 'summarized' => 0, 'text' => $text));
        exit;
    };

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        $engine_refuse(lang('Your session has expired. Reload the page and sign in again.'), 401);
    }

    if (!defined('USER_ROLE') || ((int) USER_ROLE > 2)) {
        $engine_refuse(lang('Access denied.'), 403);
    }

    $engine_session_token = (string) ($_SESSION['software']['token'] ?? '');
    $engine_post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

    if (($engine_session_token === '') || !hash_equals($engine_session_token, $engine_post_token)) {
        $engine_refuse(lang('Your session expired. Reload the page and try again.'), 403);
    }
}

$user = validate_user();
validate_area_access($user, 'manager');

include_once('liveform.class.php');
$liveform = new liveform('database_engine');

$database_engine_url = PATH . SOFTWARE_DIRECTORY . '/database_engine.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    validate_token_field();

    $engine_action = (isset($_POST['action']) && is_string($_POST['action'])) ? $_POST['action'] : '';
    $engine_table = (isset($_POST['table']) && is_string($_POST['table'])) ? $_POST['table'] : '';

    if ($engine_action === 'convert') {

        // Only the tables the software itself converts. The name also goes
        // into the ALTER statement, which accepts nothing outside [a-z0-9_]
        // anyway.
        if (!in_array($engine_table, pg_innodb_core_tables(), true)) {
            $liveform->add_error(lang('That table is not one of the tables this screen converts.'));
            go($database_engine_url);
        }

    } elseif (in_array($engine_action, array('optimize', 'check', 'repair'), true)) {

        // Any table of this database, but only a name the database itself
        // lists: it goes into the statement between backticks.
        if ((preg_match('/^[a-z0-9_]+$/', $engine_table) !== 1) || !array_key_exists($engine_table, pg_db_table_catalog())) {
            $liveform->add_error(lang('That table is not in this database.'));
            go($database_engine_url);
        }

    } elseif (!in_array($engine_action, array('check_all', 'visitor_cleanup', 'visitor_move', 'visitor_shrink'), true)) {

        $liveform->add_error(lang('Unknown action.'));
        go($database_engine_url);

    }

    // The visitor cleanup is driven from the screen a step at a time: each
    // request answers with JSON and the page asks for the next step until no
    // old rows are left.
    $engine_ajax = (isset($_POST['ajax']) && ($_POST['ajax'] === '1'));

    // The work can take minutes. The session file stays locked for as long
    // as this request holds it, which would freeze every other tab of the
    // panel; it is reopened afterwards to carry the result to the next page.
    // A closed tab must not end the request halfway through either: the
    // server would finish the statement regardless, and nothing would remove
    // the marker that says an attempt is under way.
    session_write_close();

    if (function_exists('set_time_limit')) {
        pg_time_limit(0);
    }

    if (function_exists('ignore_user_abort')) {
        pg_ignore_user_abort(true);
    }

    // The distinct lines the server answered with, as one sentence.
    $engine_messages = function ($result) {
        $texts = array();
        foreach ($result['messages'] as $message) {
            if ($message['Msg_text'] !== '') {
                $texts[] = $message['Msg_text'];
            }
        }
        return implode('; ', array_unique($texts));
    };

    // The answers OPTIMIZE, CHECK and REPAIR share.
    $engine_common_text = function ($statement, $result) {
        switch ($result['state']) {
            case 'missing':
                return lang(array('string' => '{var:1}: table {var:2} does not exist', 'vars' => array($statement, $result['table'])));
            case 'running':
                return lang(array('string' => '{var:1}: another maintenance statement on {var:2} has been running for {var:3} s; wait for it to finish', 'vars' => array($statement, $result['table'], (int) $result['running_seconds'])));
            case 'busy':
                return lang(array('string' => '{var:1}: {var:2} is in use (lock wait timeout); try again when the site is quiet', 'vars' => array($statement, $result['table'])));
            case 'unsupported':
                return (string) $result['error'];
            default:
                if ($result['errno'] > 0) {
                    return lang(array('string' => '{var:1} on {var:2} failed (MySQL {var:3}: {var:4})', 'vars' => array($statement, $result['table'], (int) $result['errno'], $result['error'])));
                }
                return lang(array('string' => '{var:1} on {var:2} failed: {var:3}', 'vars' => array($statement, $result['table'], $result['error'])));
        }
    };

    $engine_ok = false;
    $engine_text = '';

    switch ($engine_action) {

        case 'convert':
            $engine_result = pg_innodb_convert_table($engine_table, array('retry' => true));
            $engine_text = pg_innodb_state_text($engine_result);
            $engine_ok = ($engine_result['state'] === 'converted');
            break;

        case 'optimize':
            $engine_result = pg_db_optimize_table($engine_table);
            if ($engine_result['state'] === 'done') {
                $engine_ok = true;
                $engine_text = lang(array(
                    'string' => '{var:1} optimized in {var:2} s: {var:3} → {var:4} ({var:5} freed). The server said: {var:6}',
                    'vars' => array(
                        $engine_table,
                        pg_format_number($engine_result['seconds'], 1),
                        pg_innodb_size_label($engine_result['bytes_before']),
                        pg_innodb_size_label($engine_result['bytes_after']),
                        pg_innodb_size_label(max(0, $engine_result['free_before'] - $engine_result['free_after'])),
                        $engine_messages($engine_result),
                    ),
                ));
            } else {
                $engine_text = $engine_common_text('OPTIMIZE TABLE', $engine_result);
            }
            break;

        case 'check':
            $engine_result = pg_db_check_table($engine_table);
            if ($engine_result['state'] === 'ok') {
                $engine_ok = true;
                $engine_text = lang(array('string' => '{var:1} checked in {var:2} s: no problems found.', 'vars' => array($engine_table, pg_format_number($engine_result['seconds'], 1))));
            } elseif ($engine_result['state'] === 'issue') {
                $engine_text = lang(array('string' => '{var:1} checked in {var:2} s, the server found a problem: {var:3}', 'vars' => array($engine_table, pg_format_number($engine_result['seconds'], 1), $engine_messages($engine_result))));
            } else {
                $engine_text = $engine_common_text('CHECK TABLE', $engine_result);
            }
            break;

        case 'repair':
            $engine_result = pg_db_repair_table($engine_table);
            if ($engine_result['state'] === 'repaired') {
                $engine_ok = true;
                $engine_text = lang(array('string' => '{var:1} repaired in {var:2} s. The server said: {var:3}', 'vars' => array($engine_table, pg_format_number($engine_result['seconds'], 1), $engine_messages($engine_result))));
            } else {
                $engine_text = $engine_common_text('REPAIR TABLE', $engine_result);
            }
            break;

        case 'visitor_cleanup':
            $visitor_run = pg_visitor_cleanup_run(20);
            $engine_ok = in_array($visitor_run['state'], array('done', 'more'), true);
            $engine_text = pg_visitor_cleanup_result_text($visitor_run);

            if ($engine_ajax) {

                if (function_exists('session_status') && (session_status() === PHP_SESSION_NONE)) {
                    @pg_session_install_open();
                }

                if (($visitor_run['deleted'] > 0) || ($visitor_run['summarized'] > 0)) {
                    log_activity(lang(array('string' => 'Database Engine: {var:1}', 'vars' => array($engine_text))), $_SESSION['sessionusername']);
                }

                // The figures of the earlier steps come back from the page,
                // only to be added up in the sentence it shows.
                $visitor_deleted = $visitor_run['deleted'] + (isset($_POST['deleted_so_far']) ? max(0, (int) $_POST['deleted_so_far']) : 0);
                $visitor_summarized = $visitor_run['summarized'] + (isset($_POST['summarized_so_far']) ? max(0, (int) $_POST['summarized_so_far']) : 0);

                $visitor_progress = lang(array(
                    'string' => 'So far {var:1} visitor record(s) removed and {var:2} day(s) added to the daily summary.',
                    'vars' => array(pg_format_number($visitor_deleted, 0), pg_format_number($visitor_summarized, 0)),
                ));

                // The last step leaves its sentence for the page that loads
                // next.
                if ($visitor_run['state'] !== 'more') {
                    if ($engine_ok) {
                        $liveform->add_notice($visitor_progress . ' ' . lang('No older records are left.'));
                    } else {
                        $liveform->add_error($engine_text);
                    }
                }

                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');

                echo json_encode(array(
                    'ok' => $engine_ok,
                    'state' => $visitor_run['state'],
                    'deleted' => $visitor_run['deleted'],
                    'summarized' => $visitor_run['summarized'],
                    'text' => ($visitor_run['state'] === 'more') ? $visitor_progress : $engine_text,
                ));

                exit;
            }
            break;

        case 'visitor_move':
            // Asked for here, the move starts without the checks the general
            // job waits for on its own (the period, free disk it can read);
            // the request is in the marker, so the general job carries it on
            // after this step, or starts it when this step finds the lock
            // taken.
            $visitor_move_last = pg_visitor_move_last();
            $visitor_move_last['requested'] = true;
            pg_visitor_move_save($visitor_move_last);

            $visitor_move = pg_visitor_move_run(20);
            $visitor_move_kind = pg_visitor_move_last()['kind'];
            $engine_ok = !in_array($visitor_move['state'], array('waiting', 'failed'), true);

            if ($visitor_move['text'] !== '') {
                $engine_text = $visitor_move['text'];
            } elseif ($visitor_move['state'] === 'waiting') {
                $engine_text = pg_visitor_move_reason_text(pg_visitor_move_last());
            } elseif ($visitor_move['state'] === 'none') {
                $engine_text = lang('The visitors table is on InnoDB and split into months already, or this database server cannot split it; there is nothing to move.');
            } elseif ($visitor_move_kind === 'split') {
                $engine_text = lang('The visitors table is being split into one partition per month. The general job carries it on a few thousand records at a time; the Visitor records card shows how far it has come.');
            } else {
                $engine_text = lang('The visitors table is being moved to InnoDB. The general job carries the move on a few thousand records at a time; the Visitor records card shows how far it has come.');
            }
            break;

        case 'visitor_shrink':
            // Asked for here, the rebuild runs now, without the size, the
            // hour and the free disk the general job waits for on its own.
            $visitor_shrink = pg_visitor_shrink_run(true);
            $engine_ok = ($visitor_shrink['state'] === 'done');
            $engine_text = ($visitor_shrink['text'] !== '') ? $visitor_shrink['text'] : lang('The visitors table was left as it is.');
            break;

        case 'check_all':
            // The deep sweep of System Status (pg_panel_database_deep_check()),
            // started from here: every table, InnoDB included.
            $engine_report = check_and_repair_database_tables(true);

            $engine_summary = pg_db_check_summary($engine_report);
            $engine_issues = $engine_summary['issues'];
            $engine_repairs = $engine_summary['repaired'];

            // The status widget renders from a cache of its own.
            $engine_status_cache = PG_FUNCTIONS_DIR . '/data/temp/system_status_cache.json';

            if (file_exists($engine_status_cache)) {
                @unlink($engine_status_cache);
            }

            $engine_ok = ($engine_issues == 0);
            $engine_text = lang(array(
                'string' => '{var:1} table(s) checked, {var:2} issue(s) found, {var:3} repaired.',
                'vars' => array(
                    pg_format_number(count($engine_report), 0),
                    pg_format_number($engine_issues, 0),
                    pg_format_number($engine_repairs, 0),
                ),
            ));
            break;
    }

    if (function_exists('session_status') && (session_status() === PHP_SESSION_NONE)) {
        @pg_session_install_open();
    }

    log_activity(lang(array('string' => 'Database Engine: {var:1}', 'vars' => array($engine_text))), $_SESSION['sessionusername']);

    if ($engine_ok) {
        $liveform->add_notice($engine_text);
    } else {
        $liveform->add_error(h($engine_text));
    }

    go($database_engine_url);
}

$engine_capability = pg_innodb_capability();

$engine_pending = pg_innodb_pending_tables();

// The list is short and each estimate is three information_schema reads.
foreach ($engine_pending as $engine_table => $engine_row) {
    $engine_pending[$engine_table]['row_estimate'] = pg_innodb_row_estimate($engine_table);
}

$engine_catalog = pg_db_table_catalog();

// The summary counts every table of the database, the same set as the table
// list beside it, so the engine figures add up to the table count.
$engine_on_innodb = 0;
$engine_on_myisam = 0;

foreach ($engine_catalog as $engine_row) {
    if ($engine_row['engine'] === 'innodb') {
        $engine_on_innodb++;
    } elseif ($engine_row['engine'] === 'myisam') {
        $engine_on_myisam++;
    }
}

$engine_facts = pg_db_server_facts();

// Twenty reads by key, timed when the screen is opened; the findings below
// read the figure from the facts.
$engine_facts['answer_time'] = pg_db_answer_time($engine_catalog);

$engine_health = pg_db_health_report();

$engine_findings = pg_db_table_findings($engine_catalog, $engine_pending, $engine_health, $engine_facts);

$engine_candidates = array_flip(pg_db_optimize_candidates($engine_catalog, $engine_facts));

// An ALTER, OPTIMIZE, CHECK or REPAIR TABLE that another connection is still
// running (a request the web server gave up on, the upgrade, another tab).
// Starting another statement now would only queue behind it, so the buttons
// wait.
$engine_running = pg_db_running_statement('');

// A conversion the server finished after its request had gone.
if ($engine_running === null) {
    pg_innodb_marker_settle();
}

// A conversion marker with nothing running behind it: an attempt that never
// finished.
$engine_marker = @json_decode((string) @file_get_contents(pg_innodb_temp_marker()), true);
$engine_marker_table = (($engine_running === null) && is_array($engine_marker) && isset($engine_marker['table']) && isset($engine_pending[$engine_marker['table']]))
    ? (string) $engine_marker['table']
    : '';

// The same for OPTIMIZE. Half a minute of grace: the request that wrote the
// marker may be about to start its statement. Said once, then forgotten.
$engine_optimize_file = pg_db_optimize_marker();
$engine_optimize_marker = @json_decode((string) @file_get_contents($engine_optimize_file), true);
$engine_optimize_table = '';

if (($engine_running === null) && is_array($engine_optimize_marker) && isset($engine_optimize_marker['table']) && is_string($engine_optimize_marker['table'])
    && isset($engine_optimize_marker['started']) && (((int) $engine_optimize_marker['started'] + 30) <= time())) {
    $engine_optimize_table = $engine_optimize_marker['table'];
    @unlink($engine_optimize_file);
}

$engine_buttons = ($engine_capability['ok'] && ($engine_running === null));

$engine_tools = ($engine_running === null);

// The catalog keeps engine names in lower case; printed the way the server
// itself writes them.
$engine_name = function ($engine) {
    $names = array('innodb' => 'InnoDB', 'myisam' => 'MyISAM', 'aria' => 'Aria', 'mrg_myisam' => 'MRG_MyISAM', 'memory' => 'MEMORY', 'csv' => 'CSV', 'archive' => 'ARCHIVE');
    $engine = (string) $engine;
    return isset($names[$engine]) ? $names[$engine] : (($engine !== '') ? $engine : '-');
};

// One action button. The row's own form would nest inside the page's; the
// buttons fill in the single hidden form below instead.
$engine_button = function ($action, $table, $label, $icon, $class, $confirm, $enabled, $title = '') {
    // A row button is one of many with the same label: the table name,
    // hidden from view, tells a screen reader which table it acts on.
    // A toolbar button passes look A's pg-button recipe; a row button the
    // small Bootstrap one.
    $class = (strpos($class, 'pg-button') === 0) ? $class : ('btn btn-sm ' . $class);
    return '<button type="button" class="' . $class . ' pg-engine-action text-nowrap" data-action="' . h($action) . '" data-table="' . h($table) . '" data-confirm="' . h($confirm) . '"'
        . (($title !== '') ? ' title="' . h($title) . '"' : '')
        . ($enabled ? '' : ' disabled') . '><i class="bi ' . $icon . ' me-1" aria-hidden="true"></i>' . h($label)
        . (($table !== '') ? '<span class="visually-hidden"> ' . h($table) . '</span>' : '') . '</button>';
};

$engine_confirm_convert = lang('Convert {var:1} to InnoDB now? Writes to the table wait until the conversion ends.');
$engine_confirm_optimize = lang('Optimize {var:1} now? The table is rewritten; on a large table that takes minutes.');
$engine_confirm_check = lang('Check {var:1} now? Every row of the table is read; on a large table that takes minutes.');
$engine_confirm_repair = lang('Repair {var:1} now? Writes to the table wait until the repair ends. Take a backup first.');

$engine_optimize_button = function ($table, $enabled) use ($engine_button, $engine_candidates, $engine_confirm_optimize) {
    $candidate = isset($engine_candidates[$table]);
    return $engine_button('optimize', $table, lang('Optimize table'), 'bi-arrow-repeat', $candidate ? 'btn-outline theme-warning' : 'btn-outline theme-secondary', $engine_confirm_optimize, $enabled, $candidate ? lang('Free space worth giving back') : '');
};

$engine_alerts = '';

if (!$engine_capability['ok']) {
    $engine_alerts .= '
            <div class="alert theme-warning d-flex gap-3 align-items-start">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <div>' . h(lang(array('string' => 'The tables cannot be moved to InnoDB on this database server: {var:1}', 'vars' => array($engine_capability['reason'])))) . '</div>
            </div>';
}

if ($engine_running !== null) {

    $engine_running_statement = 'ALTER TABLE';
    $engine_running_table = '';

    if (preg_match('/^\s*(ALTER|OPTIMIZE|REPAIR|CHECK)\s+TABLE\s+`?([A-Za-z0-9_$]+)`?/i', (string) $engine_running['INFO'], $engine_running_match)) {
        $engine_running_statement = strtoupper($engine_running_match[1]) . ' TABLE';
        $engine_running_table = $engine_running_match[2];
    }

    $engine_alerts .= '
            <div class="alert theme-warning d-flex gap-3 align-items-start">
                <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                <div>' . h(lang(array('string' => '{var:1} on {var:2} has been running for {var:3} s', 'vars' => array($engine_running_statement, $engine_running_table, (int) $engine_running['TIME'])))) . '
                    <div class="small fg-secondary">' . h(lang('The buttons come back when it has finished. Refresh this screen in a while.')) . '</div>
                </div>
            </div>';
}

if ($engine_marker_table !== '') {
    $engine_alerts .= '
            <div class="alert theme-info d-flex gap-3 align-items-start">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>' . h(pg_innodb_state_text(array('state' => 'aborted', 'table' => $engine_marker_table))) . '</div>
            </div>';
}

if ($engine_optimize_table !== '') {
    $engine_alerts .= '
            <div class="alert theme-info d-flex gap-3 align-items-start">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <div>' . h(lang(array('string' => 'An earlier OPTIMIZE of {var:1} did not finish.', 'vars' => array($engine_optimize_table)))) . '</div>
            </div>';
}

// -- Findings -----------------------------------------------------------------

if (count($engine_findings) == 0) {

    $findings_list = '
                    <div class="alert theme-success d-flex gap-3 align-items-start mb-0">
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                        <div>' . h(lang('Nothing to report.')) . '</div>
                    </div>';

} else {

    $findings_icons = array(
        'danger' => 'bi-x-circle-fill fg-danger',
        'warning' => 'bi-exclamation-triangle-fill fg-warning',
        'info' => 'bi-info-circle-fill fg-info',
    );

    $findings_rows = '';

    foreach ($engine_findings as $finding) {

        $finding_actions = '';

        if (($finding['kind'] === 'fragmented') && isset($engine_catalog[$finding['table']])) {

            $finding_actions = $engine_optimize_button($finding['table'], $engine_tools);

        } elseif (in_array($finding['kind'], array('health', 'unreadable'), true) && isset($engine_catalog[$finding['table']])) {

            // An unreadable table is checked too: CHECK TABLE says why the
            // server cannot open it. One marked as crashed is repaired.
            $finding_actions = $engine_button('check', $finding['table'], lang('Check'), 'bi-clipboard-check', 'btn-outline theme-secondary', $engine_confirm_check, $engine_tools);

            if (pg_db_table_repairable($engine_catalog[$finding['table']])) {
                $finding_actions .= ' ' . $engine_button('repair', $finding['table'], lang('Repair'), 'bi-wrench-adjustable', 'btn-outline theme-warning', $engine_confirm_repair, $engine_tools);
            }
        }

        $findings_rows .= '
                        <li class="list-group-item d-flex gap-3 align-items-start">
                            <i class="bi ' . $findings_icons[$finding['level']] . ' mt-1" aria-hidden="true"></i>
                            <div class="flex-grow-1">' . h($finding['text']) . '</div>' . (($finding_actions !== '') ? '
                            <div class="d-flex flex-wrap justify-content-end gap-1">' . $finding_actions . '</div>' : '') . '
                        </li>';
    }

    $findings_list = '
                    <ul class="list-group list-group-flush">' . $findings_rows . '
                    </ul>';
}

// -- Visitor records ----------------------------------------------------------

// The visitors table grows by a row per visit and was never trimmed before
// the retention period: on a busy site it is the largest table of the
// database by far. Its figures, what the period would remove now, and the
// button that removes it.
$visitor_catalog = isset($engine_catalog['visitors']) ? $engine_catalog['visitors'] : null;
$visitor_settings = pg_visitor_retention_settings();

if (($visitor_settings === false) || ($visitor_catalog === null)) {

    $visitor_card = '
                    <div class="alert theme-secondary d-flex gap-3 align-items-start mb-0">
                        <i class="bi bi-hourglass" aria-hidden="true"></i>
                        <div>' . h(pg_hosted()
                            ? lang('The period for keeping visitor records arrives with the upgrade steps of this version, which the hosting platform runs.')
                            : lang('The period for keeping visitor records arrives with the upgrade steps of this version. Run them again to see the cleanup here.')) . '</div>
                    </div>';

} else {

    // Counted and read from the file where that can be done from here; the
    // statistics of the catalog row are a guess on InnoDB.
    $visitor_figures = pg_visitor_table_figures($visitor_catalog);
    $visitor_rows_text = pg_visitor_figure_text(pg_format_number($visitor_figures['rows'], 0), $visitor_figures['rows_source']);
    $visitor_file_text = pg_visitor_figure_text(pg_innodb_size_label($visitor_figures['file']), $visitor_figures['file_source']);
    $visitor_innodb = ($visitor_catalog['engine'] === 'innodb');

    $visitor_preview = pg_visitor_cleanup_preview(array('rows' => $visitor_figures['rows']) + $visitor_catalog);
    $visitor_last = pg_visitor_cleanup_last();
    // The run of summarized days ending at the most recent one: the days
    // the overview and the API read from the summary.
    $visitor_range = $visitor_settings['summary'] ? pg_visitor_summary_range() : null;
    $visitor_settings_link = '<a href="settings_privacy.php#pgset-retention">' . h(lang('Change')) . '</a>';

    $visitor_alert = '';

    if (pg_visitor_table_is_large($visitor_figures)) {

        $visitor_size = lang(array(
            'string' => 'The visitors table holds {var:1} records and its file takes {var:2}.',
            'vars' => array($visitor_rows_text, $visitor_file_text),
        ));

        if ($visitor_settings['days'] <= 0) {
            $visitor_advice = lang('Visitor records are kept without a limit. Set a period under Site Settings › Visitors and privacy › How long we keep data and the general job removes the older ones a little at a time.');
        } elseif ($visitor_preview['rows'] > 0) {
            $visitor_advice = lang(array(
                'string' => '{var:1} of them are older than {var:2} days. The general job removes them a little at a time; "Clean up visitor records now" starts on them at once.',
                'vars' => array(pg_format_number($visitor_preview['rows'], 0), $visitor_settings['days']),
            ));
        } elseif ($visitor_innodb && pg_visitor_shrink_worth($visitor_catalog)) {
            $visitor_advice = lang('Much of the file is free space left by removed records; it goes back to the disk when the table is rebuilt (see below).');
        } else {
            $visitor_advice = lang(array(
                'string' => 'All of them are from the last {var:1} days; a shorter period makes the table smaller.',
                'vars' => array($visitor_settings['days']),
            ));
        }

        $visitor_alert = '
                    <div class="alert theme-warning d-flex gap-3 align-items-start">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <div>' . h($visitor_size . ' ' . $visitor_advice) . '</div>
                    </div>';
    }

    // On MyISAM every write to the table waits for the statement in front of
    // it, a cleanup step included. The general job moves it to InnoDB once
    // the cleanup is through (pg_visitor_move_run()), which also gives the
    // room of the removed rows back to the disk; this says where that stands.
    $visitor_move = pg_visitor_move_last();
    $visitor_moving = in_array($visitor_move['state'], array('copying', 'swapped'), true);
    $visitor_move_text = '';
    $visitor_move_level = 'info';

    // One partition per month (includes/fn/visitor_partitions.php): an InnoDB
    // table that is not split yet is split by the same copy as the move.
    $visitor_layout = pg_visitor_partition_read('visitors');
    $visitor_split_support = pg_visitor_partition_support();
    // A table split into months whose pmax is too full to open the coming
    // months in place gets them back by the same copy, started by the
    // general job only. Read from the last look at the months, so the page
    // counts nothing; a copy under way for it counts as well.
    $visitor_partition_last = pg_visitor_partition_last();
    $visitor_overflow = ($visitor_layout['state'] === 'monthly')
        && ((($visitor_partition_last['state'] === 'waiting') && ($visitor_partition_last['reason'] === 'overflow'))
            || ($visitor_moving && ($visitor_move['kind'] === 'split')));
    $visitor_move_kind = pg_visitor_move_kind($visitor_catalog['engine'], $visitor_layout['state'], $visitor_split_support['ok'], $visitor_overflow);

    if ($visitor_catalog['engine'] === 'myisam') {

        if ($visitor_moving) {
            $visitor_move_text = lang(array(
                'string' => 'The general job is moving this table to InnoDB a few thousand records at a time while the site keeps running: {var:1} of about {var:2} records copied so far. At the end the copy takes the place of the old table in a moment, and the old table is removed.',
                'vars' => array(pg_format_number($visitor_move['copied'], 0), pg_format_number($visitor_catalog['rows'], 0)),
            ));
        } elseif ($visitor_move['state'] === 'failed') {
            $visitor_move_level = 'warning';
            $visitor_move_text = pg_visitor_move_result_text($visitor_move) . ' ' . ($visitor_move['blind_failed']
                ? lang('The free disk space of the database server cannot be read from here, so the general job does not start it on its own again; Move to InnoDB now tries now.')
                : lang('The general job tries again in a week; Move to InnoDB now tries now.'));
        } else {
            $visitor_move_reason = pg_visitor_move_reason_text($visitor_move);
            $visitor_move_text = lang('This table is on MyISAM, which locks the whole table for each statement: the cleanup works in small steps so visits wait only briefly.') . ' '
                . (($visitor_move_reason !== '') ? $visitor_move_reason : pg_visitor_move_reason_text(array('reason' => 'backlog') + $visitor_move));
        }

    } elseif (isset($engine_catalog[PG_VISITOR_MOVE_OLD]) && ($visitor_move['state'] === 'failed')) {

        $visitor_move_level = 'warning';
        $visitor_move_text = pg_visitor_move_result_text($visitor_move) . ' ' . lang(array(
            'string' => 'The old table is kept as {var:1}; once you have looked at it, it can be dropped.',
            'vars' => array(PG_VISITOR_MOVE_OLD),
        ));

    } elseif (($visitor_move_kind === 'split') && $visitor_overflow) {

        // The Monthly partitions line says why; this says where the copy
        // stands. No button: the general job starts and carries it.
        if ($visitor_moving) {
            $visitor_move_text = lang(array(
                'string' => 'The general job is copying this table into one with all its months, a few thousand records at a time while the site keeps running: {var:1} of about {var:2} records copied so far. At the end the copy takes the place of the old table in a moment, and the old table is removed.',
                'vars' => array(pg_format_number($visitor_move['copied'], 0), pg_format_number($visitor_catalog['rows'], 0)),
            ));
        } elseif (($visitor_move['state'] === 'failed') && ($visitor_move['kind'] === 'split')) {
            $visitor_move_level = 'warning';
            $visitor_move_text = pg_visitor_move_result_text($visitor_move) . ' ' . ($visitor_move['blind_failed']
                ? lang('The free disk space of the database server cannot be read from here, so the general job does not start it on its own again.')
                : lang('The general job tries again in a week.'));
        } elseif (($visitor_move['kind'] === 'split') && !in_array($visitor_move['reason'], array('', 'backlog', 'blind_failed'), true)) {
            $visitor_move_text = pg_visitor_move_reason_text($visitor_move);
        }

    } elseif ($visitor_move_kind === 'split') {

        if ($visitor_moving) {
            $visitor_move_text = lang(array(
                'string' => 'The general job is splitting this table into one partition per month, a few thousand records at a time while the site keeps running: {var:1} of about {var:2} records copied so far. At the end the copy takes the place of the old table in a moment, and the old table is removed.',
                'vars' => array(pg_format_number($visitor_move['copied'], 0), pg_format_number($visitor_catalog['rows'], 0)),
            ));
        } elseif (($visitor_move['state'] === 'failed') && ($visitor_move['kind'] === 'split')) {
            $visitor_move_level = 'warning';
            $visitor_move_text = pg_visitor_move_result_text($visitor_move) . ' ' . ($visitor_move['blind_failed']
                ? lang('The free disk space of the database server cannot be read from here, so the general job does not start it on its own again; Split into months now tries now.')
                : lang('The general job tries again in a week; Split into months now tries now.'));
        } else {
            $visitor_move_reason = ($visitor_move['kind'] === 'split') ? pg_visitor_move_reason_text($visitor_move) : '';
            $visitor_move_text = lang('This table is not split into months yet, so old records are removed a chunk at a time and their room stays in the file until it is rebuilt.') . ' '
                . (($visitor_move_reason !== '') ? $visitor_move_reason : pg_visitor_move_reason_text(array('kind' => 'split', 'reason' => 'backlog') + $visitor_move));
        }

    } elseif (($visitor_move['state'] === 'done') && ($visitor_move['finished_at'] > (time() - 30 * 86400)) && ($visitor_move['kind'] === 'split')) {

        $visitor_move_level = 'success';
        $visitor_move_text = lang(array(
            'string' => 'The visitors table was split into one partition per month on {var:1}: {var:2} before, {var:3} now.',
            'vars' => array(
                get_absolute_time(array('timestamp' => $visitor_move['finished_at'], 'type' => 'date', 'format' => 'plain_text')),
                pg_innodb_size_label($visitor_move['bytes_before']),
                pg_visitor_figure_text(pg_innodb_size_label($visitor_move['bytes_after']), $visitor_move['bytes_source']),
            ),
        ));

    } elseif (($visitor_move['state'] === 'done') && ($visitor_move['finished_at'] > (time() - 30 * 86400))) {

        $visitor_move_level = 'success';
        $visitor_move_text = lang(array(
            'string' => 'The visitors table was moved to InnoDB on {var:1}: {var:2} before, {var:3} now.',
            'vars' => array(
                get_absolute_time(array('timestamp' => $visitor_move['finished_at'], 'type' => 'date', 'format' => 'plain_text')),
                pg_innodb_size_label($visitor_move['bytes_before']),
                pg_visitor_figure_text(pg_innodb_size_label($visitor_move['bytes_after']), $visitor_move['bytes_source']),
            ),
        ));
    }

    if ($visitor_move_text !== '') {
        $visitor_alert .= '
                    <div class="alert theme-' . $visitor_move_level . ' d-flex gap-3 align-items-start">
                        <i class="bi ' . (($visitor_move_level === 'success') ? 'bi-check-circle-fill' : (($visitor_move_level === 'warning') ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill')) . '" aria-hidden="true"></i>
                        <div>' . h($visitor_move_text) . '</div>
                    </div>';
    }

    // Removed rows leave their room inside the table file, which keeps its
    // size on disk. On InnoDB the general job rebuilds the table online once
    // that room is a large share of the file (pg_visitor_shrink_run()); this
    // says how the last rebuild ended, and when the next one comes or what it
    // waits for.
    $visitor_shrink_reason = '';

    if ($visitor_innodb) {

        $visitor_shrink = pg_visitor_shrink_last();
        $visitor_shrink_facts = pg_visitor_shrink_facts($visitor_catalog, $visitor_shrink, false);
        $visitor_shrink['needed'] = $visitor_shrink_facts['needed'];
        $visitor_shrink['quiet_hour'] = $visitor_shrink_facts['quiet_hour'];
        $visitor_shrink_reason = pg_visitor_shrink_hold_reason($visitor_shrink_facts);

        if ($visitor_shrink['state'] === 'failed') {

            $visitor_alert .= '
                    <div class="alert theme-warning d-flex gap-3 align-items-start">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <div>' . h(pg_visitor_shrink_reason_text('failed', $visitor_shrink)) . '</div>
                    </div>';

        } elseif (($visitor_shrink['state'] === 'done') && ($visitor_shrink['finished_at'] > (time() - 30 * 86400))
            && !pg_visitor_shrink_gave_room($visitor_shrink['file_before'], $visitor_shrink['file_after'])) {

            // A rebuild of a file with little free space in it: saying it
            // was made smaller would not be true.
            $visitor_alert .= '
                    <div class="alert theme-secondary d-flex gap-3 align-items-start">
                        <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                        <div>' . h(lang(array(
                            'string' => 'The visitors table was rebuilt on {var:1}; its file stayed about the same size: there was little free space in it to give back.',
                            'vars' => array(get_absolute_time(array('timestamp' => $visitor_shrink['finished_at'], 'type' => 'date', 'format' => 'plain_text'))),
                        ))) . '</div>
                    </div>';

        } elseif (($visitor_shrink['state'] === 'done') && ($visitor_shrink['finished_at'] > (time() - 30 * 86400))) {

            $visitor_alert .= '
                    <div class="alert theme-success d-flex gap-3 align-items-start">
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                        <div>' . h(lang(array(
                            'string' => 'The visitors table was rebuilt on {var:1} and its file made smaller: {var:2} before, {var:3} now.',
                            'vars' => array(
                                get_absolute_time(array('timestamp' => $visitor_shrink['finished_at'], 'type' => 'date', 'format' => 'plain_text')),
                                pg_visitor_figure_text(pg_innodb_size_label($visitor_shrink['file_before']), $visitor_shrink['file_source']),
                                pg_visitor_figure_text(pg_innodb_size_label($visitor_shrink['file_after']), $visitor_shrink['file_source']),
                            ),
                        ))) . '</div>
                    </div>';
        }

        if ($visitor_shrink_facts['worth'] && ($visitor_shrink['state'] !== 'failed')) {

            $visitor_shrink_text = pg_visitor_shrink_reason_text($visitor_shrink_reason, $visitor_shrink);

            $visitor_alert .= '
                    <div class="alert theme-info d-flex gap-3 align-items-start">
                        <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                        <div>' . h(lang(array(
                            'string' => '{var:1} inside the table file is free space, left by removed records. New visits reuse it.',
                            'vars' => array(pg_innodb_size_label($visitor_catalog['free'])),
                        )) . (($visitor_shrink_text !== '') ? ' ' . $visitor_shrink_text : '')) . '</div>
                    </div>';
        }
    }

    if ($visitor_settings['days'] > 0) {
        $visitor_kept = lang(array('string' => '{var:1} days', 'vars' => array($visitor_settings['days'])));
    } else {
        $visitor_kept = lang('Without a limit');
    }

    if (!$visitor_settings['summary']) {
        $visitor_summary = lang('Off');
    } elseif (is_array($visitor_range)) {
        $visitor_summary = lang(array('string' => 'On, {var:1} to {var:2}', 'vars' => array(
            get_absolute_time(array('timestamp' => strtotime($visitor_range['first'] . ' 00:00:00'), 'type' => 'date', 'format' => 'plain_text')),
            get_absolute_time(array('timestamp' => strtotime($visitor_range['last'] . ' 00:00:00'), 'type' => 'date', 'format' => 'plain_text')),
        )));
    } else {
        $visitor_summary = lang('On, nothing added up yet');
    }

    if ($visitor_last['checked_at'] > 0) {
        $visitor_last_text = lang(array(
            'string' => '{var:1}: {var:2} removed',
            'vars' => array(
                get_relative_time(array('timestamp' => $visitor_last['checked_at'], 'format' => 'plain_text')),
                pg_format_number($visitor_last['deleted'], 0),
            ),
        ));
        if ($visitor_last['backlog']) {
            $visitor_last_text .= '; ' . lang('older records still left, the general job carries on');
        }
    } else {
        $visitor_last_text = lang('Not run yet');
    }

    // The referring addresses and browsers newer visits name by number
    // (includes/fn/visitor_texts.php); before the 2026.4.10 step, or where it
    // could not add the columns yet, every record carries its own.
    $visitor_texts = pg_visitor_texts_count();

    $visitor_facts = array(
        lang('Records') => $visitor_rows_text,
        lang('File size') => $visitor_file_text,
        lang('Free space') => pg_innodb_size_label($visitor_figures['free']),
        lang('Monthly partitions') => pg_visitor_partition_text($visitor_layout, $visitor_catalog['engine'], $visitor_split_support),
        lang('Addresses and browsers') => ($visitor_texts === null)
            ? lang('Kept in each record')
            : lang(array('string' => '{var:1} different values, each kept once', 'vars' => array(pg_format_number($visitor_texts, 0)))),
        lang('Oldest record') => ($visitor_preview['oldest'] > 0) ? get_absolute_time(array('timestamp' => $visitor_preview['oldest'], 'type' => 'date', 'format' => 'plain_text')) : '—',
        lang('Kept for') => $visitor_kept,
        lang('IP addresses') => ($visitor_settings['ip_days'] > 0)
            ? lang(array('string' => 'Taken out after {var:1} days', 'vars' => array($visitor_settings['ip_days'])))
            : lang('Kept as long as the record'),
        lang('Daily summary') => $visitor_summary,
        lang('Last cleanup') => $visitor_last_text,
    );

    // Where each size and count came from, beside it.
    $visitor_sources = array(
        lang('Records') => pg_visitor_figure_source_text($visitor_figures['rows_source']),
        lang('File size') => pg_visitor_figure_source_text($visitor_figures['file_source']),
        lang('Free space') => pg_visitor_figure_source_text('server'),
    );

    $visitor_fact_list = '';

    foreach ($visitor_facts as $visitor_label => $visitor_value) {
        $visitor_fact_list .= '
                            <dt class="col-5 md:col-4 fw-normal fg-secondary">' . h($visitor_label) . '</dt>
                            <dd class="col-7 md:col-8 mb-1">' . h($visitor_value)
                                . (isset($visitor_sources[$visitor_label]) ? ' <span class="fg-secondary">· ' . h($visitor_sources[$visitor_label]) . '</span>' : '')
                                . (in_array($visitor_label, array(lang('Kept for'), lang('IP addresses')), true) ? ' · ' . $visitor_settings_link : '') . '</dd>';
    }

    // What the button would remove, counted now.
    if ($visitor_settings['days'] <= 0) {
        $visitor_will = lang('Nothing is removed while records are kept without a limit.');
    } elseif ($visitor_preview['rows'] > 0) {
        $visitor_will = lang(array(
            'string' => 'Older than {var:1}: {var:2} records, about {var:3}.',
            'vars' => array(
                get_absolute_time(array('timestamp' => $visitor_preview['cutoff'], 'type' => 'date', 'format' => 'plain_text')),
                pg_format_number($visitor_preview['rows'], 0),
                pg_innodb_size_label($visitor_preview['bytes']),
            ),
        ));
    } else {
        $visitor_will = pg_visitor_inside_period_text($visitor_settings['days'], ($visitor_layout['state'] === 'monthly'), $visitor_catalog['engine']);
    }

    // Why the button cannot be pressed, where the sentence above does not
    // say it already.
    $visitor_disabled_reason = pg_visitor_cleanup_disabled_reason($engine_tools, $visitor_settings['days'], $visitor_preview['rows']);

    if ($visitor_disabled_reason === 'busy') {
        $visitor_will .= ' ' . lang('"Clean up visitor records now" waits while another job of this screen is running.');
    } elseif ($visitor_disabled_reason === 'no_period') {
        $visitor_will .= ' ' . lang('Set a period under How long we keep data for "Clean up visitor records now" to have something to remove.');
    }

    $visitor_confirm = lang(array(
        'string' => 'Remove {var:1} visitor records older than {var:2} days now? They cannot be brought back. The work goes in small steps while this page stays open; the site keeps running meanwhile.',
        'vars' => array(pg_format_number($visitor_preview['rows'], 0), $visitor_settings['days']),
    ));

    if ($visitor_settings['summary']) {
        $visitor_confirm .= ' ' . lang('Each day is added to the daily summary first.');
    } else {
        $visitor_confirm .= ' ' . lang('The daily summary is off: those days will be gone from the visitor report.');
    }

    $visitor_enabled = ($engine_tools && ($visitor_settings['days'] > 0) && ($visitor_preview['rows'] > 0));

    // "Shrink now" only where a rebuild has room to give back.
    $visitor_shrink_offered = $visitor_innodb && pg_visitor_shrink_offered($visitor_shrink_facts['gain']);

    $visitor_card = $visitor_alert . '
                    <dl class="row small mb-5">' . $visitor_fact_list . '
                    </dl>
                    <p class="mb-3">' . h($visitor_will) . '</p>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <button type="button" id="pg_visitor_cleanup" class="btn btn-sm btn-outline theme-danger text-nowrap" data-confirm="' . h($visitor_confirm) . '"' . ($visitor_enabled ? '' : ' disabled') . '><i class="bi bi-trash3 me-1" aria-hidden="true"></i>' . h(lang('Clean up visitor records now')) . '</button>
                        ' . ($visitor_innodb
                            ? (!$visitor_shrink_offered ? '' : $engine_button('visitor_shrink', 'visitors', lang('Shrink now'), 'bi-arrows-collapse', $visitor_shrink_facts['worth'] ? 'btn-outline theme-warning' : 'btn-outline theme-secondary', lang(array(
                                'string' => 'Rebuild the visitors table now to make its file smaller? The site keeps running meanwhile; the database server needs about {var:1} of free disk until the rebuild ends, which takes minutes on a large table.',
                                'vars' => array(pg_innodb_size_label($visitor_shrink_facts['needed'])),
                            )), ($engine_tools && ($visitor_shrink_reason !== 'shared_tablespace') && !$visitor_moving)))
                            : $engine_button('optimize', 'visitors', lang('Optimize table'), 'bi-arrow-repeat', isset($engine_candidates['visitors']) ? 'btn-outline theme-warning' : 'btn-outline theme-secondary', lang('Optimize {var:1} now? The whole table is rewritten: it needs free disk space about the size of the table and takes minutes on a large one. Do it at a quiet hour, after a backup.'), ($engine_tools && ($visitor_catalog['engine'] !== '') && !$visitor_moving))) . (($visitor_catalog['engine'] === 'myisam') && !$visitor_moving ? '
                        ' . $engine_button('visitor_move', 'visitors', lang('Move to InnoDB now'), 'bi-database-gear', 'btn-outline theme-warning', lang(array(
                            'string' => 'Move the visitors table to InnoDB now? A copy is built next to it a few thousand records at a time while the site keeps running, so the database server needs about {var:1} of free disk until the old table is removed. The general job carries the move on.',
                            'vars' => array(pg_innodb_size_label(pg_visitor_move_disk_needed($visitor_catalog))),
                        )), ($engine_tools && $engine_capability['ok'])) : '') . ((($visitor_move_kind === 'split') && !$visitor_overflow && !$visitor_moving) ? '
                        ' . $engine_button('visitor_move', 'visitors', lang('Split into months now'), 'bi-calendar3', 'btn-outline theme-secondary', lang(array(
                            'string' => 'Split the visitors table into one partition per month now? A copy is built next to it a few thousand records at a time while the site keeps running, so the database server needs about {var:1} of free disk until the old table is removed. The general job carries the split on.',
                            'vars' => array(pg_innodb_size_label(pg_visitor_move_disk_needed($visitor_catalog))),
                        )), $engine_tools) : '') . '
                    </div>
                    <div id="pg_visitor_cleanup_progress" class="small mt-3" role="status" aria-live="polite"></div>
                    <div class="small fg-secondary mt-3">' . h(($visitor_layout['state'] === 'monthly')
                        ? lang('Records are kept in one partition per month. Once all of a month is older than the period, the general job drops it in a moment and its file goes back to the disk; the records of the month the period ends in are removed a chunk at a time.')
                            . ($visitor_shrink_offered ? ' ' . lang('Shrink now rebuilds the table at once.') : '')
                        : ($visitor_innodb
                        ? lang('Removing records does not make the file on disk smaller by itself: the room is reused by new visits. Once much of the file is free, the general job rebuilds the table at the quietest hour of the day while the site keeps running, which gives the room back to the disk.')
                            . ($visitor_shrink_offered ? ' ' . lang('Shrink now does it at once.') : '')
                        : lang('Removing records does not make the file on disk smaller by itself: the room is reused by new visits. Optimize table gives it back to the disk; that is a separate, optional step.'))) . '</div>';
}

// -- Tables on MyISAM ---------------------------------------------------------

// A table stands straight in the card (.pg-card-table); an alert keeps the
// card's padded body.
$engine_list_body = 'card-body';

if (count($engine_pending) == 0) {

    $engine_list = '
                    <div class="alert theme-success d-flex gap-3 align-items-start mb-0">
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                        <div>' . h(lang('All tables are on InnoDB.')) . '</div>
                    </div>';

} else {

    $engine_rows = '';

    foreach ($engine_pending as $engine_table => $engine_row) {

        $engine_estimate = $engine_row['row_estimate'];
        $engine_too_wide = (is_array($engine_estimate) && ($engine_estimate['fits'] === false));

        if (!is_array($engine_estimate)) {

            $engine_note = '<span class="small fg-secondary">—</span>';

        } elseif ($engine_too_wide) {

            $engine_charsets = array();

            foreach ($engine_estimate['charsets'] as $engine_charset => $engine_charset_columns) {
                $engine_charsets[] = lang(array('string' => '{var:1} = {var:2} columns', 'vars' => array($engine_charset, pg_format_number($engine_charset_columns, 0))));
            }

            $engine_note = '<span class="badge theme-warning">' . h(lang('Too wide for InnoDB')) . '</span>
                                    <div class="small fg-secondary">' . h(lang(array(
                                        'string' => '{var:1} / {var:2} bytes, {var:3} of {var:4} columns inline; {var:5}',
                                        'vars' => array(
                                            pg_format_number($engine_estimate['bytes'], 0),
                                            pg_format_number($engine_estimate['limit'], 0),
                                            pg_format_number($engine_estimate['inline_columns'], 0),
                                            pg_format_number($engine_estimate['columns'], 0),
                                            implode(', ', $engine_charsets),
                                        ),
                                    ))) . '</div>';

        } else {

            $engine_note = '<span class="small fg-secondary">' . h(lang(array(
                'string' => '{var:1} / {var:2} bytes',
                'vars' => array(pg_format_number($engine_estimate['bytes'], 0), pg_format_number($engine_estimate['limit'], 0)),
            ))) . '</span>';

        }

        $engine_rows .= '
                            <tr>
                                <td><code>' . h($engine_table) . '</code></td>
                                <td class="text-end">' . h(pg_format_number($engine_row['rows'], 0)) . '</td>
                                <td class="text-end">' . h(pg_innodb_size_label($engine_row['bytes'])) . '</td>
                                <td>' . h($engine_name($engine_row['engine'])) . '</td>
                                <td>' . $engine_note . '</td>
                                <td class="text-end">
                                    ' . $engine_button('convert', $engine_table, lang('Convert'), 'bi-database-gear', 'btn-outline theme-warning', $engine_confirm_convert, ($engine_buttons && !$engine_too_wide)) . '
                                </td>
                            </tr>';
    }

    $engine_list_body = 'card-body p-0';

    $engine_list = '
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 pg-card-table">
                            <thead>
                                <tr>
                                    <th>' . h(lang('Table')) . '</th>
                                    <th class="text-end">' . h(lang('Rows')) . '</th>
                                    <th class="text-end">' . h(lang('Size')) . '</th>
                                    <th>' . h(lang('Engine')) . '</th>
                                    <th>' . h(lang('Note')) . '</th>
                                    <th class="text-end">' . h(lang('Action')) . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $engine_rows . '
                            </tbody>
                        </table>
                    </div>';
}

// -- Table health -------------------------------------------------------------

$health_when = ($engine_health['checked_at'] > 0)
    ? get_relative_time(array('timestamp' => $engine_health['checked_at'], 'format' => 'plain_text', 'mid_sentence' => true))
    : '';

$health_header_note = ($health_when !== '')
    ? lang(array('string' => 'checked {var:1}', 'vars' => array($health_when)))
    : lang('not checked yet');

$health_list_body = 'card-body';

if (count($engine_health['issues']) == 0) {

    // The hourly check reads only the MyISAM and Aria tables; "Check all
    // tables" reads every one until the next hourly check replaces its
    // report. The sentence says which of the two the figure counts.
    if ($engine_health['tables'] >= count($engine_catalog)) {
        $health_summary = lang(array('string' => 'All tables are healthy ({var:1} tables, checked {var:2})', 'vars' => array(pg_format_number($engine_health['tables'], 0), $health_when)));
    } elseif ($engine_health['tables'] == 0) {
        $health_summary = lang(array('string' => 'The hourly check found no MyISAM table to read (checked {var:1}). "Check all tables" reads the InnoDB tables.', 'vars' => array($health_when)));
    } else {
        $health_summary = lang(array('string' => '{var:1} MyISAM tables are healthy (checked {var:2})', 'vars' => array(pg_format_number($engine_health['tables'], 0), $health_when)));
    }

    $health_list = ($health_when !== '')
        ? '
                    <div class="alert theme-success d-flex gap-3 align-items-start mb-3">
                        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                        <div>' . h($health_summary) . '</div>
                    </div>'
        : '
                    <div class="alert theme-secondary d-flex gap-3 align-items-start mb-3">
                        <i class="bi bi-hourglass" aria-hidden="true"></i>
                        <div>' . h(lang('The tables have not been checked yet.')) . '</div>
                    </div>';

    // The summary for a check that found no MyISAM table already says
    // what the two checks read; the note would repeat it.
    if (($health_when === '') || ($engine_health['tables'] > 0)) {
        $health_list .= '
                    <div class="small fg-secondary">' . h(lang('The hourly check reads the MyISAM tables; "Check all tables" reads every table, InnoDB included.')) . '</div>';
    }

} else {

    $health_badges = array(
        'error' => '<span class="badge theme-danger">' . h(lang('Error')) . '</span>',
        'check_failed' => '<span class="badge theme-secondary">' . h(lang('Check failed')) . '</span>',
        'repaired' => '<span class="badge theme-warning">' . h(lang('Repaired')) . '</span>',
    );

    $health_rows = '';

    foreach ($engine_health['issues'] as $health_table => $health_states) {

        $health_engine = isset($engine_catalog[$health_table]) ? $engine_catalog[$health_table]['engine'] : '';

        $health_status = '';

        foreach ($health_states as $health_state) {
            $health_status .= $health_badges[$health_state] . ' ';
        }

        $health_actions = '';

        if (isset($engine_catalog[$health_table])) {

            $health_actions = $engine_button('check', $health_table, lang('Check'), 'bi-clipboard-check', 'btn-outline theme-secondary', $engine_confirm_check, $engine_tools);

            if (pg_db_table_repairable($engine_catalog[$health_table])) {
                $health_actions .= ' ' . $engine_button('repair', $health_table, lang('Repair'), 'bi-wrench-adjustable', 'btn-outline theme-warning', $engine_confirm_repair, $engine_tools);
            }
        }

        $health_rows .= '
                            <tr>
                                <td><code>' . h($health_table) . '</code></td>
                                <td>' . h($engine_name($health_engine)) . '</td>
                                <td>' . $health_status . '</td>
                                <td class="text-end text-nowrap">' . $health_actions . '</td>
                            </tr>';
    }

    $health_list_body = 'card-body p-0';

    $health_list = '
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 pg-card-table">
                            <thead>
                                <tr>
                                    <th>' . h(lang('Table')) . '</th>
                                    <th>' . h(lang('Engine')) . '</th>
                                    <th>' . h(lang('Status')) . '</th>
                                    <th class="text-end">' . h(lang('Action')) . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $health_rows . '
                            </tbody>
                        </table>
                    </div>';
}

// -- All tables ---------------------------------------------------------------

// Every table is printed: the list table driver sorts and searches them in
// the browser (browser mode) and keeps a heading's sort, largest first until
// another is chosen. The row buttons are heard by the delegated listener
// below.
$catalog_columns = array(
    'table' => array('heading' => lang('Table')),
    'engine' => array('heading' => lang('Engine'), 'kind' => 'badge'),
    'rows' => array('heading' => lang('Rows'), 'kind' => 'number'),
    'size' => array('heading' => lang('Size'), 'kind' => 'number'),
    'free' => array('heading' => lang('Free space'), 'kind' => 'number'),
    'collation' => array('heading' => lang('Collation')),
    'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
);
$catalog_sort_columns = array();

foreach ($catalog_columns as $key => $spec) {
    if ($key !== 'actions') {
        $catalog_sort_columns[$key] = $spec['heading'];
    }
}

$catalog_state = pg_list_state('database_engine', $catalog_sort_columns, array('sort' => 'size', 'order' => 'desc'));
$catalog_rows = array();
$catalog_bytes = 0.0;
$catalog_free = 0.0;

foreach ($engine_catalog as $catalog_table => $catalog_row) {

    $catalog_bytes += $catalog_row['bytes'];
    $catalog_free += $catalog_row['free'];

    if ($catalog_row['engine'] === '') {
        $catalog_engine = '<span class="badge theme-danger">' . h(lang('unreadable')) . '</span>';
    } elseif ($catalog_row['engine'] === 'myisam') {
        $catalog_engine = '<span class="badge theme-secondary">MyISAM</span>';
    } elseif ($catalog_row['engine'] === 'innodb') {
        $catalog_engine = 'InnoDB';
    } else {
        $catalog_engine = h($engine_name($catalog_row['engine']));
    }

    $catalog_candidate = isset($engine_candidates[$catalog_table]);

    $catalog_rows[] = array(
        'id' => count($catalog_rows) + 1,
        'cells' => array(
            'table' => pg_list_cell('<code>' . h($catalog_table) . '</code>', 'align-middle', array('data-pg-sort-value' => (string) $catalog_table)),
            'engine' => pg_list_cell($catalog_engine, 'align-middle', array('data-pg-sort-value' => (string) $catalog_row['engine'])),
            'rows' => pg_list_cell_export(pg_list_cell(h(pg_format_number($catalog_row['rows'], 0)), 'align-middle', array('data-pg-sort-value' => (int) $catalog_row['rows'])), 'number', (int) $catalog_row['rows']),
            'size' => pg_list_cell(h(pg_innodb_size_label($catalog_row['bytes'])), 'align-middle', array('data-pg-sort-value' => sprintf('%.0f', $catalog_row['bytes']))),
            'free' => pg_list_cell(h(pg_innodb_size_label($catalog_row['free'])), 'align-middle' . ($catalog_candidate ? ' fg-warning fw-semibold' : ''), array('data-pg-sort-value' => sprintf('%.0f', $catalog_row['free']))),
            'collation' => pg_list_cell(h($catalog_row['collation']), 'align-middle small fg-secondary'),
            'actions' => pg_list_cell($engine_optimize_button($catalog_table, ($engine_tools && ($catalog_row['engine'] !== '')))),
        ),
    );
}

$catalog_list = pg_list_table_printed(array(
    'list' => 'database_engine',
    'columns' => $catalog_columns,
    'levels' => $catalog_state['sorts'],
    'rows' => $catalog_rows,
));

// -- Server -------------------------------------------------------------------

$fact = function ($value) {
    return (($value === null) || ($value === '')) ? '—' : (string) $value;
};

$fact_switch = function ($value) {
    if ($value === null) {
        return '—';
    }
    return in_array(strtoupper(trim((string) $value)), array('1', 'ON'), true) ? lang('On') : lang('Off');
};

$fact_size = function ($value) {
    return ($value === null) ? '—' : pg_innodb_size_label($value);
};

$fact_uptime = '—';

if ($engine_facts['uptime'] !== null) {
    $fact_uptime = lang(array('string' => '{var:1} d {var:2} h', 'vars' => array(
        pg_format_number(floor((int) $engine_facts['uptime'] / 86400), 0),
        pg_format_number(floor(((int) $engine_facts['uptime'] % 86400) / 3600), 0),
    )));
}

$fact_charset = $fact($engine_facts['charset']);

if ($engine_facts['collation'] !== null) {
    $fact_charset .= ' / ' . $engine_facts['collation'];
}

// The measure of the moment, and beside it the range of the general job's
// hourly medians over the last day (pg_db_answer_hourly_run()).
$fact_answer = pg_db_answer_time_label($engine_facts['answer_time']);
$fact_answer_day = pg_db_answer_day_label(pg_db_answer_day_range(pg_db_answer_record_read(), time()));

if ($fact_answer_day !== '') {
    $fact_answer .= ' · ' . $fact_answer_day;
}

$fact_rows = array(
    lang('Version') => $fact($engine_facts['version']),
    lang('Database') => $fact($engine_facts['database']),
    lang('Character set') => $fact_charset,
    lang('Connection character set') => $fact($engine_facts['connection_charset']),
    lang('Default engine') => $fact($engine_facts['default_engine']),
    lang('InnoDB row format') => $fact($engine_facts['row_format']),
    'innodb_file_per_table' => $fact_switch($engine_facts['file_per_table']),
    'innodb_strict_mode' => $fact_switch($engine_facts['strict_mode']),
    lang('Buffer pool') => $fact_size($engine_facts['buffer_pool']),
    lang('Query answer time') => $fact_answer,
    lang('Page size') => $fact_size($engine_facts['page_size']),
    'max_allowed_packet' => $fact_size($engine_facts['max_allowed_packet']),
    lang('Isolation level') => $fact($engine_facts['isolation']),
    lang('Server uptime') => $fact_uptime,
    lang('Connections') => $fact($engine_facts['threads_connected']) . ' / ' . $fact($engine_facts['max_connections']),
);

$fact_list = '';

foreach ($fact_rows as $fact_label => $fact_value) {
    $fact_list .= '
                                    <dt class="col-6 fw-normal fg-secondary text-break">' . h($fact_label) . '</dt>
                                    <dd class="col-6 mb-1 text-break">' . h($fact_value) . '</dd>';
}

echo pg_page_shell(array(
    'title' => lang('Database Engine'),
    'extra classes' => 'setting pg-measure-edit',
    'icon' => 'setting',
    'heading' => lang('Database Engine'),
));

echo '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->output_notices() . '

            ' . pg_screen_toolbar(array(
                'secondary' => array(
                    $engine_button('check_all', '', lang('Check all tables'), 'bi-clipboard-check', 'pg-button pg-button-ghost', lang('Check all tables now? Every table is read in full and a broken MyISAM table is repaired; on a large database that takes minutes. Take a backup first.'), $engine_tools),
                    (pg_backup_role_allowed($user['role']) ? '<a class="pg-button pg-button-ghost" href="backups.php"><i class="bi bi-archive" aria-hidden="true"></i>' . h(lang('Backup Manager')) . '</a>' : ''),
                    '<a class="pg-button pg-button-ghost" href="welcome.php"><i class="bi bi-heart-pulse" aria-hidden="true"></i>' . h(lang('System Status')) . '</a>',
                    ((((int) $user['role'] === 0) && !pg_hosted()) ? '<a class="pg-button pg-button-ghost" href="software_repair.php#rerun"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Run upgrade steps again')) . '</a>' : ''),
                ),
            ), array('class' => 'navigation')) . '

            ' . $engine_alerts . '

            <div class="row g-5 mb-12">
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                    <div class="card mb-12">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Findings')) . '</h2>
                        <div class="card-body">' . $findings_list . '
                        </div>
                    </div>
                    <div class="card mb-12" id="visitor-records">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . h(lang('Visitor records')) . '</h2>
                            <code class="small">visitors</code>
                        </div>
                        <div class="card-body">' . $visitor_card . '
                        </div>
                    </div>
                    <div class="card mb-12">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Tables on MyISAM')) . '</h2>
                        <div class="' . $engine_list_body . '">' . $engine_list . '
                        </div>
                    </div>
                    <div class="card mb-12">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . h(lang('Table health')) . '</h2>
                            <span class="small fg-secondary">' . h($health_header_note) . '</span>
                        </div>
                        <div class="' . $health_list_body . '">' . $health_list . '
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . h(lang('All tables')) . '</h2>
                            ' . pg_list_table_search_box('database_engine') . '
                        </div>
                        <div class="card-body p-0">
                            ' . pg_list_table_html($catalog_list['source'], $catalog_list['page'], lang('All tables')) . '
                        </div>
                    </div>
                </div>
                <div class="col-12 lg:col-4 2xl:col-3 order-2">
                    <div class="pg-engine-side">
                        <div class="card mb-5">
                            <div class="card-body">
                                <div class="small fg-secondary">' . h(lang('Tables')) . '</div>
                                <div class="h4 mb-3 pg-fg-emphasis">' . h(pg_format_number(count($engine_catalog), 0)) . '</div>
                                <div class="small fg-secondary">' . h(lang('Total size')) . '</div>
                                <div class="h4 mb-3 pg-fg-emphasis">' . h(pg_innodb_size_label($catalog_bytes)) . '</div>
                                <div class="small fg-secondary">' . h(lang('Free space')) . '</div>
                                <div class="h4 mb-3 pg-fg-emphasis">' . h(pg_innodb_size_label($catalog_free)) . '</div>
                                <div class="small fg-secondary">' . h(lang('InnoDB')) . '</div>
                                <div class="h4 mb-3 pg-fg-emphasis">' . h(pg_format_number($engine_on_innodb, 0)) . ' / ' . h(pg_format_number(count($engine_catalog), 0)) . '</div>
                                <div class="small fg-secondary">' . h(lang('MyISAM')) . '</div>
                                <div class="h4 mb-0 pg-fg-emphasis">' . h(pg_format_number($engine_on_myisam, 0)) . '</div>
                            </div>
                        </div>
                        <div class="card mb-5">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Server')) . '</h2>
                            <div class="card-body">
                                <dl class="row small mb-0">' . $fact_list . '
                                </dl>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-body small">
                                <p>' . h(lang('While a table is converted it is copied whole, and every write to it waits until the copy ends. On a large table that takes minutes.')) . '</p>
                                <p>' . h(lang('Take a backup of the database first, and convert one table at a time when the site is quiet.')) . '</p>
                                <p>' . h(lang('The site works on either engine; a table left on MyISAM is not an error.')) . '</p>
                                <p class="mb-0">' . h(lang('OPTIMIZE TABLE rewrites the table. On InnoDB it needs free disk space the size of the table and the site keeps writing to it meanwhile; on MyISAM writes wait.')) . '</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <form id="pg_engine_form" action="database_engine.php" method="post" class="d-none disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="action" value="">
                <input type="hidden" name="table" value="">
            </form>
        </div>
    </div>
</main>
<script>
    // One form outside the tables, filled by the button that was clicked.
    document.addEventListener("click", function (event) {
        var button = event.target.closest ? event.target.closest(".pg-engine-action") : null;
        if (!button || button.disabled) {
            return;
        }
        var table = button.getAttribute("data-table") || "";
        var question = (button.getAttribute("data-confirm") || "").replace("{var:1}", table);
        if ((question !== "") && !window.confirm(question)) {
            return;
        }
        var form = document.getElementById("pg_engine_form");
        form.elements["action"].value = button.getAttribute("data-action") || "";
        form.elements["table"].value = table;
        var buttons = document.querySelectorAll(".pg-engine-action");
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].disabled = true;
        }
        form.submit();
    });

    // The visitor cleanup: one step per request, as many as it takes, with
    // the running count in the card. The last step leaves its notice for the
    // page that loads afterwards.
    (function () {
        var button = document.getElementById("pg_visitor_cleanup");
        if (!button) {
            return;
        }
        var progress = document.getElementById("pg_visitor_cleanup_progress");
        var failed = ' . json_encode(lang('The cleanup stopped:'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
        var sessionEnded = ' . json_encode(lang('Your session has expired. Reload the page and sign in again.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
        var starting = ' . json_encode(lang('Cleaning up; keep this page open…'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
        button.addEventListener("click", function () {
            if (button.disabled || !window.confirm(button.getAttribute("data-confirm") || "")) {
                return;
            }
            var form = document.getElementById("pg_engine_form");
            // Remember which buttons this click locked, so a failed step
            // gives back exactly those and leaves the ones the page drew
            // disabled as they were.
            var locked = [];
            var buttons = document.querySelectorAll(".pg-engine-action, #pg_visitor_cleanup");
            for (var i = 0; i < buttons.length; i++) {
                if (!buttons[i].disabled) {
                    buttons[i].disabled = true;
                    locked.push(buttons[i]);
                }
            }
            form.elements["action"].value = "visitor_cleanup";
            form.elements["table"].value = "visitors";
            if (!window.fetch || !window.FormData) {
                form.submit();
                return;
            }
            var deleted = 0;
            var summarized = 0;
            var step = function () {
                var data = new FormData(form);
                data.append("ajax", "1");
                data.append("deleted_so_far", String(deleted));
                data.append("summarized_so_far", String(summarized));
                window.fetch(form.getAttribute("action"), {method: "POST", body: data, credentials: "same-origin", headers: {"X-Requested-With": "XMLHttpRequest"}})
                    .then(function (response) {
                        // A redirect is the sign-in page: the session has
                        // ended. A refusal carries its sentence in JSON.
                        if (response.redirected) {
                            throw new Error(sessionEnded);
                        }
                        return response.json().then(function (answer) {
                            if (!response.ok || !answer) {
                                throw new Error((answer && answer.text) ? answer.text : ("HTTP " + response.status));
                            }
                            return answer;
                        }, function () {
                            throw new Error("HTTP " + response.status);
                        });
                    })
                    .then(function (answer) {
                        deleted += answer.deleted;
                        summarized += answer.summarized;
                        progress.textContent = answer.text;
                        if (answer.state === "more") {
                            step();
                        } else {
                            window.location.reload();
                        }
                    })
                    .catch(function (error) {
                        progress.textContent = failed + " " + error.message;
                        progress.className = "small mt-3 fg-danger";
                        for (var j = 0; j < locked.length; j++) {
                            locked[j].disabled = false;
                        }
                    });
            };
            progress.textContent = starting;
            step();
        });
    })();
</script>' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();

$liveform->remove_form();
