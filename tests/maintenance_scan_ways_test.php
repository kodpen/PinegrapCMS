<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Maintenance scan, the ways out of a line: a Site Settings
 * row opens inside the dialog, a screen of work of its own is named, a link
 * nobody may use is left out; a one-action line shows its list under it and
 * runs in place (visitor records to trim); the dashboard's chips and the
 * greeting lead to the section.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

function maintenance_scan_ways_test_check($key, $state, $href = '', array $detail = array())
{
	return array('key' => $key, 'job' => false, 'state' => $state, 'icon' => 'bi-circle', 'color' => '', 'title' => $key, 'value' => '', 'message' => $key . ' message', 'href' => $href, 'detail' => $detail);
}

function test_maintenance_scan_ways_setting_opens_in_the_dialog()
{
	$way = pg_maintenance_scan_way_out('settings_firewall.php#pgset-proxies', 2);
	pg_assert_same('setting', $way['kind']);
	pg_assert_same('firewall', $way['pane']);
	pg_assert_same('pgset-proxies', $way['section']);
	pg_assert_same(lang('Open the setting'), $way['label']);

	// With the software folder in front, as the checks build it.
	$way = pg_maintenance_scan_way_out('/pinegrap/settings_maintenance.php#pgset-alerts', 2);
	pg_assert_same(array('setting', 'maintenance', 'pgset-alerts'), array($way['kind'], $way['pane'], $way['section']));

	// A row of this very section moves inside the pane.
	$way = pg_maintenance_scan_way_out('settings_maintenance_scan.php#pgset-tools', 2);
	pg_assert_same(array('here', 'pgset-tools'), array($way['kind'], $way['section']));

	// An old anchor arrives where its card lives now.
	$way = pg_maintenance_scan_way_out('settings_maintenance.php#pgset-tools', 2);
	pg_assert_same(array('here', 'pgset-tools'), array($way['kind'], $way['section']));

	$html = pg_maintenance_scan_where_button(array('text' => 'x', 'href' => 'settings_firewall.php#pgset-proxies'), 2);
	pg_assert_contains('data-pg-settings="firewall"', $html);
	pg_assert_contains('data-pg-settings-section="pgset-proxies"', $html);
	pg_assert_contains('type="button"', $html);
	pg_assert_contains('no-submit', $html);
	pg_assert_same(false, strpos($html, 'href='), 'never a page load');

	$html = pg_maintenance_scan_where_button(array('text' => 'x', 'href' => 'settings_maintenance_scan.php#pgset-tools'), 2);
	pg_assert_contains('data-pg-set-goto="pgset-tools"', $html);
}

function test_maintenance_scan_ways_a_setting_check_names_its_row()
{
	$checks = pg_maintenance_scan_from_checks(array(
		maintenance_scan_ways_test_check('Strong Password', 'fail'),
		maintenance_scan_ways_test_check('SSL Status', 'fail'),
	));
	$lines = pg_maintenance_scan_merge($checks, array(), array(), array(), array(), 5000);
	$by = array();

	foreach ($lines as $line) {
		$by[$line['key']] = $line;
	}

	pg_assert_same('settings_security.php#pgset-session', $by['Strong Password']['where']['href'], 'a setting, not the server');
	pg_assert_contains('data-pg-settings="security"', pg_maintenance_scan_problem_row($by['Strong Password'], array()));
	pg_assert_same(lang('Not fixed with one click: open the setting to decide it.'), $by['Strong Password']['where']['text']);
	pg_assert_same('', $by['SSL Status']['where']['href'], 'the certificate is the server\'s');
	pg_assert_same(lang('Not fixed with one click: it is settled on the server.'), $by['SSL Status']['where']['text']);

	foreach (pg_maintenance_scan_setting_rows() as $key => $href) {
		pg_assert_same('none', pg_maintenance_scan_fix_map()['check'][$key]['kind'], $key . ' is settled by a person');
		pg_assert_same('setting', pg_maintenance_scan_way_out($href, 2)['kind'], $href);
	}
}

function test_maintenance_scan_ways_screen_of_its_own_is_named()
{
	$cases = array(
		'software_update.php'                   => 'Open Software Update',
		'/pinegrap/backups.php'                 => 'Open Backups',
		'database_engine.php#visitor-records'   => 'Open Database Engine',
	);

	foreach ($cases as $href => $label) {
		$way = pg_maintenance_scan_way_out($href, 0);
		pg_assert_same('screen', $way['kind'], $href);
		pg_assert_same(lang($label), $way['label'], $href);
		pg_assert_same($href, $way['href']);
	}

	$html = pg_maintenance_scan_where_button(array('text' => 'x', 'href' => 'software_update.php'), 2);
	pg_assert_contains('href="software_update.php"', $html);
	pg_assert_contains(h(lang('Open Software Update')), $html);

	// Another screen keeps the plain word.
	pg_assert_same(lang('Open its screen'), pg_maintenance_scan_way_out('api_settings.php#events', 2)['label']);
}

function test_maintenance_scan_ways_offered_only_to_who_may_use_it()
{
	pg_assert_same('', pg_maintenance_scan_way_out('software_repair.php', 2, false)['kind'], 'Repair Software is an administrator\'s');
	pg_assert_same('', pg_maintenance_scan_way_out('software_repair.php', 0, true)['kind'], 'and refused on a hosted site');
	pg_assert_same('screen', pg_maintenance_scan_way_out('software_repair.php', 0, false)['kind']);

	pg_assert_same('', pg_maintenance_scan_way_out('/pinegrap/backups.php', 2)['kind'], 'the Backup Manager is an administrator\'s');
	pg_assert_same('', pg_maintenance_scan_way_out('backups.php', 1)['kind'], 'not a designer\'s either');
	pg_assert_same('screen', pg_maintenance_scan_way_out('backups.php', 0)['kind']);

	$closed = function ($pane) {
		return $pane !== 'firewall';
	};
	pg_assert_same('', pg_maintenance_scan_way_out('settings_firewall.php#pgset-proxies', 2, false, $closed)['kind'], 'a pane the person may not open');
	pg_assert_same('', pg_maintenance_scan_where_button(array('text' => 'x', 'href' => 'settings_firewall.php#pgset-proxies'), 2, $closed));
	pg_assert_same('', pg_maintenance_scan_way_out('', 2)['kind']);
}

function test_maintenance_scan_ways_list_under_the_line()
{
	$detail = array(
		array('label' => 'Block /data/', 'state' => 'fail', 'when' => 'Missing'),
		array('label' => 'Block /backups/', 'state' => 'fail', 'when' => 'Missing'),
	);
	$checks = pg_maintenance_scan_from_checks(array(maintenance_scan_ways_test_check('Web Server Rules', 'fail', '', $detail)));
	pg_assert_same(2, count($checks[0]['detail']), 'the check keeps its rows for the state row');

	$lines = pg_maintenance_scan_merge($checks, array('Web Server Rules' => true), array(), array(), array(), 5000);
	pg_assert_same(array(array('label' => 'Block /data/', 'when' => 'Missing'), array('label' => 'Block /backups/', 'when' => 'Missing')), $lines[0]['rows']);

	$row = pg_maintenance_scan_problem_row($lines[0], array());
	pg_assert_contains('Block /data/', $row, 'the missing rules are listed under the line');
	pg_assert_contains('Block /backups/', $row);

	// Capped, and only what can be shown.
	$many = array();

	for ($i = 0; $i < 30; $i++) {
		$many[] = array('label' => 'folder' . $i . '/', 'state' => 'fail', 'when' => '0755', 'extra' => array(1));
	}

	$checks = pg_maintenance_scan_from_checks(array(maintenance_scan_ways_test_check('Write Permissions', 'fail', '', $many)));
	pg_assert_same(PG_MAINTENANCE_SCAN_ROWS, count($checks[0]['detail']));
	pg_assert_same(array('label' => 'folder0/', 'when' => '0755'), $checks[0]['detail'][0]);
}

function test_maintenance_scan_ways_visitor_records_trim_in_place()
{
	$map = pg_maintenance_scan_fix_map();
	pg_assert_same('asks', $map['check']['Visitor Records']['kind']);
	pg_assert_same('visitor_cleanup', $map['check']['Visitor Records']['action']);
	pg_assert_same(2, $map['check']['Visitor Records']['role']);
	pg_assert_true(pg_maintenance_scan_fix_sentence('visitor_cleanup') !== '', 'the tick says what it does');

	$check = maintenance_scan_ways_test_check('Visitor Records', 'warn', 'database_engine.php#visitor-records');

	// Records older than the period: trimmed from the box, the count under the line.
	$lines = pg_maintenance_scan_merge(pg_maintenance_scan_from_checks(array($check)), array('visitor_cleanup' => array('rows' => 1200, 'days' => 90)), array(), array(), array(), 5000);
	pg_assert_same('asks', $lines[0]['fix']['kind']);
	pg_assert_same(pg_format_number(1200, 0), $lines[0]['rows'][0]['when'], 'the records to trim under the line');

	// Nothing older than the period: a screen of work, Database Engine.
	$lines = pg_maintenance_scan_merge(pg_maintenance_scan_from_checks(array($check)), array(), array(), array(), array(), 5000);
	pg_assert_same('none', $lines[0]['fix']['kind']);
	pg_assert_contains(h(lang('Open Database Engine')), pg_maintenance_scan_problem_row($lines[0], array()));

	$fix = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
	pg_assert_contains("'visitor_cleanup'", $fix, 'the fix runs the cleanup step');
	pg_assert_contains("'later'", $fix);
}

function test_maintenance_scan_ways_dashboard_leads_to_the_section()
{
	$checks = array(
		maintenance_scan_ways_test_check('Database Health', 'fail'),
		maintenance_scan_ways_test_check('Web Server Rules', 'warn'),
		maintenance_scan_ways_test_check('CA Certificate Bundle', 'ok'),
		maintenance_scan_ways_test_check('Last Backup', 'warn', 'backups.php'),
	);
	$led = pg_dashboard_v2_status_scan_links($checks, 'settings_maintenance_scan.php#pgset-scan');

	pg_assert_same('settings_maintenance_scan.php#pgset-scan', $led[0]['href'], 'a check the scan fixes opens its row');
	pg_assert_same('settings_maintenance_scan.php#pgset-scan', $led[1]['href']);
	pg_assert_same('', $led[2]['href'], 'a healthy one stays as it is');
	pg_assert_same('backups.php', $led[3]['href'], 'a screen of its own keeps its link');
	pg_assert_same($checks, pg_dashboard_v2_status_scan_links($checks, ''), 'nobody who may not open the section gets a link');

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');
	pg_assert_contains("pg_settings_link('maintenance_scan', 'pgset-tools')", $card, 'Tools opens the section\'s Tools row');
	pg_assert_contains("pg_settings_link('maintenance_scan', 'pgset-scan')", $card);

	$new = pg_dashboard_brief_deep_check(0, 'v2', 'settings_maintenance_scan.php#pgset-tools');
	pg_assert_contains(lang('Maintenance scan'), $new['text'], 'the greeting names the section');
}
