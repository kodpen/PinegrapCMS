<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the position a mailbox read keeps (includes/workspace/
 * mail_fetch.php): a fresh position without the server's UIDNEXT, mail taken
 * but not marked when the session broke, and no download started with too
 * little of the budget left.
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

function test_workspace_mail_fetch_hunt_position_without_uidnext()
{
	pg_assert_false(ws_mail_fetch_position_known(true, array(), 0), 'a fresh read that found nothing and has no UIDNEXT stores no position');
	pg_assert_true(ws_mail_fetch_position_known(true, array(), 50), 'with UIDNEXT it starts at the newest mail');
	pg_assert_true(ws_mail_fetch_position_known(true, array(9 => 'done'), 0), 'found mail gives the position');
	pg_assert_true(ws_mail_fetch_position_known(false, array(), 0), 'a running position stays');
}

function test_workspace_mail_fetch_hunt_unmarked_mail_read_again()
{
	$outcomes = array(41 => 'done', 42 => 'done', 43 => 'done', 44 => 'waiting');

	pg_assert_same($outcomes, ws_mail_fetch_unmarked($outcomes, array(41, 42, 43), true), 'marked: nothing changes');

	$broken = ws_mail_fetch_unmarked($outcomes, array(42, 43), false);
	pg_assert_same(array(41 => 'done', 42 => 'waiting', 43 => 'waiting', 44 => 'waiting'), $broken);
	pg_assert_same(41, ws_mail_fetch_cursor(40, false, 50, $broken), 'the position stops before the first mail not marked');

	// A large mail is finished without being taken: it is passed as before.
	$large = ws_mail_fetch_unmarked(array(41 => 'done', 42 => 'done'), array(42), false);
	pg_assert_same(41, ws_mail_fetch_cursor(40, false, 50, $large));
	pg_assert_same(40, ws_mail_fetch_cursor(0, true, 50, ws_mail_fetch_unmarked(array(41 => 'done'), array(41), false)), 'a fresh position too');
}

function test_workspace_mail_fetch_hunt_no_download_without_time()
{
	$head = array('UID' => 7, 'RFC822.SIZE' => 1000);

	pg_assert_same('download', ws_mail_fetch_step($head, false, 'a@example.com', array(), 0), 'no clock given');
	pg_assert_same('download', ws_mail_fetch_step($head, false, 'a@example.com', array(), 0, 10.0));
	pg_assert_same('end', ws_mail_fetch_step($head, false, 'a@example.com', array(), 0, WS_MAIL_FETCH_KEEP - 0.5), 'too little time left');
	pg_assert_same('known', ws_mail_fetch_step($head, true, 'a@example.com', array(), 0, 0.5), 'known mail needs no download and is still taken');
	pg_assert_same('large', ws_mail_fetch_step(array('UID' => 7, 'RFC822.SIZE' => WS_MAIL_FETCH_MAX_BYTES + 1), false, '', array(), 0, 0.5));
}
