<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for more of mail in the external API (includes/workspace/api_mail.php):
 * a mail sent later with its time, read and cancelled; a sender blocked and
 * the block list read; the person's own signature read and set (their own
 * team devices session only, no MCP tool). Each write meets the panel's
 * check before its rehearsal stops and writes through the panel's own
 * function. Nothing here reads the database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function workspace_api_mail_more_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function workspace_api_mail_more_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

function workspace_api_mail_more_params($route)
{
	$params = array();

	foreach ($route['params'] as $param) {
		$params[$param['name']] = $param;
	}

	return $params;
}

// Cancel, the blocks and the signature read are tools; setting the
// signature is the person's own words, so it is none.
function test_ws_api_mail_more_routes()
{
	$expected = array(
		'workspace.mail_items.cancel_send' => array('POST', '/workspace/mail/items/{id}/cancel-send', 'workspace:write', 'WorkspaceMail', true),
		'workspace.mail_blocks.list'       => array('GET', '/workspace/mail/blocks', 'workspace:read', array('list' => 'WorkspaceMailBlock'), true),
		'workspace.mail_blocks.create'     => array('POST', '/workspace/mail/items/{id}/block', 'workspace:write', 'WorkspaceMailBlock', true),
		'workspace.mail_signature.get'     => array('GET', '/workspace/mail/signature', 'workspace:read', 'WorkspaceMailSignature', true),
		'workspace.mail_signature.set'     => array('POST', '/workspace/mail/signature', 'workspace:write', 'WorkspaceMailSignature', false),
	);

	foreach ($expected as $id => $shape) {
		$route = workspace_api_mail_more_route($id);

		pg_assert_true(is_array($route), $id . ' declared');
		pg_assert_same(array($shape[0], $shape[1], $shape[2], $shape[3]), array($route['method'], $route['path'], $route['scope'], $route['returns']), $id);
		pg_assert_true(function_exists($route['handler']), $id . ' has its handler');
		pg_assert_same($shape[4], pg_mcp_route_is_offered($route), $id . ($shape[4] ? ' is a tool' : ' is no tool'));
		pg_assert_same($route['method'] === 'POST', !empty($route['dry_run']), $id . ': a write rehearses');
	}

	pg_assert_same(array(201, 200), workspace_api_mail_more_route('workspace.mail_blocks.create')['status'] ?? null);

	$block = workspace_api_mail_more_params(workspace_api_mail_more_route('workspace.mail_blocks.create'));
	pg_assert_same(array('address', 'domain'), $block['kind']['values'], 'the address or everyone at its domain');
	pg_assert_same(array('box', 'all'), $block['scope']['values'], 'this mailbox or every one');

	$signature = workspace_api_mail_more_params(workspace_api_mail_more_route('workspace.mail_signature.set'));
	pg_assert_same(WS_MAIL_SIGNATURE_MAX, $signature['signature']['max_length'], 'the drawer\'s limit');

	foreach (array('workspace.mail_conversations.reply', 'workspace.mail_messages.send') as $id) {
		$params = workspace_api_mail_more_params(workspace_api_mail_more_route($id));
		pg_assert_same('datetime', $params['send_at']['type'] ?? null, $id . ' takes a time to send at');
	}

	$objects = ws_openapi_objects();
	pg_assert_same('ws_api_mail_block_schema', $objects['WorkspaceMailBlock'] ?? null);
	pg_assert_same('ws_api_mail_signature_schema', $objects['WorkspaceMailSignature'] ?? null);
	pg_assert_same('datetime?', ws_api_mail_schema()['send_at'] ?? null, 'a mail carries its time');
}

// The time as the API takes it: the moment itself, seconds dropped, with
// the form's limits; left out, at once.
function test_ws_api_mail_send_at()
{
	$now = 1767225600;

	pg_assert_same(array('ok' => true, 'error' => '', 'at' => 0), ws_api_mail_send_at(null, $now), 'left out: at once');
	pg_assert_same(array('ok' => true, 'error' => '', 'at' => 0), ws_api_mail_send_at('', $now), 'empty: at once');

	$later = ws_api_mail_send_at($now + 7200 + 42, $now);
	pg_assert_true($later['ok'], 'two hours ahead');
	pg_assert_same($now + 7200, $later['at'], 'the seconds dropped');

	pg_assert_same('past', ws_api_mail_send_at($now + 60, $now)['error'], 'too soon');
	pg_assert_same('too_far', ws_api_mail_send_at($now + ((WS_MAIL_LATER_MAX_DAYS + 1) * 86400), $now)['error'], 'too far');
	pg_assert_same('format', ws_api_mail_send_at('soon', $now)['error'], 'not a time');

	// The moment given is the moment kept: in the hour a zone repeats when
	// its clocks go back, the second 01:30 is not read as the first.
	$second = gmmktime(6, 30, 0, 11, 1, 2026);
	pg_assert_same($second, ws_api_mail_send_at($second, $second - 86400)['at'], 'the repeated hour leaves at its own time');
}

// The list's Not sent view holds the mails waiting for their time, as
// the screen's does; its description says so.
function test_ws_api_mail_unsent_view_names_later()
{
	foreach (workspace_api_mail_more_route('workspace.mail_conversations.list')['params'] as $param) {
		if ($param['name'] === 'view') {
			pg_assert_contains('send_state queued, later or failed', $param['description'], 'unsent names the waiting mails');
		}
	}
}

function test_ws_api_mail_present_send_at()
{
	$item = array('id' => 5, 'conversation_id' => 2, 'direction' => 'out', 'message_id' => 0, 'from_email' => 'a@x.test', 'from_name' => 'A',
		'to_list' => 'b@y.test', 'cc_list' => '', 'subject' => 'S', 'body_text' => 'T', 'body_html' => '', 'auth' => '', 'user_id' => 3,
		'refused_files' => '', 'sent_at' => 0, 'created_at' => 1767225600, 'send_state' => 'later', 'send_at' => 1767232800, 'send_error' => '');

	$present = ws_api_mail_present($item);
	pg_assert_same('later', $present['send_state'], 'it waits');
	pg_assert_same(api_time(1767232800), $present['send_at'], 'with its time');

	$present = ws_api_mail_present(array_merge($item, array('send_state' => 'queued', 'send_at' => 0)));
	pg_assert_same(null, $present['send_at'], 'a mail that does not wait has none');
	pg_assert_same(array_keys(ws_api_mail_schema()), array_keys($present), 'the object\'s fields');
}

// The check of the panel before the rehearsal; the panel's own write.
function test_ws_api_mail_more_writes()
{
	$cancel = workspace_api_mail_more_source('ws_api_mail_items_cancel_send');
	$check = strpos($cancel, 'ws_mail_later_reached(');
	$stop = strpos($cancel, 'api_dry_run_stop(');
	$write = strpos($cancel, 'ws_mail_later_cancel(');
	pg_assert_true(($check !== false) && ($check < $stop) && ($stop < $write), 'cancel: the panel\'s reach, rehearsal, write');

	$block = workspace_api_mail_more_source('ws_api_mail_blocks_create');
	$check = strpos($block, 'ws_mail_block_add_check(');
	$stop = strpos($block, 'api_dry_run_stop(');
	$write = strpos($block, 'ws_mail_block_add(');
	pg_assert_true(($check !== false) && ($check < $stop) && ($stop < $write), 'block: check, rehearsal, write');
	pg_assert_contains('ws_mail_block_add_check(', workspace_api_mail_more_source('ws_mail_block_add'), 'the pane runs the same check');

	pg_assert_contains('$viewer[\'settings\']', workspace_api_mail_more_source('ws_api_mail_blocks_list'), 'the list is behind the settings right, as on the Mailboxes card');

	$set = workspace_api_mail_more_source('ws_api_mail_signature_set');
	$gate = strpos($set, 'ws_api_own_words_only(');
	$check = strpos($set, 'ws_mail_signature_input(');
	$stop = strpos($set, 'api_dry_run_stop(');
	$write = strpos($set, 'ws_mail_own_signature_save(');
	pg_assert_true(($gate !== false) && ($gate < $check) && ($check < $stop) && ($stop < $write), 'signature: the session, check, rehearsal, write');
	pg_assert_contains('team devices session (POST /auth/login)', $set, 'the refusal names the session');

	// A time on an answer or a new mail goes the queue's way, refused
	// before anything is sent.
	$sends = array('ws_api_mail_conversations_reply' => 'ws_api_mail_reply_queued(', 'ws_api_mail_messages_send' => 'ws_api_mail_send_checked(');

	foreach ($sends as $handler => $send) {
		$source = workspace_api_mail_more_source($handler);
		$read = strpos($source, 'ws_api_mail_send_at_or_fail(');
		pg_assert_true(($read !== false) && ($read < strpos($source, $send)), $handler . ' reads the time before the send');
	}

	pg_assert_contains("'send_at'", workspace_api_mail_more_source('ws_api_mail_reply_queued'), 'the answer carries it');
}

function test_ws_api_mail_block_refusal_status()
{
	$item = array('id' => 9, 'direction' => 'in', 'from_email' => 'spam@junk.test', 'user_id' => 0, 'blocked_at' => 0);
	$box = array('id' => 3, 'name' => 'Support', 'transport' => 'imap');
	$input = array('kind' => 'address', 'scope' => 'all');

	pg_assert_same(403, ws_mail_block_decide($item, $box, false, true, $input)['status'], 'not who may answer');
	pg_assert_same(403, ws_mail_block_decide($item, $box, true, false, $input)['status'], 'every mailbox without the settings right');
	pg_assert_same(422, ws_mail_block_decide(array_merge($item, array('direction' => 'out')), $box, true, true, $input)['status'], 'a sent mail');
}

function test_ws_api_mail_block_and_signature_present()
{
	$block = ws_api_mail_block_present(array('id' => 4, 'box_id' => 0, 'box_name' => '', 'kind' => 'domain', 'value' => 'junk.test', 'created_at' => 1767225600));
	pg_assert_same(array('id' => 4, 'box_id' => null, 'box_name' => null, 'kind' => 'domain', 'value' => 'junk.test', 'created_at' => api_time(1767225600)), $block, 'every mailbox');
	pg_assert_same(array_keys($block), array_keys(ws_api_mail_block_schema()));

	$block = ws_api_mail_block_present(array('id' => 5, 'box_id' => 3, 'box_name' => 'Support', 'kind' => 'address', 'value' => 'a@junk.test', 'created_at' => 0));
	pg_assert_same(array(3, 'Support'), array($block['box_id'], $block['box_name']), 'one mailbox');

	$signature = ws_api_mail_signature_present('', 'Ada Lovelace');
	pg_assert_same(array('signature' => null, 'lines' => 'Ada Lovelace', 'max_length' => WS_MAIL_SIGNATURE_MAX, 'max_lines' => WS_MAIL_SIGNATURE_LINES), $signature, 'none: the name stands');
	pg_assert_same('Ada' . "\n" . 'Support', ws_api_mail_signature_present("Ada\nSupport", 'Ada Lovelace')['lines'], 'the own lines stand');
	pg_assert_same(array_keys($signature), array_keys(ws_api_mail_signature_schema()));
}
