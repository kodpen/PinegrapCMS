<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace drawer of a record's screen is read when it is first opened
 * (workspace_record_drawer.php, assets/js/workspace_record.js): the page
 * carries the button alone, and the read asks every right again, so somebody
 * who lost one since the page was drawn is answered nothing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_record_drawer_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function workspace_record_drawer_test_asks($case)
{
	return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/workspace_record_drawer_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1'));
}

function test_workspace_record_drawer_asks_every_right_again()
{
	pg_assert_same('answered', workspace_record_drawer_test_asks(array('id' => 5)), 'a reader with every right');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('on' => false)), 'the Workspace was switched off');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('ready' => false)), 'the Workspace is not installed');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('member' => false)), 'no longer in the team');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('kinds' => array('page'))), 'the right on contacts was taken away');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('ref' => array('known' => false))), 'the contact is in none of the reader\'s groups now');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('id' => 0)), 'no record');
	pg_assert_same('refused', workspace_record_drawer_test_asks(array('type' => 'user')), 'no kind of record');
	pg_assert_same('answered', workspace_record_drawer_test_asks(array('ref' => array('known' => false, 'gone' => true))), 'a deleted record is not a right lost');
	pg_assert_same('answered', workspace_record_drawer_test_asks(array('type' => 'page', 'ref' => array('known' => false))), 'a page goes by the designer\'s own right');
}

function test_workspace_record_drawer_refuses_before_it_reads()
{
	$source = workspace_record_drawer_test_source('workspace_record_drawer.php');
	$signed = strpos($source, 'pg_session_user_id(');
	$user = strpos($source, '$user = validate_user();');
	$asked = strpos($source, 'ws_record_drawer_viewer($user, $type, $id)');
	$refused = strpos($source, "lang('Access denied.')), 403)");
	$read = strpos($source, 'ws_record_drawer_parts($viewer));');

	pg_assert_true(($signed !== false) && ($signed < $user) && ($user < $asked) && ($asked < $refused) && ($refused < $read), 'signed in, then the rights, then the refusal, then the settings');
	pg_assert_same(1, substr_count($source, 'ws_record_drawer_parts($viewer)'), 'the settings are read in one place');
}

function test_workspace_record_drawer_page_carries_the_button_alone()
{
	$html = ws_record_loader();

	pg_assert_contains('id="ws-record-words"', $html, 'the small script\'s words');
	pg_assert_contains('workspace_record.', $html, 'the small script');
	pg_assert_same(false, strpos($html, 'ws-config'), 'not the drawer\'s settings');
	pg_assert_true(strlen($html) < 1500, 'a small block');
	pg_assert_same('', ws_record_loader(), 'once a page');

	$source = workspace_record_drawer_test_source('includes/workspace/screen.php');

	pg_assert_same(1, substr_count($source, "ws_screen_config(\$viewer, 'record')"), 'the settings of a record\'s drawer are read by its own read alone');
	pg_assert_same(false, strpos($source, "ws_screen_assets(\$viewer, 'record')"), 'no screen prints them');
}

function test_workspace_record_drawer_script_is_told_of_a_failed_start()
{
	$record = workspace_record_drawer_test_source('assets/js/workspace_record.js');
	$workspace = workspace_record_drawer_test_source('assets/js/workspace.js');

	pg_assert_contains('window.PGWsRecordFailed = function (message) {', $record);
	pg_assert_contains("return window.PGWsRecordFailed(error.lost ? '' : error.message).then(boot);", $workspace, 'a start-up without an answer is asked again from the drawer');
	pg_assert_contains("node.id = 'ws-record';", $record, 'the drawer is the one the Workspace script fills');
	pg_assert_contains("offcanvas('ws-record', t('workspace'))", $workspace);
}
