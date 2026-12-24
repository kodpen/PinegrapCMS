<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A business that moves its e-mail to another provider and changes its own
 * address: what its shared mailbox reads on the new server, and by which way
 * the answers that wait leave.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/imap_client.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_fetch.php');

// Old mail copied into the new account carries the day of the copy on the
// server: only its own Date tells it from new mail.
function test_mail_provider_changed_imported_mail_is_not_new()
{
	$now = 1798000000;
	$box = array('ok_at' => $now - 3600, 'created_at' => $now - 900 * 86400);
	$import = ws_mail_fetch_import_of($box, 500, array(3, 700));

	pg_assert_same(700, $import['until'], 'every mail that was there at the first read');
	pg_assert_true(ws_mail_fetch_imported(12, $now - 300 * 86400, $import), 'a mail of last year');
	pg_assert_false(ws_mail_fetch_imported(12, $now - 2 * 86400, $import), 'a mail that came late');
	pg_assert_false(ws_mail_fetch_imported(12, 0, $import), 'a mail without a date is read');
	pg_assert_false(ws_mail_fetch_imported(701, $now - 300 * 86400, $import), 'an old mail put in the folder later is read');
	pg_assert_false(ws_mail_fetch_imported(12, $now - 300 * 86400, array()), 'a box that was never moved');

	$head = ws_mail_fetch_head("Message-ID: <a@example.com>\r\nFrom: a@example.com\r\nDate: Fri, 01 Mar 2024 10:00:00 +0000\r\n");

	pg_assert_same(gmmktime(10, 0, 0, 3, 1, 2024), $head['date'], 'the header names the date');
	pg_assert_same('imported', ws_mail_fetch_step(array('RFC822.SIZE' => 10), false, 'a@example.com', array(), 0, null, true), 'passed over without a download');
	pg_assert_same('known', ws_mail_fetch_step(array('RFC822.SIZE' => 10), true, 'a@example.com', array(), 0, null, true), 'one the box has is marked as before');
}

// The mail that came while the old account could no longer be read is looked
// for from the last good read: a Test connection before the first read of the
// new server is not one.
function test_mail_provider_changed_test_connection_is_no_read()
{
	pg_assert_false(ws_mail_box_test_counts_as_read(array('uidvalidity' => '0')), 'the box was moved and not read yet');
	pg_assert_true(ws_mail_box_test_counts_as_read(array('uidvalidity' => '1700')), 'a box that is being read');
}

// The Sent folder's position belongs to one account on one server, as the
// box's own does: kept, copies of old answers came in as new ones.
function test_mail_provider_changed_sent_folder_starts_again()
{
	$box = array('read_sent' => 1, 'host' => 'imap.old.test', 'user' => 'info@old.test', 'connection_id' => 0);

	pg_assert_true(ws_mail_sent_position_resets($box, array('host' => 'imap.new.test') + $box), 'another server');
	pg_assert_true(ws_mail_sent_position_resets($box, array('user' => 'hello@new.test') + $box), 'another account');
	pg_assert_true(ws_mail_sent_position_resets($box, array('connection_id' => 4) + $box), 'a connected account');
	pg_assert_false(ws_mail_sent_position_resets($box, array('host' => 'IMAP.old.test') + $box), 'the same server in capitals');
}

// The checking server is a name of the receiving server: it is not carried
// over to another one.
function test_mail_provider_changed_checking_server_follows()
{
	$box = array('host' => 'imap.old.test', 'auth_server' => 'mx.old.test');

	pg_assert_same('', ws_mail_box_auth_server_kept($box, 'imap.new.test', 'mx.old.test', ''), 'left as it was: Test connection finds the new one');
	pg_assert_same('mx.google.com', ws_mail_box_auth_server_kept($box, 'imap.gmail.com', 'mx.old.test', 'mx.google.com'), 'the chosen service\'s own');
	pg_assert_same('mx.new.test', ws_mail_box_auth_server_kept($box, 'imap.new.test', 'mx.new.test', ''), 'typed with the server');
	pg_assert_same('mx.old.test', ws_mail_box_auth_server_kept($box, 'IMAP.old.test', 'mx.old.test', ''), 'the same server');
	pg_assert_same('mx.any.test', ws_mail_box_auth_server_kept(array(), 'imap.new.test', 'mx.any.test', ''), 'a new box');
}

// What a mailbox has waiting leaves by the way the box has now, not by the
// server and the password it was written with.
function test_mail_provider_changed_waiting_answers_take_the_new_way()
{
	$before = array('id' => 5, 'address' => 'info@old.test');
	$box = array('id' => 5, 'address' => 'hello@new.test');
	$route = array('ok' => true, 'smtp' => array('host' => 'smtp.new.test', 'user' => 'hello@new.test', 'secret' => 'n', 'box' => 5));
	$waiting = array('to' => 'a@customer.test', 'from_email_address' => 'info@old.test', 'smtp' => array('host' => 'smtp.old.test', 'user' => 'info@old.test', 'secret' => 'o', 'box' => 5));

	$moved = ws_mail_box_waiting_properties($waiting, $before, $box, $route);
	pg_assert_same(array('hello@new.test', 'smtp.new.test'), array($moved['from_email_address'], $moved['smtp']['host']), 'an answer on the box\'s server');

	$account = ws_mail_box_waiting_properties($waiting, $before, $box, array('ok' => true, 'smtp' => null, 'connection' => 9));
	pg_assert_same(array(false, 9), array(isset($account['smtp']), $account['connection']), 'now a connected account');

	$site = array('from_email_address' => 'info@old.test', 'on_outcome' => WS_MAIL_SEND_HANDLER);
	pg_assert_same('smtp.new.test', ws_mail_box_waiting_properties($site, $before, $box, $route)['smtp']['host'], 'an answer the site\'s settings carried');

	pg_assert_same(null, ws_mail_box_waiting_properties(array('smtp' => array('box' => 6)) + $waiting, $before, $box, $route), 'another box\'s');
	pg_assert_same(null, ws_mail_box_waiting_properties(array('from_email_address' => 'info@old.test'), $before, $box, $route), 'the site\'s own mail');
	pg_assert_same(null, ws_mail_box_waiting_properties($moved, $before, $box, $route), 'already so');
}
