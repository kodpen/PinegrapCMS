<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the MailChimp sync's opt-out step (mailchimp.php and
 * includes/fn/mailchimp_opt_out.php): which addresses are sent, the member
 * hash, the requests, the record of addresses already sent and the batch.
 * No database and no MailChimp.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_opt_out.php');

function mailchimp_opt_out_test_source($from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/mailchimp.php');
	$start = strpos($source, $from);
	$end = strpos($source, $to, ($start === false) ? 0 : $start);

	pg_assert_true(($start !== false) && ($end !== false), $from . ' found');

	return (string) substr($source, (int) $start, (int) $end - (int) $start);
}

function test_mailchimp_opt_out_reads_addresses_whose_contacts_are_all_opted_out()
{
	$sql = pg_mailchimp_opt_out_query();

	pg_assert_contains("opt_in = '0'", $sql, 'an opted-out contact is the start');
	pg_assert_contains('NOT EXISTS', $sql, 'an address with any opted-in contact is left out');
	pg_assert_contains("opt_in = '1'", $sql);
	pg_assert_contains('FROM contacts', $sql);

	$rows = array(
		array('address' => 'Ann@Example.com'),
		array('address' => 'ann@example.com'),
		array('address' => ' bob@example.com '),
		array('address' => ''),
		array('address' => 'not an address'),
		array('address' => null),
	);

	pg_assert_same(array('ann@example.com', 'bob@example.com'), pg_mailchimp_opt_out_addresses($rows), 'lower-cased, trimmed, once each, only addresses');
	pg_assert_same(array(), pg_mailchimp_opt_out_addresses(false), 'a failed query gives none');
}

function test_mailchimp_opt_out_member_hash_is_md5_of_the_lower_cased_address()
{
	pg_assert_same(md5('ann@example.com'), pg_mailchimp_member_hash('Ann@Example.COM'));
	pg_assert_same(md5('ann@example.com'), pg_mailchimp_member_hash(' ann@example.com '));
}

function test_mailchimp_opt_out_requests()
{
	$hash = md5('ann@example.com');

	pg_assert_same(array(
		'path' => '/lists/l1/members/' . $hash . '?fields=status',
		'quiet' => true,
	), pg_mailchimp_opt_out_status_request('l1', 'Ann@example.com'), 'the status is read first, a missing member is no error');

	pg_assert_same(array(
		'method' => 'patch',
		'path' => '/lists/l1/members/' . $hash,
		'data' => array('status' => 'unsubscribed'),
		'quiet' => true,
	), pg_mailchimp_opt_out_request('l1', 'ann@example.com'), 'a PATCH, never a PUT, so no member is added');
}

function test_mailchimp_opt_out_only_a_member_still_taking_mail_is_changed()
{
	pg_assert_true(pg_mailchimp_opt_out_should_patch('subscribed'));
	pg_assert_true(pg_mailchimp_opt_out_should_patch('pending'));
	pg_assert_true(pg_mailchimp_opt_out_should_patch('transactional'));
	pg_assert_false(pg_mailchimp_opt_out_should_patch('unsubscribed'), 'already unsubscribed');
	pg_assert_false(pg_mailchimp_opt_out_should_patch('cleaned'), 'cleaned is left as it is');
	pg_assert_false(pg_mailchimp_opt_out_should_patch('archived'), 'archived is left as it is');
	pg_assert_false(pg_mailchimp_opt_out_should_patch(''), 'an unknown answer is not written');
}

function test_mailchimp_opt_out_a_missing_member_is_told_apart()
{
	pg_assert_true(pg_mailchimp_answer_missing(array('status' => 'error', 'mailchimp_response' => array('status' => 404))));
	pg_assert_false(pg_mailchimp_answer_missing(array('status' => 'error', 'mailchimp_response' => array('status' => 500))), 'a refusal');
	pg_assert_false(pg_mailchimp_answer_missing(array('status' => 'error', 'message' => 'cURL')), 'no answer at all');
	pg_assert_false(pg_mailchimp_answer_missing(array('status' => 'success', 'mailchimp_response' => array('status' => 'subscribed'))));
}

function test_mailchimp_opt_out_batch_follows_limit_sync()
{
	pg_assert_same(25, pg_mailchimp_opt_out_batch(25));
	pg_assert_same(25, pg_mailchimp_opt_out_batch('25'));
	pg_assert_same(PG_MAILCHIMP_OPT_OUT_BATCH, pg_mailchimp_opt_out_batch(0), 'an empty Limit Sync still sends a bounded batch');
	pg_assert_same(PG_MAILCHIMP_OPT_OUT_BATCH, pg_mailchimp_opt_out_batch(''));
}

function test_mailchimp_opt_out_sent_record_round_trips()
{
	$keys = array();

	foreach (array('ann@example.com', 'bob@example.com', 'cem@example.com') as $address) {
		$keys[pg_mailchimp_opt_out_key($address)] = true;
	}

	$rows = pg_mailchimp_opt_out_sent_rows($keys, array());

	foreach ($rows as $name => $value) {
		pg_assert_true(mailchimp_opt_out_test_name_valid($name), 'a valid config_text name: ' . $name);
		pg_assert_same(0, strlen($value) % 8, 'fixed-width entries');
	}

	$read = pg_mailchimp_opt_out_sent_keys($rows);
	ksort($keys);
	ksort($read);

	pg_assert_same($keys, $read, 'read back as written');

	$old = pg_mailchimp_opt_out_sent_rows(array(pg_mailchimp_opt_out_key('dan@example.com') => true), array());
	$rewritten = pg_mailchimp_opt_out_sent_rows(array(), array_keys($old));

	pg_assert_same(array_fill_keys(array_keys($old), ''), $rewritten, 'a row left with no address is written empty, which removes it');
	pg_assert_same(array(), pg_mailchimp_opt_out_sent_keys(array('mailchimp_opt_out_sent_ab' => 'zz')), 'a broken value reads as nothing');
}

function mailchimp_opt_out_test_name_valid($name)
{
	return is_string($name) && (preg_match('/^[a-z0-9_]{1,64}$/', $name) === 1);
}

function test_mailchimp_opt_out_plan_sends_each_opt_out_once()
{
	$ann = pg_mailchimp_opt_out_key('ann@example.com');
	$old = pg_mailchimp_opt_out_key('old@example.com');

	// ann was sent by an earlier run; old opted in again since.
	$sent = array($ann => true, $old => true);

	$plan = pg_mailchimp_opt_out_plan(array('ann@example.com', 'bob@example.com', 'cem@example.com'), $sent, 10);

	pg_assert_same(array('bob@example.com', 'cem@example.com'), $plan['push'], 'only the addresses not sent yet');
	pg_assert_same(array($ann => true), $plan['kept'], 'an address no longer opted out leaves the record, so its next opt-out is sent');

	$plan = pg_mailchimp_opt_out_plan(array('ann@example.com', 'bob@example.com', 'cem@example.com'), array(), 2);

	pg_assert_same(array('ann@example.com', 'bob@example.com'), $plan['push'], 'no more than the batch; the rest waits for the next run');
}

function test_mailchimp_opt_out_log_line()
{
	pg_assert_same('', pg_mailchimp_opt_out_log_message(0), 'nothing to say, no line');
	pg_assert_contains('1', pg_mailchimp_opt_out_log_message(1));
	pg_assert_contains('12', pg_mailchimp_opt_out_log_message(12));
}

function test_mailchimp_opt_out_step_runs_after_the_orders_under_the_claim()
{
	$sync = mailchimp_opt_out_test_source('function mailchimp_sync()', 'function mailchimp_sync_opt_outs()');

	$orders = strpos($sync, 'mailchimp_sync_orders()');
	$opt_outs = strpos($sync, 'mailchimp_sync_opt_outs()');
	$release = strrpos($sync, "mailchimp_sync_running = '0'");

	pg_assert_true(($orders !== false) && ($opt_outs !== false) && ($opt_outs > $orders), 'after the orders');
	pg_assert_true(($release !== false) && ($release > $opt_outs), 'before the running flag is released');

	$step = mailchimp_opt_out_test_source('function mailchimp_sync_opt_outs()', 'function mailchimp_sync_products()');

	pg_assert_same(0, preg_match("/'method' => 'put'/", $step), 'never a PUT');
	pg_assert_contains('pg_mailchimp_opt_out_request(', $step);
	pg_assert_contains('pg_mailchimp_answer_missing(', $step);
	pg_assert_contains('log_activity(', $step);
}

function test_mailchimp_opt_out_record_is_dropped_with_a_new_list()
{
	pg_assert_true(pg_mailchimp_opt_out_record_stale('old123', 'new456'), 'the record was made against the old audience');
	pg_assert_false(pg_mailchimp_opt_out_record_stale('abc', 'abc'), 'the same list keeps it');
	pg_assert_true(pg_mailchimp_opt_out_record_stale('', 'abc'), 'a first list starts from an empty record');

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_settings.php');
	pg_assert_contains('pg_mailchimp_opt_out_record_stale($old_list, $decision[\'list\'])', $save, 'the settings save compares the lists');
	pg_assert_contains('pg_mailchimp_opt_out_forget()', $save, 'and drops the record');
}
