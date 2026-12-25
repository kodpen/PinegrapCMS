<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one writer of a member's profile (includes/fn/member_profile.php):
 * what it writes, to whom, and what it leaves alone
 * (helpers/member_profile_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _member_profile_run()
{
	static $got = null;

	if ($got !== null) {
		return $got;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/member_profile_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);

	return $got = is_array($got) ? $got : array('error' => implode("\n", $lines));
}

function test_member_profile_writes_only_the_fields_named()
{
	$got = _member_profile_run();
	pg_assert_true(!isset($got['error']), json_encode($got));

	list($contact, $audit, $user) = $got['some']['log'];
	pg_assert_same(12, $got['some']['id']);
	pg_assert_same('UPDATE contacts SET company = ?, tax_number = ?, user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?', $contact[2]);
	pg_assert_same(array('Öz', '1', '5', '12'), $contact[3]);
	pg_assert_same('audit update 12', $audit[0]);
	pg_assert_same('UPDATE user SET user_contact = ? WHERE user_id = ?', $user[2], 'the time zone stays');
	pg_assert_same(array('12', '5'), $user[3]);
}

function test_member_profile_a_form_without_controls_writes_what_it_sent()
{
	$log = _member_profile_run()['posted']['log'];

	pg_assert_same(array('A', '5', '12'), $log[0][3]);
	pg_assert_same(array('12', 'Europe/Berlin', '5'), $log[2][3]);
}

function test_member_profile_a_member_without_a_contact_gets_one()
{
	$got = _member_profile_run()['new'];
	$insert = $got['log'][0];

	pg_assert_same(77, $got['id']);
	pg_assert_same(true, $insert[1], 'a value for every placeholder');
	pg_assert_contains('INSERT INTO contacts SET email_address = ?, opt_in = ?, first_name = ?', $insert[2]);
	pg_assert_same(array('a@example.com', '0', 'A', '5'), array_slice($insert[3], 0, 4), 'a refusal of the address wins');
	pg_assert_same(array('audit create 77', 'announce 77 a@example.com', 'join 77 9'), array_column(array_slice($got['log'], 1, 3), 0));
	pg_assert_same(array('77', '5'), $got['log'][4][3], 'the account keeps it');
}

function test_member_profile_a_failure_is_told()
{
	$got = _member_profile_run();

	pg_assert_same(array('id' => 0, 'log' => array()), $got['gone'], 'no account: nothing written');
	pg_assert_same(0, $got['failed']['id']);
	pg_assert_same(1, count($got['failed']['log']), 'no audit line and no account write after a failed one');
}
