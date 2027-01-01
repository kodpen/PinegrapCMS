<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the buyer's side of the proofs of order lines: who opens
 * proof.php and a proof's file, what the page says in each state, the answer
 * and the mails (includes/fn/order_proofs_buyer.php, order_proofs_mail.php).
 * The stories run over SQLite in tests/helpers/order_proofs_buyer_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');

function _order_proofs_buyer_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_proofs_buyer_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_order_proofs_buyer_who_opens_the_page()
{
	$run = _order_proofs_buyer_run();

	pg_assert_same(array(
		'link', 'link', 'owner', '', 'sign_in', 'sign_in', '', '', '', '', 'cancelled', '', 'owner', 'sign_in',
	), $run['opened by'], 'the link, the link with another customer signed in, the owner, another customer, nobody, a line that is not there; a foreign, a cut and a broken link, a link of a line gone; a cancelled order by its link, by a wrong one and by its owner; a guest\'s order without a link');
}

function test_order_proofs_buyer_page_of_an_open_version()
{
	$run = _order_proofs_buyer_run();

	pg_assert_contains('The shop has not sent a proof yet.', $run['nothing sent']);
	pg_assert_false(strpos($run['nothing sent'], '<form') !== false);

	$html = $run['page sent'];
	pg_assert_contains('<strong>1010</strong><br><strong>Ring &lt;gold&gt;</strong>', $html, 'the order and the product, escaped');
	pg_assert_contains('src="/ring%20one.png"', $html, 'a picture as a picture');
	pg_assert_contains('See the &quot;A&quot;<br />' . "\n" . '&lt;b&gt;', $html, 'the note, its lines kept');
	pg_assert_contains('name="answer" value="approved"', $html);
	pg_assert_contains('name="answer" value="changes"', $html);
	pg_assert_true(strpos($html, 'value="" hidden') < strpos($html, 'value="approved"'), 'the Enter key presses neither');
	pg_assert_false(strpos($html, 'Earlier versions') !== false);

	pg_assert_contains('<iframe class="pg-proof-pdf" src="/ring-2.pdf"', $run['second'][3], 'a PDF in the viewer');
	pg_assert_contains('Open the file', $run['second'][3], 'and as a link, for a phone');
	pg_assert_contains('<a href="/ring.ai" download>', $run['page download'], 'anything else as a download');
}

function test_order_proofs_buyer_answers()
{
	$run = _order_proofs_buyer_run();

	pg_assert_same(array('name', 'words', 'answer', 'gone', 'gone', 0), $run['refused'], 'no name, changes without words, no answer, a version of another line, none; and no mail');
	pg_assert_same(array('ok', 'ok', 'answered', 0), array($run['changes'][0], $run['changes'][2], $run['changes'][3], $run['changes'][4]), 'the same answer twice is no fault and is told once, somebody else\'s is refused');
	pg_assert_same('newer', $run['second'][2], 'a version replaced meanwhile');
	pg_assert_same(array('ok', 100, 'ok'), array_slice($run['approved'], 0, 3), 'a very long name is cut, and the same one sent again is the same answer');

	pg_assert_contains('no longer there', $run['file gone'][0]);
	pg_assert_false(strpos($run['file gone'][0], '<form') !== false, 'nobody approves what they cannot see');
	pg_assert_same('gone', $run['file gone'][1]);
	pg_assert_same(array('ok', 'approved'), $run['mail fails'], 'an answer stands though its mail does not go');
}

function test_order_proofs_buyer_page_after_the_answer()
{
	$run = _order_proofs_buyer_run();

	pg_assert_contains('You asked for changes.', $run['page changes']);
	pg_assert_contains('Another typeface', $run['page changes']);
	pg_assert_false(strpos($run['page changes'], '<form') !== false);

	pg_assert_contains('There is a newer version of this proof', $run['second'][3], 'a link of the first version');
	pg_assert_false($run['second'][4], 'not for the version the link was sent for');

	$html = $run['page approved'];
	pg_assert_contains('This proof is approved.', $html);
	pg_assert_false(strpos($html, '<form') !== false);
	pg_assert_true(strpos($html, 'Version 2') < strpos($html, 'Earlier versions'), 'the earlier ones under it');
	pg_assert_contains('Another typeface', $html, 'with what was asked for');
}

// A piece that left without its proof promises the buyer none.
function test_order_proofs_buyer_goods_that_left_wait_for_no_proof()
{
	pg_assert_same(array(array('A proof is to be sent'), array('Closed')), _order_proofs_buyer_run()['sent without one']);
}

// Each line has a mail and a page of its own: of several lines of one product
// they say which one they are about.
function test_order_proofs_buyer_lines_of_one_product()
{
	list($mail, $page, $names) = _order_proofs_buyer_run()['alike'];

	pg_assert_contains('Ring &lt;gold&gt; (Name: Ann)', $mail);
	pg_assert_contains('Ring &lt;gold&gt; (Name: &lt;Ben&gt;)', $page);
	pg_assert_same(array('Ring <gold> (Name: Ann)', 'Ring <gold> (Name: <Ben>)'), array_slice($names, 0, 2), 'the order page');
}

function test_order_proofs_buyer_mails()
{
	$run = _order_proofs_buyer_run();
	list($to, $subject, $body, $source, $queued) = $run['mail sent'][1][0];

	pg_assert_same(array(true, 1, 'ada@example.test', 'Your proof is ready: order #1010', 'order:10', true), array($run['mail sent'][0], count($run['mail sent'][1]), $to, $subject, $source, $queued));
	pg_assert_same(1, preg_match('~href="https://shop\.example\.test/pinegrap/proof\.php\?line=101&amp;token=[0-9a-f]{64}&amp;version=1&amp;pg_lang=de"~', $body), 'the signed link, in the order\'s language');
	pg_assert_contains('Ring &lt;gold&gt;', $body);
	pg_assert_same('A new version of your proof: order #1010', $run['second'][1]);

	pg_assert_same(array('orders@example.test', 'engraver@example.test'), array_column($run['changes'][1], 0), 'the addresses of the order\'s receipt copies');
	pg_assert_same('Changes asked for in a proof: order #1010', $run['changes'][1][0][1]);
	pg_assert_contains('Another typeface', $run['changes'][1][0][2]);
	pg_assert_contains('/pinegrap/view_order.php?id=10"', $run['changes'][1][0][2]);
	pg_assert_false(strpos($run['changes'][1][0][2], 'token=') !== false, 'the shop gets no link of the buyer');
	pg_assert_same('Proof approved: order #1010', $run['approved'][3][0][1]);

	pg_assert_false($run['not approved for them'], 'not while it waits');
	pg_assert_same(array(true, 'ada@example.test', 'Your proof was approved for you: order #1010'), array($run['approved for them'][0], $run['approved for them'][1][0][0], $run['approved for them'][1][0][1]));
	pg_assert_contains('By phone', $run['approved for them'][1][0][2]);

	pg_assert_same(array(false, array(), 'No e-mail went to the buyer, as the order has no e-mail address: tell them yourself.'), $run['no address']);
	pg_assert_same(array('', 'A new version of your proof: order #1010', '', 'Your proof was approved for you: order #1010', 'No e-mail went to the buyer: tell them yourself.'), $run['told'],
		'the panel mails what was sent and what was approved, and says when nothing went');
	pg_assert_same(array('cancelled', false, 'cancelled'), $run['cancelled'], 'the link, the mail and the answer end with the order');
}

function test_order_proofs_buyer_pages_of_a_cancelled_order()
{
	$closed = _order_proofs_buyer_run()['closed'];

	pg_assert_same(array('Closed', 'Changes asked for in the proof', 'Proof approved', 'Closed'), $closed['labels'], 'nothing waits any more');
	pg_assert_same(array('sent', 'changes', 'approved', 'to_send'), $closed['states'], 'the states stay as they are');
	pg_assert_false(strpos($closed['classic'], 'Look at the proof and answer') !== false, 'no answer is asked for');
	pg_assert_contains('See the proof', $closed['classic']);

	foreach ($closed['pages'] as $html) {
		pg_assert_same(1, substr_count($html, 'The order is cancelled, so its proofs are closed.'));

		foreach (array('<form', 'Your piece is made', 'The shop sends you a new version', 'You get an e-mail') as $promise) {
			pg_assert_false(strpos($html, $promise) !== false, $promise);
		}
	}

	pg_assert_contains('Words', $closed['pages'][1], 'what was written stays to be read');
}

function test_order_proofs_buyer_line_given_back()
{
	$back = _order_proofs_buyer_run()['given back'];

	pg_assert_same(array('Closed', 'Changes asked for in the proof', 'Proof approved', 'A proof is to be sent'), $back['labels'], 'the other line of the order still waits');
	pg_assert_same('link', $back['link'], 'the proof stays to be read');
	pg_assert_same(array('given_back', 'given_back', 'given_back'), $back['refused'], 'the buyer\'s answer, the shop\'s for them, a new version');
	pg_assert_same(array(array(), array()), $back['told'], 'nothing is announced or mailed');
	pg_assert_same(array(false, true), $back['can answer'], 'over the storefront API; the same line not refunded');

	foreach ($back['pages'] as $html) {
		pg_assert_same(1, substr_count($html, 'This item was refunded in full, so its proofs are closed.'));
		pg_assert_false((strpos($html, '<form') !== false) || (strpos($html, 'Your piece is made') !== false) || (strpos($html, 'The shop sends you') !== false));
	}
}

function test_order_proofs_buyer_booking_over()
{
	$run = _order_proofs_buyer_run();
	$words = 'The booking of this order was cancelled or has ended, so its proofs are closed.';
	$ahead = $run['booking']['ahead'];

	pg_assert_same('Waiting for proof approval', $ahead['labels'][0], 'a booking ahead asks as before');
	pg_assert_same(array(true, 'link'), array($ahead['can answer'], $ahead['link']));
	pg_assert_contains('Look at the proof and answer', $ahead['classic']);
	pg_assert_contains('<form', $ahead['pages'][0]);
	pg_assert_false(strpos(implode($ahead['pages']), $words) !== false);

	foreach (array('cancelled', 'no show', 'done', 'past') as $word) {
		$over = $run['booking'][$word];
		pg_assert_same(array('Closed', 'Changes asked for in the proof', 'Proof approved', 'Closed'), $over['labels'], $word);
		pg_assert_same(array(false, false, false, false), $over['waits'], $word);
		pg_assert_same(array(false, 'link'), array($over['can answer'], $over['link']), $word . ': no answer over the storefront API; the link still opens the page');
		pg_assert_false(strpos($over['classic'], 'Look at the proof and answer') !== false, $word);
		pg_assert_contains('See the proof', $over['classic'], $word);
		pg_assert_same(array('booking_over', 'booking_over', 'booking_over'), $over['refused'], $word . ': the buyer\'s answer, the shop\'s for them, a new version');

		foreach ($over['pages'] as $html) {
			pg_assert_same(1, substr_count($html, $words), $word);

			foreach (array('<form', 'Your piece is made', 'The shop sends you a new version', 'You get an e-mail') as $promise) {
				pg_assert_false(strpos($html, $promise) !== false, $word . ': ' . $promise);
			}
		}

		pg_assert_contains('ring%20one.png', $over['pages'][0], $word . ': the file stays to be read');
		pg_assert_contains('Words', $over['pages'][1], $word . ': and the words');
	}

	pg_assert_same(array(array(), array(), 'sent'), $run['booking told'], 'nothing is announced, mailed or written');
	pg_assert_same(1, substr_count($run['booking and refunded'], 'This item was refunded in full'), 'the line\'s own reason first, and once, though an answer was refused with it');
	pg_assert_false(strpos($run['booking and refunded'], $words) !== false);
}

function test_order_proofs_buyer_answer_rings_the_bell()
{
	pg_assert_same(array('1010 changes'), _order_proofs_buyer_run()['bell'], 'once, though the same answer came twice and another was refused');

	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
	$short = function ($answer) { return pg_notification_display(array('action' => 'order_proof', 'title' => '1010', 'order_id' => '10', 'order_total' => $answer))['short']; };
	$said = function ($string) { return lang(array('string' => $string, 'vars' => array('1010'))); };
	pg_assert_same(array($said('Proof to send #{var:1}'), $said('Proof approved #{var:1}'), $said('Proof to change #{var:1}')), array_map($short, array('', 'approved', 'changes')));
}

function test_order_proofs_buyer_reminder()
{
	$run = _order_proofs_buyer_run();
	$none = array(0, 0);

	pg_assert_same(array($none, $none, $none, $none, $none, $none, $none, array(0, 0)), $run['reminder held'],
		'a second too early, at night, in the evening, with the shop off, without a key of the site, with 0 days, with 0 reminders: nothing goes and nothing is counted');
	pg_assert_same(array(1, true, array(0, 0)), array($run['reminder'][0], $run['reminder'][2], $run['reminder'][3]), 'one reminder, counted; the buyer without an address is passed over');
	list($to, $subject, $body) = $run['reminder'][1][0];
	pg_assert_same(array('eve@example.test', 'Your proof waits for your answer: order #1013'), array($to, $subject));
	pg_assert_contains('&amp;pg_lang=de"', $body, 'in the order\'s language');
	pg_assert_contains('On 2026-06-12 we sent you the proof of Ring &lt;gold&gt;', $body);
	pg_assert_same(array($none, $none, array(1, 1), $none, 2), $run['reminder again'], 'the next one the set days later, and two at most');
	pg_assert_same(array(true, false), $run['reminder two runs'], 'of two runs that read the same row one sends');
	pg_assert_same(array('answer' => $none, 'replaced' => $none, 'shipped' => $none, 'cancelled' => $none), $run['reminder ends']);
	pg_assert_same(array(array(25, 25), array(25, 25), array(20, 20), $none), $run['reminder many'], 'the old ones a few a run, past a batch without addresses');
}

function test_order_proofs_reminder_settings()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_reminder.php');

	$read = function ($stored) { return array(pg_order_proof_reminder_value('order_proof_reminder_days', $stored), pg_order_proof_reminder_value('order_proof_reminder_times', $stored)); };
	pg_assert_same(array(array(3, 2), array(0, 0), array(5, 5), array(365, 10), array(3, 2)), array_map($read, array('', '0', '5', '9999', '-1')), 'the first values, a kept 0, the largest');

	$check = pg_order_proof_reminder_settings_check(array('order_proof_reminder_days' => ' 07 ', 'order_proof_reminder_times' => '0'));
	pg_assert_same(array('errors' => array(), 'rows' => array('order_proof_reminder_days' => '7', 'order_proof_reminder_times' => '0')), $check);

	foreach (array('', ' ', '-1', '1.5', '366', 'x', array('3')) as $value) {
		$check = pg_order_proof_reminder_settings_check(array('order_proof_reminder_days' => $value, 'order_proof_reminder_times' => '1'));
		pg_assert_same(array('order_proof_reminder_days'), array_keys($check['errors']), 'refused: ' . json_encode($value));
	}

	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');
	pg_assert_true(strpos($save, 'pg_order_proof_reminder_settings_check($_POST)') < strpos($save, 'pg_config_text_save($order_proof_reminder_name'), 'checked before anything is written');
	pg_assert_contains("pg_order_proof_reminders_run(time());", pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php'));
}

function test_order_proofs_buyer_classic_order_view()
{
	$run = _order_proofs_buyer_run();

	pg_assert_same(array(
		array(101, 3, true, 'approved', true, false),
		array(101, 2, false, 'approved', false, false),
		array(101, 1, false, 'replaced', false, false),
		array(102, 0, true, 'to_send', false, false),
	), $run['rows'], 'line by line, the newest first; only it leads to the page, by the account and not by the signed link');
	pg_assert_contains('Replaced by a newer version', $run['classic'][0]);
	pg_assert_contains('A proof is to be sent', $run['classic'][0]);
	pg_assert_same('', $run['classic'][1], 'an order without proofs');

	$view = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_same(2, substr_count($view, '. $output_proofs . $output_returns'), 'the system and the custom layout');
}

function test_order_proofs_buyer_file()
{
	$run = _order_proofs_buyer_run();

	pg_assert_same(array(array(1, 2), 9, true, false, false, false, false, false, true, false, true, true), $run['file'],
		'the link in the session; not once the order is cancelled, not another line\'s link, not a wrong one, not a broken session, not without a key; the owner of a cancelled order; not another customer; staff who manage orders; the visitor who has just placed it');
	pg_assert_same(array(20, false, 'again', 't25'), $run['session'], 'the last twenty lines');
	pg_assert_same(array('picture', 'pdf', 'download', 'download', ''), array_map('pg_order_proof_file_kind', array('a.JPG', 'b.pdf', 'c.svg', 'noending', '')));
}

function test_order_proofs_buyer_page_is_registered()
{
	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/proof.php');

	foreach (array("'Cache-Control: private, no-store'", "'X-Robots-Tag: noindex, nofollow'", "'Referrer-Policy: no-referrer'", 'pg_post_body_discarded()', 'pg_request_single_values(', 'hash_equals($session_token') as $needle) {
		pg_assert_contains($needle, $page);
	}

	pg_assert_true(in_array('proof.php', waf_sensitive_scripts(), true), 'rate limited as a token page');
	pg_assert_true(in_array('proof.php', pg_tr_visitor_scripts(), true), 'it keeps the visitor\'s language');
	pg_assert_contains("case 'order_proof':", pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php'), 'a refused file is answered');
}
