<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card "Permission needed" under an assistant's answer
 * (includes/workspace/assistant_permission_card.php,
 * includes/fn/assistant_permission.php, assets/js/pg_assistant_permission.js):
 * which stops raise it, who sees the button, each press that gives nothing
 * and says why, and the one road by which a permission is given.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

// The pure files alone, not pg_assistant_permission_load(): every test file
// is loaded into one process, and the API's query helpers it brings would
// take the place of the stand-ins of catalog_group_writer_test.php.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_permission_needs.php');
pg_api_panel_require('scopes');
pg_api_panel_require('missing_permission');

function assistant_permission_test_facts($more = array())
{
	return array_merge(array('groups' => api_scope_groups(), 'never' => api_missing_never('server'), 'shop_on' => true, 'calendars_on' => true), $more);
}

function assistant_permission_test_app($more = array())
{
	return array_merge(array('id' => 7, 'name' => 'Shop helper', 'status' => 'active', 'owner_user_id' => 3, 'scopes' => array('workspace:read', 'workspace:write')), $more);
}

function assistant_permission_test_kept($more = array())
{
	return array_merge(array('scopes' => array('orders:read'), 'app_id' => 7, 'by' => 'ai', 'state' => 'asked', 'at' => 1766000000), $more);
}

function assistant_permission_test_row($more = array())
{
	return array_merge(array('id' => 12, 'agent' => 'ai', 'channel_id' => 4, 'message_id' => 9, 'note_id' => 0, 'task_id' => 0, 'page_id' => 0,
		'mcp_server_id' => 0, 'assist_job_id' => 0, 'requested_by' => 3, 'status' => 'answered'), $more);
}

function assistant_permission_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The server's own refusals name the permission; nothing else does.
function test_assistant_permission_card_stop_codes()
{
	pg_assert_same(array('orders:read'), ws_ai_permission_codes(array('error' => 'Pinegrap AI\'s application lacks the permission orders:read, so it cannot read this.')));
	pg_assert_same(array('orders:read', 'products:write'), ws_ai_permission_codes(array('error' => 'Pinegrap AI\'s application lacks the permission orders:read and products:write.')));
	pg_assert_same(array('workspace:read'), ws_ai_permission_codes(array('error' => 'Pinegrap AI\'s application lacks the workspace:read permission.')));
	pg_assert_same(array('files:write'), ws_ai_permission_codes(array('error' => 'No.', 'permission' => array('files:write', 5))));
	pg_assert_same(array(), ws_ai_permission_codes(array('text' => 'Pinegrap AI\'s application lacks the permission orders:read.')), 'a page\'s words in a result are no stop');
	pg_assert_same(array(), ws_ai_permission_codes(array('error' => 'The page says: Pinegrap AI\'s application lacks the permission orders:read.')), 'nor words further on in an error');
	pg_assert_same(array(), ws_ai_permission_codes('Pinegrap AI\'s application lacks the permission orders:read.'));
}

// What the person may not do themselves is a sentence, never this card.
function test_assistant_permission_card_person_right()
{
	pg_assert_same(array(), ws_ai_permission_codes(array('error' => 'Pinegrap AI\'s application lacks the permission posts:write.', 'lacks' => 'person')));
	pg_assert_same(array(), ws_ai_permission_codes(array('error' => 'The person may not see orders.')));
	pg_assert_same(array(), ws_ai_permission_wanted(array('orders:read'), assistant_permission_test_app(), assistant_permission_test_facts(), array('workspace:read')), 'the application\'s owner lacks it too');
}

// Every prefix the tools write is one the card reads.
function test_assistant_permission_card_tools_prefix()
{
	$files = array('ai_file_kinds', 'ai_ws_kinds', 'ai_ws_writes', 'ai_reads', 'ai_module_reads', 'ai_store_kinds', 'ai_posts', 'ai_files');

	foreach ($files as $file) {
		$source = assistant_permission_test_source('includes/workspace/' . $file . '.php');
		pg_assert_true(preg_match('/Pinegrap AI\\\\?\'s application lacks the (permission|workspace:read)/', $source) === 1, $file . ' keeps the shared refusal');
	}
}

// Only a request that can be asked again, and never an outside server's.
function test_assistant_permission_card_origin()
{
	pg_assert_same('message', ws_ai_permission_origin(assistant_permission_test_row()));
	pg_assert_same('message', ws_ai_permission_origin(assistant_permission_test_row(array('agent' => 'claude'))));
	pg_assert_same('page', ws_ai_permission_origin(assistant_permission_test_row(array('page_id' => 5))));
	pg_assert_same('task', ws_ai_permission_origin(assistant_permission_test_row(array('task_id' => 1, 'channel_id' => 0, 'message_id' => 0))));
	pg_assert_same('note', ws_ai_permission_origin(assistant_permission_test_row(array('note_id' => 1, 'channel_id' => 0, 'message_id' => 0))));

	foreach (array(array('mcp_server_id' => 2), array('agent' => 'mcp'), array('agent' => 'agent:4'), array('agent' => 'agent:4', 'task_id' => 1), array('mcp_server_id' => 2, 'task_id' => 1), array('assist_job_id' => 1), array('message_id' => 0)) as $other) {
		pg_assert_same('', ws_ai_permission_origin(assistant_permission_test_row($other)), key($other));
	}
}

// Only what Application Access offers for that application, and it lacks.
function test_assistant_permission_card_offered()
{
	$app = assistant_permission_test_app();
	$all = array('orders:read', 'workspace:read', 'nothing:read', 'products:read', 'products:write');

	pg_assert_same(array('orders:read', 'products:write'), ws_ai_permission_wanted($all, $app, assistant_permission_test_facts(), null), 'held and unknown left out, a read inside its write');
	pg_assert_same(array(), ws_ai_permission_wanted(array('orders:read'), $app, assistant_permission_test_facts(array('shop_on' => false)), null), 'a module switched off');

	foreach (api_missing_never('server') as $never) {
		pg_assert_true(!pg_assistant_permission_offered($never, assistant_permission_test_facts()), $never . ' is never given');
	}
}

function test_assistant_permission_card_merge()
{
	$kept = ws_ai_permission_merge(null, array('orders:read'), 7, 'ai', 100);
	pg_assert_same(array('scopes' => array('orders:read'), 'app_id' => 7, 'by' => 'ai', 'state' => 'asked', 'at' => 100), $kept);
	pg_assert_same(array('orders:read', 'products:write'), ws_ai_permission_merge($kept, array('products:write'), 7, 'ai', 101)['scopes'], 'one card a request');
	pg_assert_same(array('products:write'), ws_ai_permission_merge($kept, array('products:write'), 8, 'ai', 101)['scopes'], 'another application\'s stop starts anew');

	$given = array_merge($kept, array('state' => 'given'));
	pg_assert_same($given, ws_ai_permission_merge($given, array('products:write'), 7, 'ai', 102), 'a given card is not opened again');
}

// Who sees the button, who reads who can give it.
function test_assistant_permission_card_drawn()
{
	$groups = api_scope_groups();
	$ask = ws_ai_permission_card(12, assistant_permission_test_kept(), assistant_permission_test_app(), $groups, true);

	pg_assert_same('permission:12', $ask['id']);
	pg_assert_same('ask', $ask['state']);
	pg_assert_same('Shop helper', $ask['app']);
	pg_assert_same('', $ask['line']);
	pg_assert_contains('Orders', $ask['permission'], 'by its Application Access label');
	pg_assert_true(strpos(json_encode($ask), 'orders:read') === false, 'never by its code');
	pg_assert_contains('wanted to read', $ask['want']);
	pg_assert_contains('wanted to change', ws_ai_permission_want(array('orders:read', 'products:write'), $groups));

	$admin = ws_ai_permission_card(12, assistant_permission_test_kept(), assistant_permission_test_app(), $groups, false);
	pg_assert_same('admin', $admin['state']);
	pg_assert_same(lang('An administrator gives this permission in Application Access.'), $admin['line']);
	pg_assert_same(null, ws_ai_permission_card(12, null, assistant_permission_test_app(), $groups, true));
}

function test_assistant_permission_card_who_may()
{
	pg_assert_true(pg_assistant_permission_may_give(0, 0, array('orders:read'), array('orders:read')));
	pg_assert_true(!pg_assistant_permission_may_give(3, null, array('orders:read'), array('orders:read')), 'a user opens no Application Access');
	pg_assert_true(!pg_assistant_permission_may_give(2, 0, array('orders:read'), array('orders:read')), 'an owner who outranks the person');
	pg_assert_true(!pg_assistant_permission_may_give(1, 1, array('orders:read', 'users:write'), array('orders:read')), 'a permission the person lacks');
	pg_assert_true(!pg_assistant_permission_may_give(0, 0, array(), array('orders:read')), 'nothing named');
}

// Pressed twice: the second press reads what the first one gave.
function test_assistant_permission_press_twice()
{
	$row = assistant_permission_test_row();
	$app = assistant_permission_test_app(array('scopes' => array('orders:read')));

	pg_assert_same('The permission was given and the request was asked again.', ws_ai_permission_press_refusal($row, assistant_permission_test_kept(array('state' => 'given', 'again' => 13)), $app, ''));
	pg_assert_same('The permission was given. Write the request again.', ws_ai_permission_press_refusal($row, assistant_permission_test_kept(array('state' => 'given', 'again' => 0)), $app, ''));
}

// An old card: the talk began anew, the line is gone, the run goes on, the
// card is no more, the assistant has another application.
function test_assistant_permission_press_old_card()
{
	$row = assistant_permission_test_row();
	$app = assistant_permission_test_app();
	$kept = assistant_permission_test_kept();

	pg_assert_same('', ws_ai_permission_press_refusal($row, $kept, $app, ''), 'a fresh card goes on to the giver');
	pg_assert_same('This message is gone.', ws_ai_permission_press_refusal($row, $kept, $app, 'This message is gone.'));
	pg_assert_same('The assistant is still working on this request.', ws_ai_permission_press_refusal(assistant_permission_test_row(array('status' => 'running')), $kept, $app, ''));
	pg_assert_same('The card could not be found.', ws_ai_permission_press_refusal($row, null, $app, ''));
	pg_assert_same('Another application is chosen for this assistant now.', ws_ai_permission_press_refusal($row, $kept, assistant_permission_test_app(array('id' => 8)), ''));
	pg_assert_same('Another application is chosen for this assistant now.', ws_ai_permission_press_refusal($row, $kept, null, ''));
}

function test_assistant_permission_press_given_elsewhere()
{
	pg_assert_same('The application has this permission now. Write the request again.',
		ws_ai_permission_press_refusal(assistant_permission_test_row(), assistant_permission_test_kept(), assistant_permission_test_app(array('scopes' => array('orders:read', 'orders:write'))), ''));
}

function test_assistant_permission_press_switched_off()
{
	foreach (array('disabled', 'revoked') as $status) {
		pg_assert_same('This application is switched off in Application Access.',
			ws_ai_permission_press_refusal(assistant_permission_test_row(), assistant_permission_test_kept(), assistant_permission_test_app(array('status' => $status)), ''));
	}
}

// A card's id names a request and nothing else.
function test_assistant_permission_card_id()
{
	pg_assert_same(12, ws_ai_permission_of('permission:12'));

	foreach (array('permission:0', 'permission:12 ', 'permission:1;2', 'feedback:12', '12', 12, null, array('permission:12')) as $other) {
		pg_assert_same(0, ws_ai_permission_of($other));
	}
}

// A request asked in no channel is its asker's alone.
function test_assistant_permission_card_visible()
{
	$row = assistant_permission_test_row(array('channel_id' => 0, 'page_id' => 5));

	pg_assert_true(ws_ai_permission_visible(array('id' => 3, 'role' => 3), $row, null));
	pg_assert_true(!ws_ai_permission_visible(array('id' => 1, 'role' => 0), $row, null));
	pg_assert_true(!ws_ai_permission_visible(array('id' => 3, 'role' => 0), assistant_permission_test_row(), null), 'a channel that is gone');
}

// Only the confirmed press reaches the giver: the token first, the card
// seen, everything read again under the lock.
function test_assistant_permission_one_road()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if ((substr($file->getFilename(), -4) === '.php') && preg_match('/(?<!function )\b(pg_assistant_permission_give|ws_ai_permission_give)\(\$/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $file->getFilename();
		}
	}

	sort($found);
	pg_assert_same(array('assistant.php', 'assistant_permission_card.php', 'designer_ai_permission.php', 'site_keeper_lacking.php'), $found);

	$door = pg_test_function_source('ws_ai_permission_give');
	pg_assert_true(strpos($door, 'ws_ai_permission_visible(') < strpos($door, 'GET_LOCK'), 'the card seen first');
	pg_assert_true(strpos($door, 'GET_LOCK') < strpos($door, 'ws_talk_work_file('), 'the file read under the lock');
	pg_assert_true(strpos($door, 'ws_ai_permission_press_refusal(') < strpos($door, 'pg_assistant_permission_give('));

	$giver = pg_test_function_source('pg_assistant_permission_give');
	pg_assert_true(strpos($giver, 'pg_assistant_permission_offered(') < strpos($giver, 'UPDATE api_apps'));
	pg_assert_true(strpos($giver, 'pg_assistant_permission_can(') < strpos($giver, 'UPDATE api_apps'), 'the right read again at the click');
	pg_assert_contains('log_activity(', $giver);

	$panel = assistant_permission_test_source('includes/panel/assistant.php');
	$panel = substr($panel, strpos($panel, 'function pg_panel_assistant_permission_give('));
	pg_assert_true(strpos($panel, 'validate_token()') < strpos($panel, 'ws_ai_permission_give('));
	pg_assert_true(strpos($panel, 'validate_token()') < strpos($panel, 'ws_keeper_lacking_give('));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lacking.php');
	$keeper = pg_test_function_source('ws_keeper_lacking_give');
	pg_assert_true(strpos($keeper, 'ws_site_keeper_may($viewer)') < strpos($keeper, 'pg_assistant_permission_give('));
	pg_assert_contains('ws_keeper_ready_scopes($duty), $app)', $keeper, 'the permissions are the duty\'s, not the request\'s');
}

// Each window draws the one card.
function test_assistant_permission_card_windows()
{
	foreach (array('assets/js/pg_assistant_cards.js', 'assets/js/workspace.js', 'assets/js/designer_ai.js') as $file) {
		pg_assert_contains('window.pgAssistantPermission.card(', assistant_permission_test_source($file), $file);
	}

	pg_assert_contains('assets/js/pg_assistant_permission.js', assistant_permission_test_source('includes/asset_lists/js/pg_assistant.txt'));
	pg_assert_contains('assets/js/pg_assistant_permission.js', assistant_permission_test_source('includes/designer_parts/ai.php'));
	pg_assert_contains('ws_ai_permission_tool_run($row, ', assistant_permission_test_source('includes/workspace/ai.php'), 'the one place every tool call passes');
	pg_assert_contains('api_fail_scope_card($needed)', assistant_permission_test_source('includes/api/response.php'), 'Claude\'s refusal');
}
