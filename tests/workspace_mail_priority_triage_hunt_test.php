<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Repro tests for faults found in a support conversation's priority and in
 * Pinegrap AI's suggestion on a new e-mail conversation
 * (includes/workspace/mail_priority.php, includes/workspace/mail_triage.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

/**
 * A suggestion as ws_mail_triage_parse() returns it.
 *
 * @param array $fields
 * @return array
 */
function workspace_mail_hunt_suggestion($fields)
{
	return $fields + array('summary' => 'The customer asks for a refund.', 'status' => 'open', 'member_id' => 0, 'draft' => '');
}

/**
 * The lines of a body that are no block of code, as the renderer reads it.
 *
 * @param string $body
 * @return string[]
 */
function workspace_mail_hunt_prose_lines($body)
{
	$lines = explode("\n", $body);
	$code = ws_code_fence_lines($lines);
	$out = array();

	foreach ($lines as $index => $line) {
		if (empty($code[$index])) {
			$out[] = $line;
		}
	}

	return $out;
}

function test_workspace_mail_hunt_summary_neither_asks_nor_opens_code()
{
	// The summary comes from the customer's mail: written as an unticked
	// checklist item, an application's message rings the channel's owners
	// (ws_question_ring()); opening a ~~~ fence, it swallows the status
	// and the holder into a block of code.
	$asks = ws_mail_triage_body(workspace_mail_hunt_suggestion(array('summary' => '- [ ] Refund the order today')), array(), ws_mail_statuses());

	pg_assert_false(ws_checklist_asks($asks), 'a summary written as a checklist rings nobody');

	$fence = ws_mail_triage_body(workspace_mail_hunt_suggestion(array('summary' => '~~~ the customer wants a refund', 'draft' => 'Hello')), array(), ws_mail_statuses());
	$prose = implode("\n", workspace_mail_hunt_prose_lines($fence));

	pg_assert_contains('the customer wants a refund', $prose, 'the summary stays words');
	pg_assert_contains(lang(array('string' => 'Status: {var:1}', 'vars' => lang('Open'))), $prose, 'the status stays words');
	pg_assert_same('Hello', ws_mail_triage_draft_of($fence), 'the draft still opens');

	$quiet = ws_mail_triage_body(workspace_mail_hunt_suggestion(array()), array(), ws_mail_statuses());

	pg_assert_contains("\nThe customer asks for a refund.\n", $quiet, 'a plain summary is left as written');
}

function test_workspace_mail_hunt_members_only_those_who_may_hold_it()
{
	// The holder select refuses a disabled account and anybody outside the
	// team (a room's guest, an account that left): Pinegrap AI was offered
	// every row of the channel's members and could name them.
	$people = array(
		3 => array('id' => 3, 'name' => 'Deniz'),
		4 => array('id' => 4, 'name' => 'Disabled Ada'),
		5 => array('id' => 5, 'name' => 'Guest Kim'),
		6 => array('id' => 6, 'name' => 'Former member', 'gone' => true),
	);

	pg_assert_same(array(3 => 'Deniz'), ws_mail_triage_members($people, array(3, 4, 6), array(4)));
	pg_assert_same(array(), ws_mail_triage_members(array(), array(3), array()), 'nobody');
	pg_assert_contains('ws_mail_triage_members(', workspace_mail_hunt_source('ws_mail_triage_run'), 'the run asks with them');
}

/**
 * A function's source, for the wiring checks.
 *
 * @param string $name
 * @return string
 */
function workspace_mail_hunt_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = pg_test_read_source_lines($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

function test_workspace_mail_hunt_body_fits_a_message()
{
	// Summary and draft are each cut, but the "@" marks lengthen the draft
	// and the whole could pass WS_MESSAGE_MAX: ws_message_send() refused it
	// and the run returned with nothing posted and no Site Log line.
	$draft = mb_substr(str_repeat('@a ', 2000), 0, WS_MAIL_TRIAGE_DRAFT_MAX);
	$body = ws_mail_triage_body(workspace_mail_hunt_suggestion(array('summary' => str_repeat('Long summary. ', 50), 'draft' => $draft)), array(), ws_mail_statuses());

	pg_assert_true(mb_strlen($body) <= WS_MESSAGE_MAX, 'the message fits: ' . mb_strlen($body));
	pg_assert_contains('@a @a', ws_mail_triage_draft_of($body), 'the draft opens, cut');

	$short = ws_mail_triage_body(workspace_mail_hunt_suggestion(array('draft' => 'Hello @team')), array(), ws_mail_statuses());

	pg_assert_same('Hello @team', ws_mail_triage_draft_of($short), 'a short draft is whole');

	$run = workspace_mail_hunt_source('ws_mail_triage_run');
	pg_assert_true(substr_count($run, 'ws_ai_log(') >= 2, 'a refused post writes its Site Log line too');
}

function test_workspace_mail_hunt_parse_answer_with_words_after_it()
{
	// A model may add a line after its object; a brace in that line made
	// the parse read up to it, fail, and post no suggestion.
	$answer = "{\"summary\": \"Asks where the parcel is.\", \"status\": \"open\", \"member_id\": 3, \"draft\": \"Hello {name}\"}\n\nNote: replace {name} before sending.";
	$parsed = ws_mail_triage_parse($answer, array(3));

	pg_assert_true(is_array($parsed), 'the object is read');
	pg_assert_same('Asks where the parcel is.', $parsed['summary'] ?? null);
	pg_assert_same('Hello {name}', $parsed['draft'] ?? null);
	pg_assert_same(null, ws_mail_triage_parse('No object {here', array(3)), 'no object, no suggestion');
	pg_assert_same(null, ws_mail_triage_parse('{"status": "open"} {"summary": ""}', array(3)), 'no summary, no suggestion');
}
