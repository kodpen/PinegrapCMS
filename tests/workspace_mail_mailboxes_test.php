<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mailboxes a caller may send from, as the API and its tool
 * list them (includes/workspace/mail_send.php, api_mail_drafts.php), and for
 * the three refusals of a mailbox that cannot be sent from. The reads need a
 * database and are checked in their source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_mail_mailboxes_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

function test_ws_mail_box_refused_tells_three_cases_apart()
{
	pg_assert_same('site_none', ws_mail_box_refused(0, 0), 'the site has no mailbox');
	pg_assert_same('own_none', ws_mail_box_refused(3, 0), 'mailboxes, none this person may send from');
	pg_assert_same('not_own', ws_mail_box_refused(3, 2), 'another mailbox would do');
}

function test_ws_mail_box_refused_text_sends_nobody_where_they_may_not_go()
{
	$place = 'Site Settings › E-mail › Mailboxes';
	$all = array();

	foreach (array('site_none', 'own_none', 'not_own') as $case) {
		$all[] = ws_mail_box_refused_text($case, false);
		pg_assert_false(strpos(ws_mail_box_refused_text($case, false), $place), $case . ': no path for who cannot open it');
		pg_assert_false(strpos(ws_mail_box_refused_text($case, true), '/workspace/'), $case . ': the panel names no address of the API');
	}

	pg_assert_same(3, count(array_unique($all)), 'three sentences');
	pg_assert_contains($place, ws_mail_box_refused_text('site_none', true), 'where a mailbox is added, for who may add one');
}

function test_ws_mail_box_refusals_are_what_is_answered()
{
	pg_assert_contains('ws_mail_box_refused_for(', ws_mail_mailboxes_test_source('ws_mail_send_check'), 'the New e-mail form');
	pg_assert_same('The reason.', ws_mail_send_error_text('no_box', 'The reason.'));
	pg_assert_same(lang('You cannot send from this mailbox.'), ws_mail_send_error_text('no_box'), 'a guest');

	foreach (array('ws_api_mail_drafts_create', 'ws_api_mail_send_checked') as $handler) {
		pg_assert_contains('ws_api_mail_box_refused_text(', ws_mail_mailboxes_test_source($handler), $handler);
	}

	$text = ws_mail_mailboxes_test_source('ws_api_mail_box_refused_text');
	pg_assert_contains('GET /workspace/mail/mailboxes', $text, 'an application is told where the list is');
	pg_assert_contains(pg_mcp_tool_name('workspace.mail_mailboxes.list'), $text, 'and the tool\'s name');
}

// One question for the draft, the list and the form: ws_mail_send_boxes().
function test_ws_mail_send_boxes_within_is_the_drafts_own_question()
{
	pg_assert_contains('ws_mail_send_boxes($viewer)', ws_mail_mailboxes_test_source('ws_mail_send_boxes_within'));
	pg_assert_contains('ws_mail_send_boxes_within($viewer, $reached)', ws_mail_mailboxes_test_source('ws_mail_draft_create_check'));
	pg_assert_contains('ws_mail_send_boxes_within(', ws_mail_mailboxes_test_source('ws_api_mail_mailboxes_list'));
	pg_assert_contains('ws_api_mail_draft_reach()', ws_mail_mailboxes_test_source('ws_api_mail_mailboxes_list'), 'an application stays inside its channels');
	pg_assert_same(array(), ws_mail_send_boxes_within(array('id' => 4, 'member' => false)), 'a guest has none');
}

function test_ws_mail_send_boxes_reached()
{
	$entries = array(
		array('box' => array('id' => 1), 'channels' => array(array('id' => 10))),
		array('box' => array('id' => 2), 'channels' => array(array('id' => 20), array('id' => 10))),
		array('box' => array('id' => 3), 'channels' => array(array('id' => 20))),
	);
	$left = ws_mail_send_boxes_reached($entries, function ($channel) {
		return $channel['id'] === 10;
	});

	pg_assert_same(array(1, 2), array_map(function ($entry) {
		return $entry['box']['id'];
	}, $left), 'a mailbox none of whose channels is reached is left out');
}

function test_ws_api_mail_mailboxes_route()
{
	$route = null;

	foreach (ws_api_routes() as $row) {
		if ($row['id'] === 'workspace.mail_mailboxes.list') {
			$route = $row;
		}
	}

	pg_assert_true(is_array($route));
	pg_assert_same(array('GET', '/workspace/mail/mailboxes', 'workspace:read'), array($route['method'], $route['path'], $route['scope']));
	pg_assert_true(pg_mcp_route_is_offered($route), 'a tool');
	pg_assert_same(array('list' => 'WorkspaceMailbox'), $route['returns']);

	$box = ws_api_mail_mailbox_present(array('id' => '7', 'name' => 'Support', 'address' => 'support@example.com', 'settings' => '{"smtp_host":"x"}', 'channel_id' => '3', 'enabled' => '1'));

	pg_assert_same(array('id' => 7, 'name' => 'Support', 'address' => 'support@example.com'), $box, 'the number, the name and the address, nothing else');
	pg_assert_same(array_keys(ws_api_mail_mailbox_schema()), array_keys($box));
}

function test_ws_api_mail_mailboxes_list_is_named_where_a_box_is_asked()
{
	$asks = array('workspace.mail_drafts.create' => 'box_id', 'workspace.mail_messages.send' => 'box_id');

	foreach (ws_api_routes() as $route) {
		foreach (isset($asks[$route['id']]) ? $route['params'] : array() as $param) {
			if ($param['name'] === 'box_id') {
				pg_assert_contains('GET /workspace/mail/mailboxes', $param['description'], $route['id']);
				unset($asks[$route['id']]);
			}
		}
	}

	pg_assert_same(array(), $asks);
	pg_assert_contains('workspace_mail_mailboxes_list', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/mcp/skills/workspace-mail/SKILL.md'), 'the skill names the tool');
}
