<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the IMAP client's limit on one command's whole response
 * (includes/fn/imap_client.php): every line and literal counted, refused
 * before a literal past it is read, a fresh allowance per command.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/imap_client.php');

// A greeted session whose server says $text after its greeting.
function imap_client_hunt_session($text)
{
	$in = fopen('php://memory', 'w+b');
	fwrite($in, "* OK ready\r\n" . $text);
	rewind($in);
	$out = fopen('php://memory', 'w+b');
	$session = pg_imap_session($in, $out);
	pg_imap_greeting($session);

	return $session;
}

function test_imap_client_hunt_response_limit()
{
	pg_assert_true(PG_IMAP_MAX_RESPONSE >= PG_IMAP_MAX_LITERAL + PG_IMAP_MAX_LINE, 'one mail at the literal limit and its line fit');

	// A response that already brought nearly all it may: the next literal
	// is refused before a byte of it is read.
	$session = imap_client_hunt_session("* 1 FETCH (UID 5 BODY[] {20}\r\n" . str_repeat('x', 20) . ")\r\nA0001 OK done\r\n");
	$session['read'] = PG_IMAP_MAX_RESPONSE - 40;
	pg_assert_same(null, pg_imap_read_line($session));
	pg_assert_same('protocol', $session['error']);
	pg_assert_same('Response too large.', $session['detail']);

	// Lines count too.
	$session = imap_client_hunt_session("* 1 EXISTS\r\n");
	$session['read'] = PG_IMAP_MAX_RESPONSE;
	pg_assert_same(null, pg_imap_read_line($session));
	pg_assert_same('protocol', $session['error']);

	// Every command starts with its own allowance.
	$session = imap_client_hunt_session("* 1 FETCH (UID 5 BODY[] {3}\r\nabc)\r\nA0001 OK done\r\n");
	$session['read'] = PG_IMAP_MAX_RESPONSE;
	$fetched = pg_imap_uid_fetch($session, array(5), '(UID BODY.PEEK[])');
	pg_assert_same('', $session['error']);
	pg_assert_same('abc', $fetched[5]['BODY[]']);
	pg_assert_true($session['read'] < 100, 'what the command read is counted');
}
