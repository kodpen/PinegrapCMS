<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Clean Up in place (includes/fn/clean_up_tool.php): the answer of api.php
 * clean_up_list for an empty list and a list, the list's markup (a name that
 * holds markup printed as text, the scroll box, the count, the danger button
 * that asks first), the answer of a delete with a path that stays, the
 * door's button, the Tools line and the Problems line that open it, the
 * actions' gate and clean_up.php as a redirect.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

function test_clean_up_list_answer_empty()
{
	$answer = pg_clean_up_list_answer(array('items' => array(), 'records' => null));

	pg_assert_same('success', $answer['status'], 'answered');
	pg_assert_same(0, $answer['count'], 'nothing');
	pg_assert_true($answer['empty'], 'empty');
	pg_assert_contains('Nothing to clean up.', $answer['html'], 'says so');
	pg_assert_false(strpos($answer['html'], 'data-pg-clean-up-run') !== false, 'no delete button');

	// Zero expired payment records with e-commerce on is still nothing.
	pg_assert_true(pg_clean_up_list_answer(array('items' => array(), 'records' => 0))['empty'], 'no record');
}

function test_clean_up_list_answer_a_list()
{
	$answer = pg_clean_up_list_answer(array(
		'items' => array(
			array('path' => 'assets/lib/image_editor', 'folder' => true, 'orphan' => false),
			array('path' => 'changelog.php', 'folder' => false, 'orphan' => false),
			array('path' => 'data/files/<img src=x onerror=alert(1)>.jpg', 'folder' => false, 'orphan' => true),
		),
		'records' => 2,
	));

	pg_assert_same(1, $answer['folders'], 'one folder');
	pg_assert_same(2, $answer['files'], 'two files');
	pg_assert_same(2, $answer['records'], 'two records');
	pg_assert_same(4, $answer['count'], 'the records are one item');
	pg_assert_false($answer['empty'], 'not empty');

	$html = $answer['html'];
	pg_assert_false(strpos($html, '<img') !== false, 'a name with markup is no tag');
	pg_assert_contains('&lt;img src=x onerror=alert(1)&gt;.jpg', $html, 'it is text');
	pg_assert_contains('To be deleted', $html, 'the heading');
	pg_assert_contains('pg-clean-up-box', $html, 'a long list scrolls in its box');
	pg_assert_contains('2 files, 1 folder, 2 expired payment records · cannot be undone', $html, 'the counts');
	pg_assert_contains('Delete 4 items', $html, 'the button names the count');
	pg_assert_contains('pg-button-danger', $html, 'the danger button');
	pg_assert_contains('data-confirm-content="Permanently delete everything listed (4)? This cannot be undone."', $html, 'it asks first');
	pg_assert_contains('type="button"', $html, 'never submits the settings form');
	pg_assert_same(4, substr_count($html, '<li '), 'one row an item');
}

function test_clean_up_run_answer()
{
	$all = pg_clean_up_run_answer(array('folders' => 1, 'files' => 2, 'deleted' => array('a', 'b', 'c'), 'failed' => array()));
	pg_assert_true($all['ok'], 'all gone');
	pg_assert_same('1 folder and 2 files that deleted.', $all['message'], 'the counts');
	pg_assert_same('', $all['warning'], 'no warning');

	// A path that stays is named, not counted.
	$stays = pg_clean_up_run_answer(array('folders' => 0, 'files' => 1, 'deleted' => array('a'), 'failed' => array('data/temp/<b>held</b>')));
	pg_assert_false($stays['ok'], 'one stays');
	pg_assert_same('1 file that deleted.', $stays['message'], 'only what went');
	pg_assert_contains('data/temp/<b>held</b>', $stays['warning'], 'named in the warning (the client prints it as text)');

	$none = pg_clean_up_run_answer(array('folders' => 0, 'files' => 0, 'deleted' => array(), 'failed' => array()));
	pg_assert_true($none['ok'], 'nothing to do');
	pg_assert_same('Nothing to clean up.', $none['message'], 'an emptied list');
}

function test_clean_up_open_button()
{
	$button = pg_clean_up_open_button('pgset_clean_up_box');

	pg_assert_contains('data-pg-clean-up-open="pgset_clean_up_box"', $button, 'names its box');
	pg_assert_contains('Show the list', $button, 'opens');
	pg_assert_contains('data-pg-close-label="Hide the list"', $button, 'folds');
	pg_assert_contains('data-pg-reading="Reading the files"', $button, 'while it loads');
	pg_assert_contains('data-pg-try-again="Try again"', $button, 'after a failed read');
	pg_assert_contains('no-submit', $button, 'never submits');
	pg_assert_contains('id="pgset_clean_up_box"', pg_clean_up_box_html('pgset_clean_up_box'), 'the box');
}

function clean_up_in_place_test_facts()
{
	return array(
		'checks'         => array(),
		'server_rules'   => array('todo' => 0, 'valid' => true),
		'ca_bundle'      => array('exists' => true, 'stamp' => 0, 'count' => 0, 'source' => '', 'mode' => 'none', 'reason' => '', 'configured' => ''),
		'ca_bundle_date' => '',
		'storage'        => array(),
		'image_formats'  => array(),
		'software_dir'   => 'pinegrap',
		'clean_up_href'  => '/pinegrap/settings_maintenance_scan.php#pgset-tools',
	);
}

function test_clean_up_tools_line_opens_in_place()
{
	$line = null;

	foreach (pg_maintenance_tools_list(clean_up_in_place_test_facts(), 2) as $one) {
		$line = ($one['key'] === 'clean_up') ? $one : $line;
	}

	pg_assert_same('list', $line['action']['kind'], 'a manager opens the list');

	$html = pg_maintenance_tools_row_html(array($line));
	pg_assert_contains('data-pg-clean-up-open="pgset_clean_up_box"', $html, 'the button of the line');
	pg_assert_contains('id="pgset_clean_up_box"', $html, 'the box under the line');
	pg_assert_false(strpos($html, 'clean_up.php') !== false, 'no link to a screen');

	foreach (pg_maintenance_tools_list(clean_up_in_place_test_facts(), 3) as $one) {
		if ($one['key'] === 'clean_up') {
			pg_assert_same(null, $one['action'], 'below a manager: the line with no button');
		}
	}

	// The old dashboard's widget links to the row.
	pg_assert_contains('settings_maintenance_scan.php#pgset-tools', pg_maintenance_tools_widget_html(array($line)), 'the widget goes to the row');
}

function test_clean_up_problems_line_has_its_box_and_door()
{
	$line = pg_maintenance_scan_line('tool', 'clean_up', '', 'warning', 'Clean Up: 2 retired items', pg_maintenance_scan_fix_map()['tool']['clean_up'], array(
		'found_at' => 1000,
		'count'    => 2,
		'items'    => array('changelog.php', 'widget_api.php'),
	));
	$lines = pg_maintenance_scan_for_role(array($line), 2);
	$html = pg_maintenance_scan_problems_html($lines, array());

	pg_assert_contains('data-pg-mscan-tick="tool:clean_up" data-pg-mscan-kind="asks">', $html, 'asks: the box comes unticked');
	pg_assert_contains('data-pg-clean-up-open="pg_mscan_clean_up_box"', $html, 'the same list opens under the line');
	pg_assert_contains('id="pg_mscan_clean_up_box"', $html, 'its box');

	$plan = pg_maintenance_scan_fix_plan(array('tool:clean_up'), array($line), 2, '');
	pg_assert_same(array('tool:clean_up'), $plan['run'], 'Fix the selected runs the delete');
	pg_assert_true($plan['asks'], 'it asks first');
	pg_assert_true(count(pg_maintenance_scan_fix_effects($line)) >= 2, 'the confirm names what is deleted');

	pg_assert_same(array('tool:clean_up' => 'role'), pg_maintenance_scan_fix_plan(array('tool:clean_up'), array($line), 3, '')['refused'], 'not below a manager');
}

function test_clean_up_actions_and_redirect()
{
	$actions = pg_panel_actions();

	foreach (array('clean_up_list', 'clean_up_run') as $name) {
		pg_assert_true(isset($actions[$name]), $name . ' is a row');
		pg_assert_true(!empty($actions[$name]['token']), $name . ' wants the token');
		pg_assert_true(!empty($actions[$name]['any_role']), $name . ': its handler checks the role');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/security.php');
	pg_assert_contains("function pg_panel_clean_up_run(", $source, 'the delete handler');
	pg_assert_contains("pg_panel_security_scan_user()", $source, 'manager and above');

	$redirect = (string) file_get_contents(PG_FUNCTIONS_DIR . '/clean_up.php');
	pg_assert_contains("pg_settings_link('maintenance_scan', 'pgset-tools')", $redirect, 'sends to the Tools row');
	pg_assert_false(strpos($redirect, 'pg_clean_up_delete') !== false, 'deletes nothing itself');
	pg_assert_false(strpos($redirect, 'liveform') !== false, 'no notice of the old screen');
}
