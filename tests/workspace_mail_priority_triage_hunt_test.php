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
