<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site that moves to a new e-mail address and another sending service: the
 * last test e-mail speaks for the address and the way it was sent with
 * (includes/fn/mail_test_sent_with.php).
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_test_sent_with.php';

function mail_domain_change_test_row($stored, $now, $today)
{
	return pg_mail_test_fold_today(pg_mail_sending_fold_test(pg_mail_test_result_decode($stored), $now), $stored, $today);
}

// A new password or key is a change nothing on the row shows.
function test_mail_domain_change_last_test_is_from_before_a_new_password()
{
	$now = 1766000000;
	$way = array('way' => 'server', 'short' => 'smtp.old.example');
	$sent = pg_mail_test_sent_with('info@old.example', $way, array('info@old.example', 'first-password'));
	$last = pg_mail_test_result_with(pg_mail_test_result_encode($now, true, ''), $sent);

	pg_assert_same('pg-tone-teal', mail_domain_change_test_row($last, $now, $sent)['pill'][1], 'the same sign-in');
	pg_assert_same('pg-tone-amber', mail_domain_change_test_row($last, $now, pg_mail_test_sent_with('info@old.example', $way, array('info@old.example', 'second-password')))['pill'][1], 'another password');
	pg_assert_same('pg-tone-amber', mail_domain_change_test_row($last, $now, pg_mail_test_sent_with('info@old.example', $way, array('post@old.example', 'first-password')))['pill'][1], 'another user');

	pg_assert_false(strpos($last, 'first-password') !== false, 'the password is not kept');
	pg_assert_false(strpos($last, hash('sha256', $sent['login'])) !== false, 'nor a plain hash of it');
	pg_assert_true($last !== pg_mail_test_result_with(pg_mail_test_result_encode($now, true, ''), $sent), 'the hash is salted');
}

// "Accepted" of a test sent from the old address through the old service
// says nothing of the mail that leaves today.
function test_mail_domain_change_last_test_is_from_before_the_change()
{
	$now = 1766000000;
	$sent = pg_mail_test_sent_with('info@old.example', array('way' => 'server', 'short' => 'smtp.old.example'));
	$last = pg_mail_test_result_with(pg_mail_test_result_encode($now, true, ''), $sent);

	pg_assert_same('pg-tone-teal', mail_domain_change_test_row($last, $now, $sent)['pill'][1], 'nothing changed');

	foreach (array(
		'another address' => pg_mail_test_sent_with('info@new.example', array('way' => 'server', 'short' => 'smtp.old.example')),
		'another service' => pg_mail_test_sent_with('info@old.example', array('way' => 'service', 'short' => 'Brevo')),
	) as $what => $today) {
		$row = mail_domain_change_test_row($last, $now, $today);

		pg_assert_same('pg-tone-amber', $row['pill'][1], $what);
		pg_assert_false(strpos($row['line'], 'accepted') !== false, $what . ': the line does not say accepted');
		pg_assert_contains('info@old.example', $row['result'], $what . ': the test is said with its address');
		pg_assert_contains('smtp.old.example', $row['result'], $what . ': and its way');
	}

	pg_assert_same($sent, pg_mail_test_sent_with(' INFO@old.example ', array('way' => 'server', 'short' => 'smtp.old.example')), 'the address is compared as an address');

	// A result stored before this was kept stays as it was read.
	$old = pg_mail_test_result_encode($now, true, '');
	pg_assert_same('pg-tone-teal', mail_domain_change_test_row($old, $now, $sent)['pill'][1]);

	// A test that failed before the change is not today's failure either.
	$failed = pg_mail_test_result_with(pg_mail_test_result_encode($now, false, 'Refused.'), $sent);
	pg_assert_same('pg-tone-amber', mail_domain_change_test_row($failed, $now, pg_mail_test_sent_with('info@new.example', array('way' => 'service', 'short' => 'Brevo')))['pill'][1]);
	pg_assert_same('pg-tone-gray', mail_domain_change_test_row('', $now, $sent)['pill'][1] ?? 'pg-tone-gray', 'no test yet');
	pg_assert_same('Refused.', mail_domain_change_test_row($failed, $now, $sent)['result']);
}
