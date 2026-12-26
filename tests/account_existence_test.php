<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The setting "Do not say whether an address has an account"
 * (includes/fn/account_existence.php): what the one function answers, when
 * the switch is offered, its line and warning, its save with its audit line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_settings_fold.php');

function _account_existence_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// Runs an expression on the module alone, with the database and the mail
// settings answered by $facts: has, value, saves, ok, way, warned. Answers the
// expression, what was saved and the audit lines.
function _account_existence_run(array $facts, $expression)
{
	$folder = sys_get_temp_dir() . '/pg_account_existence_' . getmypid();
	@mkdir($folder . '/includes/fn', 0700, true);
	file_put_contents($folder . '/includes/fn/mail_sending_rows.php', "<?php\n");
	$script = $folder . '/run.php';
	file_put_contents($script, '<?php
		define("PG_FUNCTIONS_DIR", ' . var_export($folder, true) . ');
		$facts = ' . var_export($facts + array('has' => true, 'value' => '', 'saves' => true, 'ok' => true, 'way' => 'mail', 'warned' => false), true) . ';
		$saved = array();
		$lines = array();
		function pg_schema_has($table, $column = null) { global $facts; return $facts["has"] && ($table === "config_text"); }
		function pg_config_text($name) { global $facts; return ($facts["has"] && ($name === "account_existence_hidden")) ? (string) $facts["value"] : ""; }
		function pg_config_text_save($name, $value) { global $facts, $saved; $saved[] = array($name, $value); return $facts["saves"]; }
		function pg_audit() { global $lines; $lines[] = func_get_args(); }
		function db_value($sql) { global $facts; return $facts["value"]; }
		function db_item($sql) { return array("status" => "failed"); }
		function pg_mail_queue_ready() { return true; }
		function pg_mail_way_read($kind) { global $facts; return array("ok" => $facts["ok"] && ($kind === "system"), "way" => $facts["way"]); }
		function pg_mail_transport_warning_shown($row, $way) { global $facts; return $facts["warned"] && ($way === $facts["way"]); }
		require ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php', true) . ';
		$answer = ' . $expression . ';
		echo json_encode(array($answer, $saved, $lines));');
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)), true);
	unlink($script);
	unlink($folder . '/includes/fn/mail_sending_rows.php');
	rmdir($folder . '/includes/fn');
	rmdir($folder . '/includes');
	rmdir($folder);

	return $answer;
}

function test_account_existence_the_one_answer()
{
	$ask = 'pg_account_existence_hidden()';

	pg_assert_same(false, _account_existence_run(array(), $ask)[0], 'no row: off, as a site starts');
	pg_assert_same(true, _account_existence_run(array('value' => '1'), $ask)[0], 'on');
	pg_assert_same(false, _account_existence_run(array('has' => false, 'value' => '1'), $ask)[0], 'no table yet: off');
}

function test_account_existence_switch_is_offered_once_every_door_is_closed()
{
	$closed = "array('a' => array('step' => 'AE2', 'closed' => true), 'b' => array('step' => 'AE4', 'closed' => true))";
	$open = str_replace("'AE4', 'closed' => true", "'AE4', 'closed' => false", $closed);

	pg_assert_same(true, _account_existence_run(array(), 'pg_account_existence_offered(' . $closed . ')')[0], 'every door closed');
	pg_assert_same(false, _account_existence_run(array(), 'pg_account_existence_offered(' . $open . ')')[0], 'one door open');
	pg_assert_same(false, _account_existence_run(array('has' => false), 'pg_account_existence_offered(' . $closed . ')')[0], 'before the upgrade');

	$all = !in_array(false, array_column(pg_account_existence_doors(), 'closed'), true);
	pg_assert_same($all, _account_existence_run(array(), 'pg_account_existence_offered()')[0], 'the site\'s own doors');
}

// A door is a line "- AE2 `key`: ..." of the memory file.
function test_account_existence_doors_are_the_ones_memory_lists()
{
	$memory = (string) file_get_contents(dirname(__DIR__) . '/docs/memory/core/account-existence-doors.md');
	preg_match_all('/^- (AE\d) `([a-z_]+)`: \S/m', $memory, $lines, PREG_SET_ORDER);

	$listed = array();

	foreach ($lines as $line) {
		$listed[$line[2]] = $line[1];
	}

	pg_assert_same($listed, array_map(function ($door) {
		return $door['step'];
	}, pg_account_existence_doors()), 'the same doors, steps and order');
	pg_assert_same(count($lines), count($listed), 'each door once');
}

function test_account_existence_mail_stopped()
{
	$ask = 'pg_account_existence_mail_stopped()';

	pg_assert_same(false, _account_existence_run(array(), $ask)[0], 'e-mail leaves');
	pg_assert_same(true, _account_existence_run(array('ok' => false, 'way' => 'none'), $ask)[0], 'no way to send, or an account to connect again');
	pg_assert_same(true, _account_existence_run(array('warned' => true), $ask)[0], 'PHP mail() refused the newest message');
}

function test_account_existence_the_rows_line()
{
	$off = pg_security_fold_membership(false, 7);
	$on = pg_security_fold_membership(false, 7, true);

	pg_assert_same(lang('No expiration warning'), $off['line'], 'off: the line as it was');
	pg_assert_same(lang('Accounts not disclosed') . ' · ' . lang('No expiration warning'), $on['line'], 'on: the line names it');
}

function test_account_existence_switch_and_save()
{
	$pane = _account_existence_source('includes/settings/security.php');
	$save = _account_existence_source('includes/settings/security.save.php');

	pg_assert_contains("lang('Do not say whether an address has an account')", $pane);
	pg_assert_contains('!$account_existence_offered ? \'\' :', $pane, 'drawn only while offered');
	pg_assert_contains('$account_existence_hidden && pg_account_existence_mail_stopped()', $pane, 'the warning stands while it is on and no e-mail leaves');
	pg_assert_contains("pg_settings_link('mail_sending', 'pgset-mail-system')", $pane, 'the warning links E-mail sending');
	pg_assert_true(preg_match('/if \(pg_account_existence_offered\(\)\) \{\s+pg_account_existence_save\(post_value\(\'account_existence_hidden\'\) == 1\);/', $save) === 1, 'written only where it is drawn');
}

function test_account_existence_save_writes_the_row_and_its_audit_line()
{
	$line = function ($from, $to) {
		return array('update', 'settings', 0, array('account_existence_hidden' => $from), array('account_existence_hidden' => $to), 'security');
	};

	pg_assert_same(array(true, array(array('account_existence_hidden', '1')), array($line('0', '1'))), _account_existence_run(array(), 'pg_account_existence_save(true)'), 'switched on');
	pg_assert_same(array(true, array(array('account_existence_hidden', '')), array($line('1', '0'))), _account_existence_run(array('value' => '1'), 'pg_account_existence_save(false)'), 'switched off: the row goes');
	pg_assert_same(array(true, array(), array()), _account_existence_run(array('value' => '1'), 'pg_account_existence_save(true)'), 'unchanged: nothing written, no line');
	pg_assert_same(array(false, array(array('account_existence_hidden', '1')), array()), _account_existence_run(array('saves' => false), 'pg_account_existence_save(true)'), 'a failed write leaves no line');
}
