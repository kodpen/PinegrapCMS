<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in reading and answering Workspace mailboxes
 * (includes/workspace/mail_fetch.php, mail_reply.php, mail_settings.php and
 * the IMAP client includes/fn/imap_client.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_fetch.php');

// A greeted session whose server says $lines after its greeting; the second
// value is the stream the client wrote to.
function workspace_mail_imap_hunt_session($greeting, $lines)
{
	$in = fopen('php://memory', 'w+b');
	fwrite($in, implode("\r\n", array_merge(array($greeting), $lines)) . "\r\n");
	rewind($in);
	$out = fopen('php://memory', 'w+b');
	$session = pg_imap_session($in, $out);
	pg_imap_greeting($session);

	return array($session, $out);
}

function workspace_mail_imap_hunt_sent($out)
{
	rewind($out);

	return stream_get_contents($out);
}

function test_workspace_mail_imap_hunt_move_refused_is_the_runs_error()
{
	// A move folder that is not on the server: the server refuses the move,
	// the mail stays in the inbox, and the run said nothing before.
	list($session, $out) = workspace_mail_imap_hunt_session('* OK [CAPABILITY IMAP4rev1 MOVE] ready', array(
		'A0001 NO [TRYCREATE] Mailbox does not exist',
	));
	pg_assert_same('move_folder', ws_mail_fetch_after($session, 'move', 'Procesed', array(7, 8)), 'a refused move is the error');
	pg_assert_same('', $session['error'], 'the session stays usable for the Sent folder');
	pg_assert_same("A0001 UID MOVE 7:8 \"Procesed\"\r\n", workspace_mail_imap_hunt_sent($out));

	list($session) = workspace_mail_imap_hunt_session('* OK [CAPABILITY IMAP4rev1 MOVE] ready', array('A0001 OK moved'));
	pg_assert_same('', ws_mail_fetch_after($session, 'move', 'Processed', array(7)), 'a move done');

	list($session, $out) = workspace_mail_imap_hunt_session('* OK [CAPABILITY IMAP4rev1] ready', array('A0001 OK stored'));
	pg_assert_same('', ws_mail_fetch_after($session, 'seen', '', array(9)), 'marked read');
	pg_assert_same("A0001 UID STORE 9 +FLAGS.SILENT (\\Seen)\r\n", workspace_mail_imap_hunt_sent($out));

	list($session, $out) = workspace_mail_imap_hunt_session('* OK ready', array());
	pg_assert_same('', ws_mail_fetch_after($session, 'move', 'Processed', array()), 'nothing taken, nothing sent');
	pg_assert_same('', workspace_mail_imap_hunt_sent($out));
}

function test_workspace_mail_imap_hunt_bounce_read_again_is_not_counted_again()
{
	// A box that reads bounces read the same soft report again behind a held
	// mail every minute; each record counted one more soft bounce until the
	// customer's address was blocked.
	$dsn = array('kind' => 'soft', 'original_id' => 'pg.c7.abc@example.com');
	pg_assert_true(ws_mail_fetch_bounce_known(array('kind' => 'soft', 'message_id' => 'pg.c7.abc@example.com'), $dsn), 'the record already holds this report');
	pg_assert_false(ws_mail_fetch_bounce_known(array('kind' => 'soft', 'message_id' => 'pg.c8.def@example.com'), $dsn), 'another returned message counts');
	pg_assert_false(ws_mail_fetch_bounce_known(array('kind' => 'hard', 'message_id' => 'pg.c7.abc@example.com'), $dsn), 'another kind counts');
	pg_assert_false(ws_mail_fetch_bounce_known(null, $dsn), 'no record yet');
	pg_assert_false(ws_mail_fetch_bounce_known(array('kind' => 'soft', 'message_id' => ''), array('kind' => 'soft', 'original_id' => '')), 'a report naming no message is never taken for another');
	pg_assert_true(ws_mail_fetch_bounce_known(array('kind' => 'hard', 'message_id' => str_repeat('a', 255)), array('kind' => 'hard', 'original_id' => str_repeat('a', 300))), 'a long id as its column keeps it');
}

function test_workspace_mail_imap_hunt_held_sender_is_not_downloaded_again()
{
	// One sender over the hourly limit: each of its mails was downloaded and
	// held, so 25 of them spent the run and the mail behind them waited.
	$head = array('UID' => 7, 'RFC822.SIZE' => 2048);
	$held = array('flood@example.com' => true);
	pg_assert_same('held', ws_mail_fetch_step($head, false, 'flood@example.com', $held, 3), 'a held sender\'s next mail waits without a download');
	pg_assert_same('held', ws_mail_fetch_step($head, false, 'flood@example.com', $held, WS_MAIL_FETCH_MAX), 'and spends none of the run');
	pg_assert_same('download', ws_mail_fetch_step($head, false, 'someone@example.com', $held, 3), 'another sender is downloaded');
	pg_assert_same('download', ws_mail_fetch_step($head, false, '', $held, 3), 'no sender in the headers: downloaded');
	pg_assert_same('end', ws_mail_fetch_step($head, false, 'someone@example.com', $held, WS_MAIL_FETCH_MAX), 'the run\'s downloads spent');
	pg_assert_same('known', ws_mail_fetch_step($head, true, 'flood@example.com', $held, 3), 'a mail already in the box is still marked');
	pg_assert_same('large', ws_mail_fetch_step(array('UID' => 7, 'RFC822.SIZE' => WS_MAIL_FETCH_MAX_BYTES + 1), false, '', array(), 0), 'over the limit');
	pg_assert_same('gone', ws_mail_fetch_step(null, false, '', array(), 0), 'gone between the search and the fetch');

	pg_assert_same(array('message_id' => 'a.1@example.com', 'from' => 'flood@example.com', 'date' => 0),
		ws_mail_fetch_head("Message-ID: <a.1@example.com>\r\nFrom: \"Flood\" <Flood@Example.com>\r\n"), 'the sender as the ingest counts it');
	pg_assert_same(array('message_id' => '', 'from' => '', 'date' => 0), ws_mail_fetch_head("\r\n"), 'none');
}

// A box whose server, account or folder changed reads by date from the day
// before its last good read, whatever number the new folder has.
function test_workspace_mail_imap_hunt_dropped_position_plan()
{
	$added = gmmktime(10, 0, 0, 10, 28, 2026);
	$box = array('uidvalidity' => 0, 'last_uid' => 0, 'created_at' => $added, 'ok_at' => gmmktime(9, 0, 0, 11, 5, 2026));

	pg_assert_same(array('reset' => true, 'criteria' => 'UNDELETED SINCE 4-Nov-2026'), ws_mail_fetch_plan($box, array('uidvalidity' => 1700)),
		'a dropped position after a good read: from the day before it');
	pg_assert_same(array('reset' => true, 'criteria' => 'UNDELETED SINCE 27-Oct-2026'), ws_mail_fetch_plan(array_merge($box, array('ok_at' => 0)), array('uidvalidity' => 1700)),
		'never read well: from the day before the box was added');
}

function test_workspace_mail_imap_hunt_position_resets_on_save()
{
	$before = array('host' => 'imap.example.com', 'user' => 'support@example.com', 'connection_id' => 0, 'folder' => 'INBOX');

	pg_assert_true(!ws_mail_box_position_resets($before, $before), 'nothing that is read changed: the position stays');
	pg_assert_true(!ws_mail_box_position_resets($before, array_merge($before, array('host' => 'IMAP.Example.com'))), 'the same server in capitals');
	pg_assert_true(!ws_mail_box_position_resets($before, array_merge($before, array('connection_id' => '0'))), 'the same account as a string');
	pg_assert_true(ws_mail_box_position_resets($before, array_merge($before, array('host' => 'mail.example.net'))), 'another server');
	pg_assert_true(ws_mail_box_position_resets($before, array_merge($before, array('user' => 'sales@example.com'))), 'another sign-in user');
	pg_assert_true(ws_mail_box_position_resets($before, array_merge($before, array('connection_id' => 7))), 'a connected account now');
	pg_assert_true(ws_mail_box_position_resets($before, array_merge($before, array('folder' => 'Support'))), 'another folder');
	pg_assert_true(ws_mail_box_position_resets(array(), $before), 'a stored box with no settings');
}
