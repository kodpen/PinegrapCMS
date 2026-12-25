<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation starts with the secure settings: strong passwords
 * required, the password hint off, the firewall and its bot filter on in
 * monitor mode. Every starter ends with the same values, a restored backup
 * keeps its own, the installer asks the administrator's password by the
 * strong password rule, and System Status shows none of the four red.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function install_secure_settings_test_values()
{
	return array(
		'strong_password' => '1',
		'password_hint' => '0',
		'waf_enabled' => '1',
		'waf_mode' => 'monitor',
		'block_unknown_bots' => '1',
	);
}

// The config row of the baseline as column => value.
function install_secure_settings_test_baseline_row()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	if (preg_match('/^INSERT INTO `config` \(([^)]*)\) VALUES\s*\((.*)\);\s*$/m', $sql, $match) !== 1) {
		return array();
	}

	preg_match_all("/'(?:[^'\\\\]|\\\\.|'')*'|[^,']+/", $match[2], $values);
	$columns = explode(',', str_replace('`', '', $match[1]));

	return (count($columns) === count($values[0])) ? array_combine($columns, $values[0]) : array();
}

function test_install_secure_settings_values()
{
	$values = array_map('strval', pg_install_secure_settings());

	pg_assert_same(install_secure_settings_test_values(), $values, 'what a new installation starts with');
}

function test_install_secure_settings_baseline_row()
{
	$row = install_secure_settings_test_baseline_row();
	pg_assert_true(count($row) > 0, 'the config row of the baseline is read');

	foreach (install_secure_settings_test_values() as $column => $value) {
		pg_assert_same($value, isset($row[$column]) ? trim($row[$column], "'") : null, 'baseline: ' . $column);
	}
}

// The classic starter's own dump, read by the column order of its table.
function test_install_secure_settings_classic_starter_dump()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/data/backups/english_default/sql.sql');
	$found = preg_match('/^CREATE TABLE `config` \((.*?)^\)/ms', $sql, $table) === 1
		&& preg_match('/^INSERT INTO `config` VALUES \((.*)\);\s*$/m', $sql, $match) === 1;
	pg_assert_true($found, 'the config table and its row are read');

	if (!$found) {
		return;
	}

	preg_match_all('/^\s+`(\w+)` /m', $table[1], $columns);
	preg_match_all("/'(?:[^'\\\\]|\\\\.|'')*'|[^,']+/", $match[1], $values);
	pg_assert_same(count($columns[1]), count($values[0]), 'one value for each column');
	$row = (count($columns[1]) === count($values[0])) ? array_combine($columns[1], $values[0]) : array();

	pg_assert_same('1', isset($row['strong_password']) ? $row['strong_password'] : null, 'strong password');
	pg_assert_same('0', isset($row['password_hint']) ? $row['password_hint'] : null, 'password hint');
}

// Every starter, the baseline and a starter folder alike, ends with the
// values: the step runs after the versions, which add the firewall's columns.
function test_install_secure_settings_every_starter_owes_them()
{
	$starter = pg_install_owed_new('en', array(), 1, true, null);
	pg_assert_true(in_array('secure_settings', pg_install_owed_pending($starter), true), 'a starter site');

	$starter['baseline'] = true;
	pg_assert_true(in_array('secure_settings', pg_install_owed_pending($starter), true), 'the baseline');

	$backup = pg_install_owed_new('', array(), 4, true, null);
	pg_assert_false(in_array('secure_settings', pg_install_owed_pending($backup), true), 'a restored backup keeps its own settings');
}

function test_install_secure_settings_step_writes_each_column_there_is()
{
	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$written = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function install_column_exists($table, $column) { return ($table === 'config') && ($column !== 'block_unknown_bots'); }
function db_q($sql, $values) { global $written; $written[] = array($sql, $values); return true; }
require $pg_dir . '/includes/fn/install_first_day.php';
require $pg_dir . '/includes/fn/install_owed.php';
$step = pg_install_owed_step('secure_settings', pg_install_owed_new('en', array(), 1, true, null));
echo json_encode(array('written' => $written, 'line' => $step['line'][2]));
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(
		array(
			array('UPDATE config SET strong_password = ?', array('1')),
			array('UPDATE config SET password_hint = ?', array('0')),
			array('UPDATE config SET waf_enabled = ?', array('1')),
			array('UPDATE config SET waf_mode = ?', array('monitor')),
		),
		isset($result['written']) ? $result['written'] : $result,
		'each value in its column, a column that is not there left out');
	pg_assert_same('ok', isset($result['line']) ? $result['line'] : null, 'the screen says it');
}

function test_install_secure_settings_admin_password()
{
	$refusal = pg_install_admin_password_refusal('12345678');

	pg_assert_same(lang('The password you entered does not meet the requirements. Please enter a different password.'), $refusal, 'eight digits are refused with the rule\'s own message');
	pg_assert_same($refusal, pg_install_admin_password_refusal(''), 'nothing');
	pg_assert_same($refusal, pg_install_admin_password_refusal('longenoughbutplain'), 'length alone is not enough');
	pg_assert_same('', pg_install_admin_password_refusal('Sandbox-Only-2026!'), 'a strong one is taken');
}

// The server and the browser ask one rule; the command line posts the same
// form, so the server's check is its check too.
function test_install_secure_settings_admin_password_wiring()
{
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains("pg_install_admin_password_refusal(\$liveform->get_field_value('admin_password'))", $installer, 'the server check');
	pg_assert_contains('!window.pgPasswordStrength.isStrong($("#admin_password").val())', $installer, 'the step check');
	pg_assert_false(strpos($installer, 'pg_password_min_length()') !== false, 'no shorter rule left');

	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/administrator.php');
	pg_assert_contains("pg_password_strength_meter('admin_password', true)", $step, 'the meter reads strong only for what is taken');
}

// System Status as a new installation's values draw it: the four checks cut
// out of get_system_status_checks(), run with the constants init.php makes.
function test_install_secure_settings_system_status_has_none_red()
{
	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/install_first_day.php';
$row = pg_install_secure_settings();
define('PASSWORD_HINT', (int) $row['password_hint']);
define('STRONG_PASSWORD', (int) $row['strong_password']);
define('BLOCK_UNKNOWN_BOTS', (int) $row['block_unknown_bots']);
function waf_mode() { global $row; return empty($row['waf_enabled']) ? 'off' : $row['waf_mode']; }
$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/fn/system_status.php'));
preg_match('/function pg_system_status_cost_share\(.*?\n\}/s', $source, $share);
eval($share[0]);
$start = strpos($source, "    if (defined('PASSWORD_HINT')) {");
$end = strpos($source, 'Unlisted proxy (waf_unlisted_proxy_record())', $start);
$end = strrpos(substr($source, 0, $end), "\n");
$colours = array();
$makeIcon = function ($icon, $colour, $title) use (&$colours) { $colours[$title] = $colour; return ''; };
$output = '';
$score = 0;
$weights = array('password' => 1, 'captcha' => 1, 'strong_password' => 1, 'waf' => 1, 'bot_filter' => 1);
eval(substr($source, $start, $end - $start));
unset($colours['CAPTCHA Protection']);
echo json_encode($colours);
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(
		array(
			'Password Hint' => 'fg-success',
			'Strong Password' => 'fg-success',
			'Web Application Firewall' => 'fg-warning',
			'Unknown Bot Filtering' => 'fg-warning',
		),
		$result,
		'two green, the firewall and its bot filter amber while they only record');
}

// The passwords the sandbox and check tools install with pass the rule.
function test_install_secure_settings_tool_passwords_pass()
{
	$root = dirname(__DIR__);
	$places = array(
		'tools/setup_sandbox.sh' => '/^ADMIN_PASSWORD="([^"]+)"/m',
		'tools/screenshots/sign_in.js' => "/SANDBOX_PASSWORD = '([^']+)'/",
		'tools/check_install.sh' => '/admin_password=([^"]+)"/',
		'tools/check_docker.sh' => '/PG_INSTALL_ADMIN_PASSWORD="([^"]+)"/',
	);

	foreach ($places as $file => $pattern) {
		$found = preg_match($pattern, (string) pg_test_read_source($root . '/' . $file), $match);
		pg_assert_same(1, $found, $file . ' names its administrator\'s password');
		pg_assert_true(($found === 1) && validate_password_strength($match[1]), $file . ' installs with a strong password');
	}
}
