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
