<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Development mode (includes/fn/development_mode.php): config.php's
 * ENVIRONMENT and the Site Settings switch, each alone and together; the
 * places that read the mode ask the one reader; the Security Scan and the
 * file integrity check raise no alert while it is on, every other alert
 * stays; the Updates and maintenance row and the scan's quiet line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_open.php');

function development_mode_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The constant alone, the setting alone, both, and neither.
function test_development_mode_reader_sources()
{
	pg_assert_false(pg_development_mode_from(false, ''), 'neither');
	pg_assert_true(pg_development_mode_from(true, ''), 'config.php alone');
	pg_assert_true(pg_development_mode_from(false, '1'), 'the setting alone');
	pg_assert_true(pg_development_mode_from(true, '1'), 'both');
	pg_assert_false(pg_development_mode_from(false, '0'), 'a stored 0 is off');
	pg_assert_false(pg_development_mode_from(false, 'yes'), 'only 1 is on');
}

// Without a database connection the setting reads as off, quietly: the
// router's error page asks while the database may be gone.
function test_development_mode_setting_without_a_connection()
{
	if (class_exists('db') && !empty(db::$con)) {
		return;
	}

	pg_assert_same('', pg_development_mode_setting(true), 'forgotten');
	pg_assert_same('', pg_development_mode_setting(), 'nothing to read');
	pg_assert_same(pg_development_mode_config(), pg_development_mode(), 'the constant decides alone');
}

// Every place that read ENVIRONMENT asks the reader, but the installer.
function test_development_mode_every_reader_asks_it()
{
	$files = array(
		'init.php',
		'router.php',
		'get_page_content.php',
		'includes/fn/output.php',
		'includes/fn/system_status.php',
		'includes/fn/ops_alerts.php',
		'includes/templates/si.php',
	);

	foreach ($files as $file) {
		$source = development_mode_test_source($file);
		pg_assert_contains('pg_development_mode()', $source, $file . ' asks the reader');
		pg_assert_same(0, preg_match("/ENVIRONMENT\\s*={2,3}\\s*'development'/", $source), $file . ' no longer reads the constant itself');
	}

	$init = development_mode_test_source('init.php');
	pg_assert_true(strpos($init, 'db_connect();') < strpos($init, "define('ENVIRONMENT_SUFFIX'"), 'init.php: the suffix after the connection');
}

// The alert pass: integrity, security_finding and maintenance_scan are quiet
// while the mode is on, every alert speaks while it is off, and every other alert stays on.
function test_development_mode_alert_pass()
{
	pg_assert_true(pg_ops_alert_silenced('security_finding', true), 'the scan, mode on');
	pg_assert_true(pg_ops_alert_silenced('integrity', true), 'the integrity check, mode on');
	pg_assert_false(pg_ops_alert_silenced('security_finding', false), 'the scan, mode off');
	pg_assert_false(pg_ops_alert_silenced('integrity', false), 'the integrity check, mode off');
	pg_assert_true(pg_ops_alert_silenced('maintenance_scan', true), 'the maintenance scan, mode on');
	pg_assert_false(pg_ops_alert_silenced('maintenance_scan', false), 'the maintenance scan, mode off');

	foreach (array_keys(pg_ops_alert_codes()) as $code) {
		if (!in_array($code, array('integrity', 'security_finding', 'maintenance_scan'), true)) {
			pg_assert_false(pg_ops_alert_silenced($code, true), $code . ' stays in development mode');
		}
	}

	$source = development_mode_test_source('includes/fn/ops_alerts.php');

	foreach (array('pg_ops_alerts_check_security' => 'security_finding', 'pg_ops_alerts_check_integrity' => 'integrity') as $check => $code) {
		$start = strpos($source, 'function ' . $check . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
		pg_assert_contains("pg_ops_alert_silenced('" . $code . "', pg_development_mode())", $body, $check . ' asks before it checks');
	}
}

// Without the mode the check of the scan raises its alert as before: with no
// table in the test run it finds nothing and says so.
function test_development_mode_security_check_without_the_mode()
{
	if (pg_development_mode()) {
		return;
	}

	pg_assert_same('', pg_ops_alerts_check_security(time()), 'nothing to check without the table');
}

// The row closed: Off, On with the amber pill, On set in config.php.
function test_development_mode_fold_row()
{
	$off = pg_maintenance_fold_development(false, false);
	pg_assert_same('Off', $off['line'], 'off');
	pg_assert_same(null, $off['pill'], 'no pill when off');

	$on = pg_maintenance_fold_development(true, false);
	pg_assert_same('On', $on['line'], 'on');
	pg_assert_same(array('On', 'pg-tone-amber'), $on['pill'], 'an amber pill');

	$config = pg_maintenance_fold_development(false, true);
	pg_assert_same('On, set in config.php', $config['line'], 'set in config.php');
	pg_assert_same(array('On', 'pg-tone-amber'), $config['pill'], 'an amber pill there too');

	pg_assert_same('On, set in config.php', pg_maintenance_fold_development(true, true)['line'], 'config.php wins the line');

	$order = pg_maintenance_fold_order();
	pg_assert_same(array_search('maintenance', $order, true) + 1, array_search('development', $order, true), 'after Maintenance mode');
}

// The row opened: one pg-switch and the quiet lines; disabled and on when
// config.php sets it, with the line that says where.
function test_development_mode_switch_row()
{
	$off = pg_maintenance_settings_development(false, false);
	pg_assert_contains('class="pg-switch"', $off, 'a pg-switch');
	pg_assert_contains('name="development_mode"', $off, 'its name');
	pg_assert_contains('name="development_mode_card"', $off, 'the card\'s mark for the save');
	pg_assert_same(false, strpos($off, 'checked'), 'off');
	pg_assert_same(false, strpos($off, 'disabled'), 'free');
	pg_assert_same(6, substr_count($off, 'pg-field-help'), 'a lead, four quiet lines and the neighbouring switch');
	pg_assert_contains('No security alert is sent.', $off, 'says what it silences');

	// Read under a switch that is off, the lines must not state that the
	// integrity check is off now: a lead says they hold while it is on.
	$lead = strpos($off, 'While it is on:');
	pg_assert_true($lead !== false, 'a lead line');
	pg_assert_true($lead < strpos($off, 'The file integrity check is off.'), 'before what it changes');

	$on = pg_maintenance_settings_development(true, false);
	pg_assert_contains('checked="checked"', $on, 'on');

	$config = pg_maintenance_settings_development(false, true);
	pg_assert_contains('checked="checked"', $config, 'on from config.php');
	pg_assert_contains('disabled="disabled"', $config, 'disabled');
	pg_assert_contains('Set in config.php (ENVIRONMENT). Change it there.', $config, 'says where');

	$save = development_mode_test_source('includes/settings/maintenance.save.php');
	pg_assert_contains("if (post_value('development_mode_card') && !pg_development_mode_config()) {", $save, 'saved only when drawn and not set in config.php');
	pg_assert_contains("pg_development_mode_save((bool) post_value('development_mode'));", $save, 'through the one writer');

	$writer = development_mode_test_source('includes/fn/development_mode.php');
	pg_assert_contains('pg_audit(', $writer, 'a change is audited');
}

// The scan's findings keep showing; a quiet line says no alert goes out.
function test_development_mode_scan_quiet_line()
{
	pg_assert_same('Development mode is on: no alert is sent for these findings.', pg_security_development_line());

	pg_assert_same(false, strpos(pg_security_section_list(array(), true), pg_security_development_line()), 'no line over no findings');

	$card = development_mode_test_source('includes/dashboard/v2/cards/firewall.php');
	pg_assert_contains("'quiet'   => (!empty(\$pills) && pg_development_mode()) ? pg_security_development_line() : '',", $card, 'the dashboard card carries the line');
	pg_assert_contains('data.quiet', development_mode_test_source('assets/js/pg_dash_cards_security.js'), 'and draws it');
}

// A change of the switch has its own Site Log line, as Maintenance mode has:
// the line the screen writes names only the category, so turning off the
// integrity check and the security alerts was not told apart from any save.
function test_development_mode_change_has_its_site_log_line()
{
	pg_assert_same('Development mode was switched on.', pg_development_mode_log_line(true), 'on');
	pg_assert_same('Development mode was switched off.', pg_development_mode_log_line(false), 'off');

	$save = development_mode_test_source('includes/settings/maintenance.save.php');
	$start = strpos($save, "if (post_value('development_mode_card')");
	$block = substr($save, $start, strpos($save, "\n    }\n", $start) - $start);
	pg_assert_contains('log_activity(pg_development_mode_log_line(', $block, 'the save writes the line on a change');
}
