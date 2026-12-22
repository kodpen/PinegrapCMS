<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Fix the selected in the Maintenance scan (includes/fn/maintenance_scan_fix.php):
 * the plan of one run (safe fixes first, then the ones that ask; an id that is
 * gone, of kind none, above the person's role, a server settings file and
 * an Ignore without its note refused, each with its reason), the boxes and
 * the bar of the Problems row, the confirm's effects, the run's result line
 * and the api.php action's gate.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

function maintenance_scan_fix_test_check($key, $state = 'fail')
{
	return array('key' => $key, 'job' => true, 'state' => $state, 'icon' => 'bi-circle', 'color' => '', 'title' => $key, 'value' => '', 'message' => $key . ' message', 'href' => '');
}

function maintenance_scan_fix_test_finding($id, $kind, $place, $severity = 3)
{
	return array('id' => $id, 'kind' => $kind, 'place' => $place, 'severity' => $severity, 'state' => PG_SECURITY_STATE_OPEN, 'detail' => '', 'note' => '', 'acted_at' => 0, 'first_seen' => 1000, 'last_seen' => 1000);
}

/**
 * Lines as an administrator sees them: two safe checks, a check of kind
 * none, Clean Up, a planted PHP file and a server settings file.
 *
 * @param array $findings extra findings
 * @return array[]
 */
function maintenance_scan_fix_test_lines(array $findings = array())
{
	return pg_maintenance_scan_merge(
		pg_maintenance_scan_from_checks(array(
			maintenance_scan_fix_test_check('Web Server Rules'),
			maintenance_scan_fix_test_check('Database Health', 'warn'),
			maintenance_scan_fix_test_check('PHP Version'),
		)),
		array('Web Server Rules' => true, 'database_deep_check' => true),
		array('setup.php'),
		pg_maintenance_scan_from_findings(array_merge(array(
			maintenance_scan_fix_test_finding(11, 'file_php_unknown', 'shell.php', 4),
			maintenance_scan_fix_test_finding(12, 'file_server_config', 'files/.htaccess', 2),
		), $findings)),
		array(),
		5000
	);
}

function test_maintenance_scan_fix_plan_all_safe()
{
	$plan = pg_maintenance_scan_fix_plan(array('check:Database Health', 'check:Web Server Rules'), maintenance_scan_fix_test_lines(), 0, '');

	pg_assert_same(array('check:Web Server Rules', 'check:Database Health'), $plan['run'], 'safe lines in the list order');
	pg_assert_same(array(), $plan['refused'], 'nothing refused');
	pg_assert_false($plan['asks'], 'no confirm');
}

function test_maintenance_scan_fix_plan_asks_runs_after_safe()
{
	$plan = pg_maintenance_scan_fix_plan(array('security:file_php_unknown:shell.php', 'check:Web Server Rules'), maintenance_scan_fix_test_lines(), 0, '');

	pg_assert_same(array('check:Web Server Rules', 'security:file_php_unknown:shell.php'), $plan['run'], 'safe first, then asks');
	pg_assert_true($plan['asks'], 'an asks line needs the confirm');
}

function test_maintenance_scan_fix_plan_fixes_only_what_was_sent()
{
	$plan = pg_maintenance_scan_fix_plan(array('check:Web Server Rules', 'check:Web Server Rules', 7, ''), maintenance_scan_fix_test_lines(), 0, '');

	pg_assert_same(array('check:Web Server Rules'), $plan['run'], 'one id once; the other safe line is not touched');
	pg_assert_same(array(), $plan['refused'], 'a non-string or empty id is dropped, not refused');
}

function test_maintenance_scan_fix_plan_refuses_kind_none()
{
	$plan = pg_maintenance_scan_fix_plan(array('check:PHP Version'), maintenance_scan_fix_test_lines(), 0, '');

	pg_assert_same(array(), $plan['run'], 'nothing run');
	pg_assert_same(array('check:PHP Version' => 'none'), $plan['refused'], 'kind none refused');
}

function test_maintenance_scan_fix_plan_refuses_a_role_below()
{
	// A manager may repair tables, not the rules file.
	$plan = pg_maintenance_scan_fix_plan(array('check:Web Server Rules', 'check:Database Health'), maintenance_scan_fix_test_lines(), 2, '');

	pg_assert_same(array('check:Database Health'), $plan['run'], 'the manager fix runs');
	pg_assert_same(array('check:Web Server Rules' => 'role'), $plan['refused'], 'the administrator fix is refused');

	$plan = pg_maintenance_scan_fix_plan(array('check:Database Health'), maintenance_scan_fix_test_lines(), 3, '');
	pg_assert_same(array('check:Database Health' => 'role'), $plan['refused'], 'a basic user fixes nothing');
}

function test_maintenance_scan_fix_plan_answers_settled_for_a_gone_id()
{
	$plan = pg_maintenance_scan_fix_plan(array('check:CA Certificate Bundle', 'security:file_php_unknown:gone.php'), maintenance_scan_fix_test_lines(), 0, '');

	pg_assert_same(array(), $plan['run'], 'nothing run');
	pg_assert_same(array('check:CA Certificate Bundle' => 'settled', 'security:file_php_unknown:gone.php' => 'settled'), $plan['refused'], 'already settled, no error');
}

function test_maintenance_scan_fix_plan_runs_clean_up()
{
	$plan = pg_maintenance_scan_fix_plan(array('tool:clean_up'), maintenance_scan_fix_test_lines(), 0, '');

	pg_assert_same(array('tool:clean_up'), $plan['run'], 'Clean Up\'s delete runs');
	pg_assert_same(array(), $plan['refused'], 'nothing refused');
}

function test_maintenance_scan_fix_plan_never_quarantines_a_server_config()
{
	$lines = maintenance_scan_fix_test_lines();

	// Even a line that claims Quarantine for a server settings file.
	foreach ($lines as $index => $line) {
		if ($line['key'] === 'file_server_config') {
			$lines[$index]['fix']['action'] = 'quarantine';
		}
	}

	$plan = pg_maintenance_scan_fix_plan(array('security:file_server_config:files/.htaccess'), $lines, 0, 'ours');
	pg_assert_same(array('security:file_server_config:files/.htaccess' => 'protected'), $plan['refused'], 'never moved');

	$plan = pg_maintenance_scan_fix_plan(array('security:file_server_config:files/.htaccess'), maintenance_scan_fix_test_lines(), 0, 'ours');
	pg_assert_same(array('security:file_server_config:files/.htaccess'), $plan['run'], 'Ignore with a note runs');
}

function test_maintenance_scan_fix_plan_group_and_its_note()
{
	$more = array();

	for ($i = 0; $i < 5; $i++) {
		$more[] = maintenance_scan_fix_test_finding(20 + $i, 'account_new_designer', 'user:' . (20 + $i), 2);
	}

	$lines = maintenance_scan_fix_test_lines($more);
	$group = 'security:account_new_designer';

	$plan = pg_maintenance_scan_fix_plan(array($group), $lines, 0, '   ');
	pg_assert_same(array($group => 'note'), $plan['refused'], 'no note, nothing ignored');

	$plan = pg_maintenance_scan_fix_plan(array($group), $lines, 0, 'Our own staff');
	pg_assert_same(array($group), $plan['run'], 'with a note the group runs');
	pg_assert_same(array(20, 21, 22, 23, 24), pg_maintenance_scan_fix_findings($plan['lines'][$group]), 'each finding of the group');
	pg_assert_true($plan['asks'], 'Ignore asks');
}

function test_maintenance_scan_fix_refusal_words()
{
	pg_assert_same('Already settled', pg_maintenance_scan_fix_refusal('settled', array()), 'settled');
	pg_assert_same('An administrator can fix this.', pg_maintenance_scan_fix_refusal('role', array('fix' => array('role' => 0))), 'role');
	pg_assert_same('Not run yet', pg_maintenance_scan_fix_refusal('later', array()), 'later');
}

function test_maintenance_scan_fix_result_line()
{
	pg_assert_same('2 fixed', pg_maintenance_scan_fix_summary(array('fixed' => 2, 'failed' => 0, 'refused' => 0)), 'all fixed');
	pg_assert_same('3 fixed, 1 could not be fixed', pg_maintenance_scan_fix_summary(array('fixed' => 3, 'failed' => 1, 'refused' => 0)), 'one failed');
	pg_assert_same('Nothing was fixed, 1 could not be fixed, 2 refused', pg_maintenance_scan_fix_summary(array('fixed' => 0, 'failed' => 1, 'refused' => 2)), 'none fixed');
}

function test_maintenance_scan_fix_boxes_on_the_rows()
{
	$lines = maintenance_scan_fix_test_lines();
	$html = pg_maintenance_scan_problems_html(pg_maintenance_scan_for_role($lines, 2), array());

	// Safe ticked, asks unticked, none and above the role without a box.
	pg_assert_contains('data-pg-mscan-tick="check:Database Health" data-pg-mscan-kind="safe" checked', $html, 'safe ticked');
	pg_assert_contains('data-pg-mscan-tick="security:file_php_unknown:shell.php" data-pg-mscan-kind="asks">', $html, 'asks unticked');
	pg_assert_false(strpos($html, 'data-pg-mscan-tick="check:PHP Version"') !== false, 'none has no box');
	pg_assert_false(strpos($html, 'data-pg-mscan-tick="check:Web Server Rules"') !== false, 'above the role has no box');
	pg_assert_contains('data-pg-mscan-tick="tool:clean_up" data-pg-mscan-kind="asks">', $html, 'Clean Up asks: unticked');

	// The bar: the count, the two links, the button with its number.
	pg_assert_contains('id="pg_mscan_count"', $html, 'the count');
	pg_assert_contains('data-pg-mscan-select="all"', $html, 'Select all');
	pg_assert_contains('data-pg-mscan-select="none"', $html, 'Select none');
	pg_assert_contains('id="pg_mscan_fix"', $html, 'Fix the selected');
	pg_assert_contains('role="status"', $html, 'the result is announced');
}

function test_maintenance_scan_fix_confirm_effects()
{
	$lines = maintenance_scan_fix_test_lines();
	$html = pg_maintenance_scan_fix_confirm_html();

	pg_assert_contains('pg-effects', $html, 'the effects list');
	pg_assert_contains('pg-button pg-button-danger', $html, 'the danger button');
	pg_assert_contains('pg-button pg-button-quiet', $html, 'Cancel quiet');
	pg_assert_contains('maxlength="255"', $html, 'the note field');
	pg_assert_contains('data-pg-lines="' . PG_MAINTENANCE_SCAN_FIX_CONFIRM_LINES . '"', $html, 'the confirm names a few lines');
	pg_assert_contains('data-pg-more="+', $html, 'and counts the rest');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$ask = substr($js, (int) strpos($js, 'function fixAsk()'), 4000);

	pg_assert_contains('reds.slice(0, room)', $ask, 'only the first red lines are drawn');
	pg_assert_contains("counted(dialog.getAttribute('data-pg-more'), reds.length - room)", $ask, 'the rest is counted');

	pg_assert_same(array(), pg_maintenance_scan_fix_effects(array('fix' => array('action' => 'server_config_repair'), 'place' => '')), 'a safe fix moves no file');
	pg_assert_same('go', pg_maintenance_scan_fix_effects(maintenance_scan_fix_test_line_of($lines, 'security:file_php_unknown:shell.php'))[0]['kind'], 'a quarantined file is a red line');
}

function maintenance_scan_fix_test_line_of(array $lines, $id)
{
	foreach ($lines as $line) {
		if ($line['id'] === $id) {
			return $line;
		}
	}

	return array();
}

function test_maintenance_scan_fix_action_gate()
{
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains("'maintenance_scan_fix' => array('file' => 'security.php', 'handler' => 'pg_panel_maintenance_scan_fix'", $actions, 'registered');

	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/security.php');
	pg_assert_contains("validate_token();\n\n    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');", $handler, 'token checked before anything runs');
	pg_assert_contains("\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'", $handler, 'POST only');
}

// Runs Fix the selected on one ticked CA Certificate Bundle line in a PHP of
// its own, with the database and the bundle download stood in: while the
// fix runs, the dialog's Save writes the schedule "By hand only" into the
// scan's row. Returns the row the run saved, or null when PHP cannot be
// started again.
function maintenance_scan_fix_test_saved_row()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgmscanfix');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);

$GLOBALS['saved'] = null;

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function h($value) { return htmlspecialchars((string) $value); }
function e($value) { return addslashes((string) $value); }
function log_activity($text, $user = '') {}
function pg_system_status_forget() {}
function pg_security_file_kinds() { return array(); }
function pg_security_content_kinds() { return array(); }
function pg_security_accounts_kinds() { return array(); }
function pg_security_quarantinable($kind) { return false; }
function pg_security_switchable($kind) { return false; }
function pg_config_text_save($name, $value) { $GLOBALS['saved'] = $value; }

function db_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		return 1;
	}

	if (strpos($sql, 'RELEASE_LOCK') !== false) {
		return 1;
	}

	if (strpos($sql, 'FROM config_text') !== false) {
		return $GLOBALS['row'];
	}

	throw new Exception('unexpected db_value: ' . $sql);
}

// The download takes its time; the person saves the schedule meanwhile.
function pg_ca_bundle_update()
{
	$row = json_decode($GLOBALS['row'], true);
	$row['schedule'] = 'manual';
	$GLOBALS['row'] = json_encode($row);

	return array('status' => 'success', 'message' => 'Updated');
}

require $pg_dir . '/includes/fn/maintenance_scan_fix.php';

$line = pg_maintenance_scan_line('check', 'CA Certificate Bundle', '', 'warning', 'CA Certificate Bundle', array('kind' => 'safe', 'action' => 'ca_bundle_update', 'role' => 0, 'tool' => 'ca_bundle_update'));
$GLOBALS['row'] = json_encode(array('schedule' => 'daily', 'finished' => 1000, 'told' => 1000, 'lines' => array($line), 'counts' => array('lines' => 1, 'checks' => 26, 'clean' => 25)));

$run = pg_maintenance_scan_fix_run(array($line['id']), '', array('id' => 1, 'role' => 0), 8);

echo json_encode(array('counts' => $run['counts'], 'saved' => json_decode((string) $GLOBALS['saved'], true)));
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result) || !isset($result['saved'])) {
		return array('error' => implode("\n", $lines));
	}

	return $result;
}

function test_maintenance_scan_fix_keeps_a_schedule_saved_meanwhile()
{
	$run = maintenance_scan_fix_test_saved_row();

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : '');
	pg_assert_same(1, (int) $run['counts']['fixed'], 'the ticked line is fixed');
	pg_assert_same(array(), $run['saved']['lines'], 'and leaves the stored lines');
	pg_assert_same(26, (int) $run['saved']['counts']['clean'], 'counted clean');
	pg_assert_same('manual', $run['saved']['schedule'], 'the schedule saved while the fix ran is kept');
}

function test_maintenance_scan_fix_database_tables_from_report()
{
	$swept = false;
	$sweep = function () use (&$swept) {
		$swept = true;
		return array('other' => array('error'));
	};

	$report = array(
		'api_request_log' => array('healthy'),
		'log'             => array('healthy'),
		'page'            => array('error'),
		'orders'          => array('check_failed'),
		'style'           => array('repaired'),
		'forms'           => array('healthy', 'error'),
	);

	pg_assert_same(array('forms', 'orders', 'page'), pg_maintenance_database_fix_tables($report, $sweep), 'only the tables the report marks broken');
	pg_assert_false($swept, 'a report is read, no sweep runs');

	pg_assert_same(array(), pg_maintenance_database_fix_tables(array('api_request_log' => array('healthy'), 'style' => array('repaired')), $sweep), 'a healthy or repaired table is never in the list');
	pg_assert_false($swept, 'an empty list is no reason to sweep');
}

function test_maintenance_scan_fix_database_tables_without_report()
{
	$swept = 0;
	$sweep = function () use (&$swept) {
		$swept++;
		return array('api_request_log' => array('healthy'), 'log' => array('error'), 'user' => array('healthy'));
	};

	pg_assert_same(array('log'), pg_maintenance_database_fix_tables(null, $sweep), 'no report: the light sweep marks the list');
	pg_assert_same(1, $swept, 'the light sweep runs once');

	pg_assert_same(array(), pg_maintenance_database_fix_tables(null, function () {
		return array();
	}), 'a sweep that finds nothing: nothing to check');
}
