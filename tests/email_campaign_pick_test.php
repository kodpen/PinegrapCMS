<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pick of a campaign's recipients at the send
 * (includes/fn/email_campaign_pick.php): a group filled by rules is read when
 * the send starts, a hand-kept group and a typed address stay as picked, a
 * campaign is picked once, and nothing can be claimed before the pick.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php');

// Groups: 1 by rules (r1), 2 by hand, 3 by rules (r3), 4 by hand. Contacts
// 1 to 6 are a to f. The campaign has the id 9.
function _campaign_pick_run(array $steps, array $groups, array $rows, $entered = '')
{
	if (!extension_loaded('pdo_sqlite') || !function_exists('shell_exec')) {
		return null;
	}

	$setup = array(
		"INSERT INTO contacts VALUES (1, 'A@x.test', 1), (2, 'b@x.test', 1), (3, 'c@x.test', 1), (4, 'd@x.test', 1), (5, 'e@x.test', 1), (6, 'f@x.test', 1)",
		"INSERT INTO contact_groups (id, kind, rules, email_subscription) VALUES (1, 'dynamic', 'r1', 1), (2, 'static', '', 0), (3, 'dynamic', 'r3', 0), (4, 'static', '', 0)",
		"INSERT INTO rule_people VALUES ('r1', 1), ('r1', 2)",
		"INSERT INTO contacts_contact_groups_xref VALUES (1, 1, 'rule'), (2, 1, 'rule'), (3, 2, 'hand'), (4, 2, 'hand'), (4, 3, 'rule')",
		"INSERT INTO rule_people VALUES ('r3', 4)",
		'INSERT INTO email_campaigns (id) VALUES (9)',
	);
	$picked = array('included' => array(), 'excluded' => array(), 'entered' => $entered);

	foreach ($groups as $id => $type) {
		$setup[] = "INSERT INTO contact_groups_email_campaigns_xref VALUES ($id, 9, '$type')";
		$picked[$type][] = $id;
	}

	foreach ($rows as $address => $contact_id) {
		$setup[] = "INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (9, '$address', $contact_id)";
	}

	$all = array_map(function ($sql) { return array('sql' => $sql); }, $setup);
	$all[] = array('call' => 'pg_email_campaign_pick_later', 'args' => array(9, $picked, 'paused', 'commercial'));
	$all[] = array('sql' => "UPDATE email_campaigns SET status = 'ready'");
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_campaign_pick_run.php') . ' ' . escapeshellarg((string) json_encode(array_merge($all, $steps))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		pg_assert_same('an answer', $output, 'the stand-in runs');
		return array('answers' => array(), 'rows' => array(), 'marks' => array(), 'kept' => 0, 'log' => array());
	}

	// The answer of pg_email_campaign_pick_later().
	pg_assert_true(array_shift($seen['answers']), 'the campaign is made');

	return $seen;
}

function _campaign_pick_send()
{
	return array('call' => 'pg_email_campaign_pick_at_send', 'args' => array(9, 'job'));
}

function test_campaign_pick_drops_who_left_and_adds_who_entered()
{
	$seen = _campaign_pick_run(array(
		array('sql' => "DELETE FROM rule_people WHERE rule = 'r1' AND contact_id = 1"),
		array('sql' => "INSERT INTO rule_people VALUES ('r1', 5), ('r1', 6), ('r1', 3)"),
		array('sql' => 'UPDATE contacts SET opt_in = 0 WHERE id = 6'),
		array('sql' => 'INSERT INTO opt_in VALUES (3, 1, 0)'),
		array('call' => 'pg_email_campaign_pick_estimate', 'args' => array(9)),
		_campaign_pick_send(),
	), array(1 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(2, 'done'), $seen['answers'], 'the estimate reads the members, the send the rules');
	pg_assert_same(array('b@x.test', 'e@x.test'), $seen['rows'], 'a left the rule, e entered; f opted out and c unticked the list');
	pg_assert_same(array(), $seen['marks'], 'the campaign waits no more');
	pg_assert_same(1, count($seen['log']), 'the Site Log says it');
}

function test_campaign_pick_keeps_hand_group_and_typed_address()
{
	$seen = _campaign_pick_run(array(
		array('sql' => 'DELETE FROM rule_people'),
		array('sql' => 'DELETE FROM contacts_contact_groups_xref'),
		array('sql' => "INSERT INTO contacts_contact_groups_xref VALUES (6, 2, 'hand')"),
		_campaign_pick_send(),
	), array(1 => 'included', 2 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2, 'c@x.test' => 3, 'd@x.test' => 4), 'a@x.test');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('a@x.test', 'c@x.test', 'd@x.test'), $seen['rows'], 'a was typed though the rules gave it too, c and d came by hand; f was added by hand since');
}

function test_campaign_pick_reads_an_excluded_rule_group_at_the_send()
{
	$rows = array('c@x.test' => 3);
	$groups = array(2 => 'included', 3 => 'excluded');
	$seen = _campaign_pick_run(array(
		array('sql' => "UPDATE rule_people SET contact_id = 3 WHERE rule = 'r3'"),
		_campaign_pick_send(),
	), $groups, $rows);

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('d@x.test'), $seen['rows'], 'c is kept out now; d, kept out when the campaign was made, is not any more');
	pg_assert_same(0, $seen['kept'], 'the kept-out list goes with the pick');

	$seen = _campaign_pick_run(array(
		array('sql' => 'DELETE FROM contact_groups WHERE id = 3'),
		array('sql' => 'DELETE FROM contact_groups_email_campaigns_xref WHERE contact_group_id = 3'),
		_campaign_pick_send(),
	), $groups, $rows);
	pg_assert_same(array('c@x.test'), $seen['rows'], 'with an excluded group deleted nobody is added');
}

function test_campaign_pick_hand_excluded_group_keeps_newcomers_out()
{
	$seen = _campaign_pick_run(array(
		array('sql' => "INSERT INTO rule_people VALUES ('r1', 5), ('r1', 6)"),
		array('sql' => "INSERT INTO contacts_contact_groups_xref VALUES (5, 4, 'hand'), (2, 4, 'hand')"),
		_campaign_pick_send(),
	), array(1 => 'included', 4 => 'excluded'), array('a@x.test' => 1, 'b@x.test' => 2));

	if ($seen !== null) {
		pg_assert_same(array('a@x.test', 'b@x.test', 'f@x.test'), $seen['rows'], 'b stays as picked, e is in the excluded group');
	}
}

function test_campaign_pick_only_once_and_nothing_claimed_before()
{
	$enter = array('sql' => "INSERT INTO rule_people VALUES ('r1', 5)");
	$seen = _campaign_pick_run(array(
		array('call' => 'claim'),
		_campaign_pick_send(),
		array('call' => 'claim'),
		$enter,
		_campaign_pick_send(),
		array('sql' => "UPDATE email_recipients SET claimed_at = 0, claim_token = ''"),
		_campaign_pick_send(),
	), array(1 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(0, 'done', 2, 'none', 'none'), $seen['answers'], 'no claim before the pick; no pick after the first claim, nor once it is given back');
	pg_assert_same(array('a@x.test', 'b@x.test'), $seen['rows'], 'who enters after the start is not added');
}

function test_campaign_pick_that_fails_sends_nothing_and_is_tried_again()
{
	$seen = _campaign_pick_run(array(
		array('sql' => "INSERT INTO rule_people VALUES ('r1', 5)"),
		array('fail' => 'INSERT INTO email_recipients'),
		_campaign_pick_send(),
		array('call' => 'claim'),
		array('fail' => 'rule_people'),
		_campaign_pick_send(),
		array('call' => 'claim'),
		array('fail' => ''),
		array('lock' => 0),
		_campaign_pick_send(),
		array('call' => 'claim'),
		array('lock' => 1),
		_campaign_pick_send(),
		array('call' => 'claim'),
	), array(1 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2));

	if ($seen !== null) {
		pg_assert_same(array('failed', 0, 'failed', 0, 'busy', 0, 'done', 3), $seen['answers'], 'a failed or a taken pick leaves nothing to claim');
	}
}

function test_campaign_pick_deleted_or_switched_group()
{
	$gone = array(
		array('sql' => 'DELETE FROM contact_groups WHERE id = 1'),
		array('sql' => 'DELETE FROM contact_groups_email_campaigns_xref WHERE contact_group_id = 1'),
		_campaign_pick_send(),
	);
	$seen = _campaign_pick_run($gone, array(1 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(), $seen['rows'], 'the people of a deleted group are not written to');
	pg_assert_contains('was sent to nobody', $seen['log'][0]);

	$seen = _campaign_pick_run(array(
		array('sql' => "UPDATE contact_groups SET kind = 'static' WHERE id = 1"),
		array('sql' => 'DELETE FROM contacts_contact_groups_xref WHERE contact_id = 1'),
		array('sql' => "INSERT INTO contacts_contact_groups_xref VALUES (5, 1, 'hand')"),
		_campaign_pick_send(),
	), array(1 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2));
	pg_assert_same(array('b@x.test'), $seen['rows'], 'turned into a hand-kept group: those picked who are still in it');
}

function test_campaign_pick_only_when_its_turn_comes()
{
	$due = array('call' => 'pg_email_campaigns_pick_due', 'args' => array(2, 'job'));
	$first = "INSERT INTO email_campaigns (id, status, start_time) VALUES (8, 'ready', '2026-12-25 08:00:00')";
	$waiting = "INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (8, 'g@x.test', 0), (8, 'h@x.test', 0)";
	$seen = _campaign_pick_run(array(array('sql' => $first), array('sql' => $waiting), $due), array(1 => 'included'), array('a@x.test' => 1));

	if ($seen === null) {
		return;
	}

	pg_assert_same(1, count($seen['marks']), 'an earlier campaign takes the whole run');

	$seen = _campaign_pick_run(array(array('sql' => $first), array('sql' => $waiting), array('sql' => 'UPDATE email_recipients SET complete = 1 WHERE id = 2'), $due), array(1 => 'included'), array('a@x.test' => 1));
	pg_assert_same(0, count($seen['marks']), 'there is room in this run, so its send starts');

	$seen = _campaign_pick_run(array(array('sql' => "UPDATE email_campaigns SET start_time = '2026-12-26 08:00:00'"), $due), array(1 => 'included'), array('a@x.test' => 1));
	pg_assert_same(1, count($seen['marks']), 'not due yet');
}

function test_campaign_pick_leaves_a_campaign_without_rules_alone()
{
	$seen = _campaign_pick_run(array(array('call' => 'pg_email_campaign_pick_estimate', 'args' => array(9)), _campaign_pick_send(), array('call' => 'claim')), array(2 => 'included', 4 => 'excluded'), array('c@x.test' => 3), 'z@x.test');

	if ($seen !== null) {
		pg_assert_same(array(null, 'none', 1), $seen['answers'], 'it is sent as it was picked');
	}
}

function test_campaign_pick_every_door_asks()
{
	$source = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};
	$job = $source('email_campaign_job.php');

	pg_assert_true(strpos($job, 'pg_email_campaigns_pick_due(') < strpos($job, '$candidate_ids = db_values('), 'the job picks before it chooses whom to claim');
	pg_assert_contains("AND (email_recipients.claim_token = '')", $job, 'rows that wait take no place in the run');

	$send = $source('send_email_campaign.php');
	pg_assert_true(strpos($send, 'pg_email_campaign_pick_at_send($id') < strpos($send, 'LIMIT 10"'), 'Send now picks before its batch');
	pg_assert_contains('pg_email_campaign_pick_later(', $source('includes/fn/email_campaign_create.php'), 'the screen, the API and the assistant write through one function');
	pg_assert_contains('MIN(others.id), email_recipients.claim_token', $source('includes/fn/email_address_moved.php'), 'a row made for a changed address waits too');
}

function test_campaign_pick_words()
{
	pg_assert_same('', pg_email_campaign_pick_refusal('done'));
	pg_assert_same('', pg_email_campaign_pick_refusal('none'));
	pg_assert_true(pg_email_campaign_pick_refusal('busy') !== pg_email_campaign_pick_refusal('failed'));
	pg_assert_same('', pg_email_campaign_nobody_text('ready', 0));
	pg_assert_same('', pg_email_campaign_nobody_text('complete', 3));
	pg_assert_true(pg_email_campaign_nobody_text('complete', 0) !== '');
	pg_assert_true(strlen(pg_email_campaign_pick_mark('typed', 4294967295)) <= 32, 'a mark fits the column');
	pg_assert_same(null, pg_email_campaign_pick_mark_read(str_repeat('a', 32)));
}

// The check right before each e-mail reads the members a group filled by
// rules has stored, so the pick brings those up to date as well.
function test_campaign_pick_and_the_send_agree_on_a_rule_groups_members()
{
	// c and d leave the list of group 2; c has just met the rules of group 1,
	// a does not meet them any more.
	$seen = _campaign_pick_run(array(
		array('sql' => 'UPDATE contact_groups SET email_subscription = 1 WHERE id = 2'),
		array('sql' => 'INSERT INTO opt_in VALUES (3, 2, 0), (4, 2, 0)'),
		array('sql' => "INSERT INTO rule_people VALUES ('r1', 3)"),
		array('sql' => "DELETE FROM rule_people WHERE rule = 'r1' AND contact_id = 1"),
		_campaign_pick_send(),
		array('call' => 'send_check', 'args' => array()),
	), array(1 => 'included', 2 => 'included'), array('a@x.test' => 1, 'b@x.test' => 2, 'c@x.test' => 3, 'd@x.test' => 4));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('b@x.test', 'c@x.test'), $seen['rows'], 'c gets it through the rules, d left every list, a does not meet the rules');
	pg_assert_same(array(1), $seen['worked_out'], 'the group of the campaign');
}

function test_campaign_pick_works_a_group_out_once_a_run()
{
	$rows = array('a@x.test' => 1, 'b@x.test' => 2);
	$again = array(
		array('sql' => "INSERT INTO email_campaigns (id, status) VALUES (10, 'ready')"),
		array('sql' => "INSERT INTO contact_groups_email_campaigns_xref VALUES (1, 10, 'included')"),
		array('sql' => "INSERT INTO email_recipients (email_campaign_id, email_address, contact_id, claim_token) VALUES (10, 'a@x.test', 1, 'pick_rule_0')"),
		_campaign_pick_send(),
		array('call' => 'pg_email_campaign_pick_at_send', 'args' => array(10, 'job')),
	);
	$seen = _campaign_pick_run($again, array(1 => 'included', 3 => 'excluded'), $rows);

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('done', 'done'), $seen['answers'], 'two campaigns to one group');
	pg_assert_same(array(1), $seen['worked_out'], 'worked out once; an excluded group is read by its rules alone');

	$fresh = _campaign_pick_run(array(
		array('sql' => 'UPDATE contact_groups SET computed_at = ' . (time() - PG_CAMPAIGN_PICK_NAMED_AGE + 60)),
		_campaign_pick_send(),
	), array(1 => 'included'), $rows);
	pg_assert_same(array(), $fresh['worked_out'], 'not one worked out within the quarter of an hour');
}
