<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in sending Workspace mail (mail_send.php): an
 * address pasted with its name, a file that cannot be read when the mail
 * leaves, and a mailbox switched off before a waiting mail leaves.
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

function test_workspace_mail_send_hunt_address_with_name()
{
	pg_assert_same(array('ali@example.com'), ws_mail_send_addresses('Ali Veli <ali@example.com>'), 'a name before the address');
	pg_assert_same(array('ali@example.com', 'can@example.com', 'b@example.com'),
		ws_mail_send_addresses('"Veli, Ali" <Ali@example.com>, Can <can@example.com>; b@example.com'), 'a quoted name with a comma, and a plain one');
	pg_assert_same(array('a@example.com', 'b@example.com'), ws_mail_send_addresses('a@example.com b@example.com'), 'spaces still separate plain addresses');
	pg_assert_same(array('ali@example.com'), ws_mail_send_addresses(array('Ali <ali@example.com>')), 'a list entry with a name');

	$input = ws_mail_send_input(array('to' => 'Ali Veli <ali@example.com>', 'cc' => 'Can Er <can@example.com>', 'subject' => 'S', 'text' => 'Hello'));
	pg_assert_true($input['ok'], 'the mail is taken');
	pg_assert_same(array('ali@example.com'), $input['to'], 'To is the address');
	pg_assert_same(array('can@example.com'), $input['cc'], 'Cc is the address');
}

function test_workspace_mail_send_hunt_unreadable_file_stops_the_mail()
{
	$rows = array(
		array('file_id' => 4, 'file_name' => 'invoice.pdf', 'name' => 'invoice-4.pdf'),
		array('file_id' => 5, 'file_name' => '', 'name' => 'photo.jpg'),
		array('file_id' => 6, 'file_name' => 'gone.pdf', 'name' => null),
	);
	$copy = function ($id) {
		return ($id === 4) ? '/tmp/invoice-4.pdf' : '';
	};
	$found = ws_mail_send_attachments($rows, $copy);
	pg_assert_same(array(array('path' => '/tmp/invoice-4.pdf', 'name' => 'invoice.pdf')), $found['attachments'], 'the file that can be read');
	pg_assert_same(array('photo.jpg', 'gone.pdf'), $found['missing'], 'one whose bytes cannot be read, one whose Files row is gone');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_send.php');
	pg_assert_contains('LEFT JOIN files f ON f.id = m.file_id', $source, 'a file deleted from Files is still counted');
	pg_assert_contains("if (\$files['missing']) {", $source, 'a missing file fails the send rather than dropping the file');
	pg_assert_contains("'file_unreadable'", $source, 'with its own reason');
}

function test_workspace_mail_send_hunt_box_switched_off_sends_nothing()
{
	pg_assert_false(ws_mail_send_box_on(null), 'a deleted mailbox');
	pg_assert_false(ws_mail_send_box_on(array('id' => 3, 'enabled' => 0)), 'a mailbox switched off');
	pg_assert_true(ws_mail_send_box_on(array('id' => 3, 'enabled' => 1)), 'an open mailbox');
	pg_assert_same(ws_mail_reply_error_text('no_box'), ws_mail_send_error_text('box_off'), 'the reason an answer gives');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_send.php');
	$dispatch = substr($source, strpos($source, 'function ws_mail_send_dispatch('), 1200);
	pg_assert_contains("if (!ws_mail_send_box_on(\$box)) {", $dispatch, 'Send later, Undo send and Send again leave only from an open mailbox');
	$resend = substr($source, strpos($source, 'function ws_mail_resend('));
	pg_assert_true(strpos($resend, "return \$refuse('box_off');") < strpos($resend, "SET send_state = 'queued'"), 'Send again is refused before the mail is queued again');
}

// The customer's address refused while a colleague in copy took the mail: the
// row left for the job, and Send again, pass the colleague by.
function test_workspace_mail_send_hunt_copy_that_arrived_is_not_sent_again()
{
	require_once PG_FUNCTIONS_DIR . '/includes/mail/recipients.php';

	$properties = array('to' => array('customer@example.com'), 'cc' => array('colleague@example.com'));

	pg_mail_last_delivered(array('colleague@example.com'));
	$left = pg_mail_kept_with_delivered($properties);
	pg_mail_last_delivered(array());

	pg_assert_same($left, ws_mail_send_passing_by($properties, (string) pg_mail_properties_encode($left)), 'Send again reads who has it from the row before');
	pg_assert_same($properties, ws_mail_send_passing_by($properties, (string) pg_mail_properties_encode($properties)), 'nobody has it');
	pg_assert_same($properties, ws_mail_send_passing_by($properties, ''), 'no row before');

	$dispatch = pg_test_function_source('ws_mail_send_dispatch');
	pg_assert_contains('ws_mail_send_passing_by($properties,', $dispatch);
	pg_assert_contains('$leave(pg_mail_kept_with_delivered($properties), pg_mail_now_failed_state(', $dispatch);
}
