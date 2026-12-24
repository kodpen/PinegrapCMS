<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site that moves to a new e-mail address and another sending service: the
 * last test e-mail speaks for the address and the way it was sent with, and
 * the messages still in the mail queue leave from the new address
 * (includes/fn/mail_test_sent_with.php, includes/fn/mail_queue.php).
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

// A message queued before the change would leave from the old address through
// a service that does not know its domain, and be refused.
function test_mail_domain_change_queued_message_takes_the_new_address()
{
	$moved = array('info@old.example' => 'info@new.example');
	$message = array('type' => 'system', 'to' => 'ada@example.org', 'from_email_address' => 'Info@Old.example', 'reply_to' => 'info@old.example', 'subject' => 'Your order', 'body' => 'Write to info@old.example');

	$changed = pg_mail_queue_sender_moved($message, $moved);
	pg_assert_same('info@new.example', $changed['from_email_address']);
	pg_assert_same('info@new.example', $changed['reply_to']);
	pg_assert_same($message['body'], $changed['body'], 'what was written stays');
	pg_assert_same('ada@example.org', $changed['to']);

	$reply = pg_mail_queue_sender_moved(array('reply_to' => 'ada@example.org') + $message, $moved);
	pg_assert_same('ada@example.org', $reply['reply_to'], 'a visitor\'s address is not ours');

	pg_assert_same(null, pg_mail_queue_sender_moved(array('from_email_address' => 'forms@old.example', 'reply_to' => '') + $message, $moved), 'another address of the old domain is set elsewhere');
	pg_assert_same(null, pg_mail_queue_sender_moved($message + array('smtp' => array('host' => 'mail.old.example')), $moved), 'a mailbox sends through its own server');
	pg_assert_same(null, pg_mail_queue_sender_moved($message + array('connection' => 4), $moved), 'and its own account');
	pg_assert_same(null, pg_mail_queue_sender_moved($message + array('on_outcome' => 'workspace_mail'), $moved), 'a Workspace mail is from its mailbox');
	pg_assert_same(null, pg_mail_queue_sender_moved(array('type' => 'campaign') + $message, $moved), 'a campaign has its own sender');
}

function test_mail_domain_change_which_addresses_moved()
{
	$before = array('email_address' => 'info@old.example', 'ecommerce_email_address' => 'shop@old.example');

	pg_assert_same(array(), pg_mail_queue_senders_changed($before, $before));
	pg_assert_same(array('info@old.example' => 'info@new.example'), pg_mail_queue_senders_changed($before, array('email_address' => 'info@new.example') + $before));
	pg_assert_same(array(), pg_mail_queue_senders_changed($before, array('email_address' => 'INFO@old.example') + $before), 'the same address');
	pg_assert_same(array(), pg_mail_queue_senders_changed($before, array('email_address' => '') + $before), 'an emptied box names no new one');
	pg_assert_same(array(), pg_mail_queue_senders_changed($before, array('email_address' => 'nonsense') + $before));

	// The shop's mail falls back to the site's address when its own is emptied.
	pg_assert_same(array('shop@old.example' => 'info@old.example'), pg_mail_queue_senders_changed($before, array('ecommerce_email_address' => '') + $before));

	// One address in both boxes, only one of them changed: which mail is
	// whose cannot be told, and the old address is still in use.
	$one = array('email_address' => 'info@old.example', 'ecommerce_email_address' => 'info@old.example');
	pg_assert_same(array(), pg_mail_queue_senders_changed($one, array('email_address' => 'info@new.example') + $one));
}

function test_mail_domain_change_every_save_of_the_address_moves_the_queue()
{
	foreach (array('includes/settings/general.save.php', 'includes/settings/commerce.save.php', 'includes/fn/settings_fields.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$before = strpos($source, '= pg_mail_queue_senders();');
		$after = strpos($source, 'pg_mail_queue_senders_follow(');

		pg_assert_true(($before !== false) && ($after !== false) && ($before < $after), $file);
	}
}
