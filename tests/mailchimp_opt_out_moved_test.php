<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses the MailChimp sync's opt-out step takes from the
 * audit trail: the ones an opted-out person moved off on the site. The step
 * runs in a process of its own (tests/helpers/mailchimp_opt_out_run.php) with
 * stand-ins for the database and MailChimp.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_opt_out.php');

/** Runs the step; the answer has queries, asked, patched and saved. */
function mailchimp_moved_test_run(array $input)
{
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/mailchimp_opt_out_run.php') . ' ' . escapeshellarg((string) json_encode($input));
	$seen = json_decode((string) shell_exec($command), true);

	pg_assert_true(is_array($seen), 'the step ran');

	return (array) $seen;
}

function mailchimp_moved_test_line($id, $from, $to, $source = 'site')
{
	return array('id' => $id, 'source' => $source, 'before' => array('email_address' => $from), 'after' => array('email_address' => $to));
}

function mailchimp_moved_test_contact($id, $address, $opt_in)
{
	return array('id' => $id, 'email_address' => $address, 'opt_in' => $opt_in);
}

/** The addresses set to unsubscribed. */
function mailchimp_moved_test_patched(array $input)
{
	$seen = mailchimp_moved_test_run($input);

	return array_column($seen['patched'], 1);
}

function test_mailchimp_moved_unsubscribe_reaches_the_former_address()
{
	$input = array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'new@example.com', 0)),
		'audit' => array(mailchimp_moved_test_line(7, 'Old@Example.com', 'new@example.com')),
		'members' => array('old@example.com' => 'subscribed'),
	);
	$seen = mailchimp_moved_test_run($input);

	pg_assert_same(array(array('patch', 'old@example.com', array('status' => 'unsubscribed'))), $seen['patched'], 'only the status is written: the member keeps its address');

	$input['stored'] = $seen['saved'];
	$again = mailchimp_moved_test_run($input);

	pg_assert_same(array(), $again['asked'], 'sent once per opt-out');
	pg_assert_same(array(), $again['saved'], 'and it stays in the record');
}

function test_mailchimp_moved_every_address_left_on_the_way()
{
	pg_assert_same(array('first@example.com', 'second@example.com'), mailchimp_moved_test_patched(array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'third@example.com', 0)),
		'audit' => array(
			mailchimp_moved_test_line(7, 'first@example.com', 'second@example.com'),
			mailchimp_moved_test_line(7, 'second@example.com', 'third@example.com'),
		),
		'members' => array('first@example.com' => 'subscribed', 'second@example.com' => 'subscribed'),
	)));
}

function test_mailchimp_moved_a_person_still_opted_in_is_left_alone()
{
	pg_assert_same(array(), mailchimp_moved_test_patched(array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'new@example.com', 1), mailchimp_moved_test_contact(8, 'other@example.com', 0)),
		'audit' => array(mailchimp_moved_test_line(7, 'old@example.com', 'new@example.com')),
		'members' => array('old@example.com' => 'subscribed'),
	)));
}

function test_mailchimp_moved_an_address_another_person_uses_is_not_touched()
{
	$input = array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'new@example.com', 0), mailchimp_moved_test_contact(8, 'OLD@example.com', 1)),
		'audit' => array(mailchimp_moved_test_line(7, 'old@example.com', 'new@example.com')),
		'members' => array('old@example.com' => 'subscribed'),
	);

	pg_assert_same(array(), mailchimp_moved_test_patched($input), 'a contact has it');

	unset($input['contacts'][1]);
	$input['users'] = array(array('user_email' => 'old@example.com', 'user_contact' => '0'));

	pg_assert_same(array(), mailchimp_moved_test_patched($input), 'an account without a contact has it');

	$input['users'][0]['user_contact'] = '9';

	pg_assert_same(array(), mailchimp_moved_test_patched($input), 'the account of another contact has it');

	$input['users'][0]['user_contact'] = '7';

	pg_assert_same(array('old@example.com'), mailchimp_moved_test_patched($input), 'the account of the person who moved is no other person');
}

function test_mailchimp_moved_a_shared_mailbox_waits_for_everybody_who_left_it()
{
	$input = array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'ann@example.com', 0), mailchimp_moved_test_contact(8, 'bob@example.com', 1)),
		'audit' => array(
			mailchimp_moved_test_line(7, 'both@example.com', 'ann@example.com'),
			mailchimp_moved_test_line(8, 'both@example.com', 'bob@example.com'),
		),
		'members' => array('both@example.com' => 'subscribed'),
	);

	pg_assert_same(array(), mailchimp_moved_test_patched($input), 'one of them still takes mail');

	$input['contacts'][1]['opt_in'] = 0;

	pg_assert_same(array('both@example.com'), mailchimp_moved_test_patched($input));
}

function test_mailchimp_moved_only_a_move_made_on_the_site_is_followed()
{
	pg_assert_same(array(), mailchimp_moved_test_patched(array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'new@example.com', 0)),
		'audit' => array(mailchimp_moved_test_line(7, 'old@example.com', 'new@example.com', 'panel')),
		'members' => array('old@example.com' => 'subscribed'),
	)));

	$sql = pg_mailchimp_moved_query();

	pg_assert_contains("source = 'site'", $sql);
	pg_assert_contains("entity_type = 'contact'", $sql);
	pg_assert_contains("action = 'update'", $sql);
}

function test_mailchimp_moved_lines_that_are_no_move_give_nothing()
{
	$row = array('entity_id' => '7', 'before_json' => '{"email_address":"old@example.com"}', 'after_json' => '{"email_address":"new@example.com"}', 'address_now' => 'new@example.com');
	$out = array('new@example.com');

	pg_assert_same(array('old@example.com' => array(7)), pg_mailchimp_opt_out_former(array($row, $row), $out), 'once each');
	pg_assert_same(array(), pg_mailchimp_opt_out_former(false, $out), 'a failed query gives none');
	pg_assert_same(array(), pg_mailchimp_opt_out_former(array(array('after_json' => '{"email_address":""}') + $row), $out), 'an emptied box');
	pg_assert_same(array(), pg_mailchimp_opt_out_former(array(array('after_json' => '{"email_address":"OLD@example.com"}') + $row), $out), 'a change of letter case');
	pg_assert_same(array(), pg_mailchimp_opt_out_former(array(array('before_json' => 'cut') + $row), $out), 'a line that cannot be read');
	pg_assert_same(array(), pg_mailchimp_opt_out_former(array(array('before_json' => '{"email_address":{"truncated":true}}') + $row), $out), 'a shortened value');
	pg_assert_same(array(), pg_mailchimp_opt_out_former(array($row), array('new@example.com', 'old@example.com')), 'an address sent already on its own account');
}

function test_mailchimp_moved_without_the_audit_trail_the_step_goes_on()
{
	$seen = mailchimp_moved_test_run(array(
		'contacts' => array(mailchimp_moved_test_contact(7, 'new@example.com', 0)),
		'members' => array('new@example.com' => 'subscribed'),
		'missing' => array('audit_log'),
	));

	pg_assert_same(array('new@example.com'), array_column($seen['patched'], 1));
	pg_assert_same(0, preg_match('/audit_log/', implode(' ', $seen['queries'])));
}

function test_mailchimp_moved_the_sync_loads_the_reader()
{
	pg_assert_contains("/includes/fn/email_address_moved.php'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/mailchimp.php'));
}
