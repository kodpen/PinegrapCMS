<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page of the online withdrawal (withdraw.php): who opens an
 * order's page, its two steps, that one form makes one statement, the receipt
 * mail and its tries, the switch with its setting and System Status, and the
 * pieces a statement keeps from a return request. The stories run over SQLite
 * in tests/helpers/withdrawal_page_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');

function _withdrawal_page_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/withdrawal_page_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_withdrawal_page_who_opens_it()
{
	$run = _withdrawal_page_run();

	pg_assert_same(array('link', 'link', 'account', '', '', 'lookup', '', '', '', '', '', '', ''), $run['opened by'],
		'the link, the link with another customer signed in, the owner, another customer, nobody, the number and address proved in this session; a token as a list, a cut one, one from before the buyer was erased, another order\'s; no order, a cart, an order of no account');
	pg_assert_same(null, $run['cart'], 'a cart is no order');
	pg_assert_same(true, $run['url']);
	pg_assert_same(array(true, true, true, false, false, false), $run['receipt shown'],
		'by the link and to the owner; after a lookup only what this session stated; never another order\'s, nor to somebody the page is not open to');
	pg_assert_same('', pg_withdrawal_link_token(array('id' => 10, 'reference_code' => 'A'), ''), 'no link without a key of the site\'s own');
}

function test_withdrawal_page_lookup_tells_nothing()
{
	$run = _withdrawal_page_run();
	$none = array('order_id' => 0, 'error' => 'No order was found with this order number and e-mail address.', 'retry_after' => 0);

	pg_assert_same(array(10, 0), $run['looked up'], 'a right pair, in other capitals');
	pg_assert_same(array_fill(0, 5, $none), $run['wrong pairs'], 'a wrong number, a wrong address, a cart, no address and no number read the same');
	pg_assert_same(5, $run['failures counted']);
	pg_assert_same($run['limits'][0], $run['limits'][1], 'past the limit a right pair says nothing either');
	pg_assert_same(array(0, 60, 0), array($run['limits'][0]['order_id'], $run['limits'][0]['retry_after'], $run['limits'][2]));
	pg_assert_same(array('Own advice.', 'Too many unsuccessful lookups with this e-mail address. Please use the withdrawal link in an e-mail about your order, sign in and open your order page, or try again later.'), $run['many'],
		'the parcel link of the shipping e-mail leads to no withdrawal');
	pg_assert_contains('pg_withdrawal_lookup_many_text())', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/withdraw.php'));
}

function test_withdrawal_page_first_words()
{
	$words = array_map(function ($first) { return array($first['name'], $first['email'], $first['whole']); }, _withdrawal_page_run()['first words']);

	pg_assert_same(array(array('Zoë Weiß', 'home@example.com', true), array('', 'zoe@example.com', true), array('', '', true)), $words,
		'filled in by the link; a lookup is told no name and only the address it typed; nothing of an erased buyer');
}

function test_withdrawal_page_session()
{
	$held = pg_withdrawal_session(array('orders' => array(5 => 1000, 6 => 5000, 7 => 9999, 8 => 'x'), 'made' => array('a' => 3)), 5000);
	pg_assert_same(array('orders' => array(6 => 5000), 'made' => array('a' => 3)), $held, 'an hour, and nothing from the future');
	pg_assert_same(array('orders' => array(), 'made' => array()), pg_withdrawal_session('broken', 5000));

	for ($id = 1; $id <= 25; $id++) {
		$held = pg_withdrawal_session_with($held, 'orders', $id, 5000);
	}

	pg_assert_same(array(20, false, true), array(count($held['orders']), isset($held['orders'][5]), isset($held['orders'][25])), 'the last twenty, order ids kept');
}

function test_withdrawal_page_two_steps_make_one_statement()
{
	$run = _withdrawal_page_run();

	pg_assert_same(array(array('form', 0, false, 'name'), array('form', 0, false, 'line_exempt'), array('form', 0, false, 'lines'), 0), $run['wrong']);
	pg_assert_same(array(array('confirm', 0, false, ''), 0), $run['step one'], 'step one writes nothing');
	pg_assert_same(array(array('receipt', 1, true, ''), 1), $run['step two']);
	pg_assert_same(array(array('receipt', 1, false, null), array('receipt', 1, false, null), array('receipt', 1, false, ''), 1), $run['pressed again'],
		'at once and long after, though pieces are left; the same words from another form within a minute');
	pg_assert_same(array('form', 0, false, null), $run['back']);
	pg_assert_same(array('name' => 'Zoë Weiß', 'whole' => '0', 'note' => "Zu <groß>\nDanke", 'source' => 'link', 'language' => 'de'), $run['row']);
	pg_assert_same(array(429, 503, 422), array_map('pg_withdrawal_page_status', array('often', 'busy', 'line_left')));
}

function test_withdrawal_page_html()
{
	$run = _withdrawal_page_run();
	$form = $run['form'];

	pg_assert_contains('value="&quot;&gt;&lt;script&gt;"', $form);
	pg_assert_contains('No &lt;b&gt;', $form);
	pg_assert_contains('Mug &lt;blue&gt;', $form);
	pg_assert_contains('name="pieces[101]" value="&quot;x" min="0" max="3"', $form);
	pg_assert_contains('No right of withdrawal: Made to order or personalised', $form, 'a marked line is shown with its reason');
	pg_assert_false(strpos($form, 'pieces[102]') !== false, 'and has no box');
	pg_assert_contains('<button type="submit" name="step" value="confirm">Confirm withdrawal</button>', $run['confirm']);
	pg_assert_contains('<dd>2 × Mug &lt;blue&gt;</dd>', $run['confirm']);
	pg_assert_contains('name="pieces[102]" value=""', $run['confirm'], 'a list in a box is nothing');
	pg_assert_same(0, preg_match('/<(input|textarea)(?![^>]*type="hidden")/', $run['confirm']), 'step two is read-only');
}

function test_withdrawal_page_says_when_one_line_ends_sooner()
{
	$day = function ($text) { return 'Last day of the right of withdrawal: ' . $text; };

	pg_assert_same(array(
		array($day('Thursday, 24 December 2026'), '', $day('Tuesday, 15 December 2026')),
		array($day('Thursday, 24 December 2026'), '', ''),
		array('', '', $day('Tuesday, 15 December 2026')),
	), _withdrawal_page_run()['line days'], 'a line that ends before the date over the list, or where that has none, says its own');
}

function test_withdrawal_receipt_mail()
{
	$run = _withdrawal_page_run();
	$subject = 'Wir haben Ihren Widerruf zur Bestellung #1010 erhalten';

	pg_assert_same(true, $run['handed']);
	pg_assert_same(array(array('zoe@example.com', $subject, 'Tassen & Co', 'system', '1:given'), array('home@example.com', $subject, 'Tassen & Co', 'system', '1:order')), $run['mails'],
		'to the address given and to the order\'s own, in the language of the statement');

	foreach (array('Zoë Weiß', '1010', '1 × Mug &lt;blue&gt;', 'Zu &lt;groß&gt;<br>Danke', 'zoe@example.com', '10. Dezember 2026 um 09:01 CET (Europe/Berlin)', 'Tassen &amp; Co') as $part) {
		pg_assert_contains($part, $run['body']);
	}

	pg_assert_same(array('Thursday, 10 December 2026 at 09:01 CET (Europe/Berlin)', 'Thursday, 10 December 2026 at 09:01 UTC'), $run['time']);
	pg_assert_same(array(false, false, true), $run['stamped'], 'only when it left, to the address of the statement');
	pg_assert_same('pg_withdrawal_receipt_sent', pg_mail_outcome_handlers()['withdrawal_receipt']['function']);
}

function test_withdrawal_receipt_tried_again()
{
	$run = _withdrawal_page_run();

	pg_assert_same(array(0), $run['waits in the queue'], 'the queue has it: nothing is added');
	pg_assert_same(array(false, false, 2), $run['refused']);
	pg_assert_same(0, $run['too young']);
	pg_assert_same(array(2, 4, 0, 0), $run['tried again'], 'put into the queue once for each address, never again, and not days later');
	pg_assert_same(array(true, true, 1, 0), $run['sent at once'], 'one mail where both addresses are one');
	pg_assert_same(array(2, 0), $run['never handed over']);
	pg_assert_same(array(true, true, false, false, false), array(pg_withdrawal_receipt_due(array()), pg_withdrawal_receipt_due(array(array('status' => 'failed', 'attempts' => '0'))),
		pg_withdrawal_receipt_due(array(array('status' => 'failed', 'attempts' => '1'))), pg_withdrawal_receipt_due(array(array('status' => 'queued', 'attempts' => '0'))), pg_withdrawal_receipt_due(array(array('status' => 'suppressed', 'attempts' => '0')))));

	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_true((strpos($job, 'pg_withdrawal_receipts_run(time());') > 0) && (strpos($job, 'pg_withdrawal_receipts_run(time());') < strpos($job, "pg_job_part('mail_queue');")), 'before the pass that sends');
}

// A piece the buyer withdrew from cannot be asked back once more; the other
// way round is test_withdrawals_written().
function test_withdrawal_pieces_kept_from_a_return()
{
	$held = _withdrawal_page_run()['held'];

	pg_assert_same(array(101 => 4), $held['stated']);
	pg_assert_same(array(array(101), array(), array()), _withdrawal_page_run()['withdrawn'], 'a line a statement alone holds; once a return holds it, or without a statement, none');
	pg_assert_same(array(101 => 4), $held['its own return'], 'the return opened from a statement is about its piece');
	pg_assert_same(array(101 => 5), $held['a larger return']);
	pg_assert_same(array(101 => 5, 102 => 1), $held['another return']);
	pg_assert_same(array(101 => 2, 102 => 1), $held['refused'], 'refused statements give theirs back');
	pg_assert_same(array(array(101 => 2, 102 => 1), 1), array($held['none stated'], $held['queries']), 'one query, as before statements');
	pg_assert_same(array(101 => 2, 102 => 1), $held['before the upgrade']);
}

function test_withdrawal_online_switch()
{
	$run = _withdrawal_page_run();

	pg_assert_same(array(true, false, '', false, ''), $run['on'], 'on; no legal period, and no link then; the switch off, and no link then');
	pg_assert_same(array('on' => false, 'off in the EU' => true, 'GB' => false, 'TR' => false, 'US' => false, '' => false, 'the till alone' => false, 'a checkout, no order yet' => true), $run['wanted']);
	pg_assert_same(array('', '', ''), array(pg_withdrawal_online_problem(false, 0), pg_withdrawal_online_problem(true, 14), pg_withdrawal_online_problem(true, 7)));
	pg_assert_contains('legal return period', pg_withdrawal_online_problem(true, 0));
	pg_assert_contains('https://shop.example.test/pinegrap/withdraw.php', $run['terms']);
	pg_assert_contains('"Confirm withdrawal"', $run['terms']);
}

// The words of Directive (EU) 2023/2673 in each language version, as the
// Publications Office serves it (CELEX 32023L2673, art. 11a).
function test_withdrawal_labels_are_the_directives()
{
	foreach (array(
		'de' => array('Vertrag widerrufen', 'Widerruf bestätigen'),
		'es' => array('Desistir del contrato aquí', 'Confirmar desistimiento'),
		'fr' => array('Renoncer au contrat ici', 'Confirmer la rétractation'),
	) as $language => $words) {
		$map = pg_lang_map($language);
		pg_assert_same($words, array($map['Withdraw from contract here'] ?? null, $map['Confirm withdrawal'] ?? null), $language);
	}
}

function test_withdrawal_page_print_button_needs_scripts()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');

	pg_assert_contains('<noscript><style>.pg-withdraw-print { display: none; }</style></noscript>', $source, 'without scripts the button would do nothing');
	pg_assert_contains('<div class="pg-withdraw-buttons pg-withdraw-print"><button type="button" onclick="window.print()">', $source);
}

function test_withdrawal_page_is_registered()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/withdraw.php');

	foreach (array("'Cache-Control: private, no-store'", "'X-Robots-Tag: noindex, nofollow'", "'Referrer-Policy: no-referrer'", 'pg_post_body_discarded()', 'pg_request_single_values(', 'hash_equals($session_token', 'pg_guest_order_lookup(', "if (!pg_withdrawal_online_on()) {\n    output_error(lang('This page is not available.'), 404);") as $needle) {
		pg_assert_contains($needle, str_replace("\r\n", "\n", $page));
	}

	pg_assert_true(in_array('withdraw.php', waf_sensitive_scripts(), true), 'rate limited as a token page');
	pg_assert_true(in_array('withdraw.php', pg_tr_visitor_scripts(), true), 'it keeps the visitor\'s language');
	pg_assert_contains('pg_guest_order_lookup($number_typed, $email_typed)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/track_shipment.php'), 'one door and one count for both pages');
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'withdrawal') !== false, 'loaded where it is used');
}
