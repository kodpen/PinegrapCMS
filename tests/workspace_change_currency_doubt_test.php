<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line "You wrote 400 TL; this sets ₺4.00" on a proposed
 * change's card (includes/workspace/change_currency_doubt.php): when it is
 * said, on which cards, and that the assistant's tools say the same. The
 * shop is US dollars with Turkish lira at 51.604 and euros at 0.9.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A line where the check gives up: a share that is a hundredth.
define('CHANGE_CURRENCY_DOUBT_LINE', 'Take 99% off PG-TEST-MUG, it costs 400 TL');

function change_currency_doubt_run($ask)
{
	$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_currency_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1');
	$read = json_decode($said, true);
	pg_assert_true(is_array($read), 'the run answers: ' . substr($said, 0, 300));

	return (array) $read;
}

/** Kept rows and the request they came from: the line of each. */
function change_currency_doubt_lines($rows, $words = CHANGE_CURRENCY_DOUBT_LINE, $request = array(), $more = array())
{
	return change_currency_doubt_run($more + array('do' => 'kept', 'rows' => $rows, 'message' => $words, 'kept_request' => $request + array('assist_job_id' => 0, 'message_id' => 7, 'note_text' => '')))['lines'];
}

/** A price as its card keeps it: converted from lira, or in dollars. */
function change_currency_doubt_row($minor, $converted = true)
{
	return array('row' => array('record_type' => 'product', 'action' => 'update'), 'fields' => array($converted
		? array('name' => 'price', 'from' => 1250, 'to' => (int) round($minor / 51.604), 'named' => array('code' => 'TRY', 'rate' => '51.604', 'amounts' => array(array($minor, (int) round($minor / 51.604)))))
		: array('name' => 'price', 'from' => 1250, 'to' => $minor)));
}

function test_change_currency_doubt_on_a_card()
{
	$line = 'You wrote 400 TL; this sets ₺4.00.';
	$lines = change_currency_doubt_lines(array(
		'small' => change_currency_doubt_row(400),
		'right' => change_currency_doubt_row(40000),
		'other' => change_currency_doubt_row(39600),
		'name'  => array('row' => array('record_type' => 'product', 'action' => 'update'), 'fields' => array(array('name' => 'name', 'from' => 'A', 'to' => '400'))),
		'kind'  => array('row' => array('record_type' => 'contact', 'action' => 'update'), 'fields' => array(array('name' => 'first_name', 'from' => 'A', 'to' => '400'))),
		'bulk'  => array('row' => array('record_type' => 'product', 'action' => 'bulk'), 'fields' => array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'set', 'value' => 8, 'named' => array(array('code' => 'TRY', 'rate' => '51.604', 'amounts' => array(array(400, 8)))))),
		'bulk right' => array('row' => array('record_type' => 'product', 'action' => 'bulk'), 'fields' => array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'set', 'value' => 775, 'named' => array(array('code' => 'TRY', 'rate' => '51.604', 'amounts' => array(array(40000, 775)))))),
	));
	pg_assert_same(array('small' => $line, 'right' => '', 'other' => '', 'name' => '', 'kind' => '', 'bulk' => $line, 'bulk right' => ''), $lines);

	// In the shop's own currency, with one currency too.
	foreach (array(true, false) as $one) {
		$own = change_currency_doubt_lines(array(
			'small' => change_currency_doubt_row(400, false),
			'bulk'  => array('row' => array('record_type' => 'product', 'action' => 'bulk'), 'fields' => array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'set', 'value' => 400)),
		), 'Take 99% off, it costs $400', array(), array('one' => $one));
		pg_assert_same(array('small' => 'You wrote $400; this sets $4.00.', 'bulk' => 'You wrote $400; this sets $4.00.'), $own);
	}
}

/** Only where the check gives up, and the amount is no sum of the line. */
function test_change_currency_doubt_only_where_it_gives_up()
{
	foreach (array(
		'Set the price of PG-TEST-MUG to 400 TL on Monday',
		'99% off: not 400 TL but 4 TL',
		'99% off: not 400 TL but four lira',
		'99% off PG-TEST-MUG',
		'',
	) as $words) {
		pg_assert_same('', change_currency_doubt_lines(array(change_currency_doubt_row(400)), $words)[0], $words);
	}
}

/** Amounts the person wrote, in every spelling, beside a line the check gives up on: a line would be wrong. */
function test_change_currency_doubt_no_wrong_line()
{
	$say = function ($cases) {
		return change_currency_doubt_run(array('do' => 'doubts', 'cases' => $cases, 'more_currencies' => array(
			'JPY' => array('name' => 'Yen', 'symbol' => '¥', 'rate' => '150'),
			'KWD' => array('name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'rate' => '0.3'),
		)))['doubts'];
	};
	$cases = array(
		// Without decimals and with three.
		array('99% off 5000 JPY, set 50 JPY', 5000, 'JPY'),
		array('99% off 31.000 KWD, now 0.310 KWD', 31, 'KWD'),
		// The small sum, however it is spelled, and a count with a point beside it.
		array('99% off $400 so $4', 400, 'USD'),
		array('99% off $400, 4,00', 400, 'USD'),
		array('99% off $400: 4.0', 400, 'USD'),
		array('99% off $400, 4,-', 400, 'USD'),
		array('99% off $400, 1.5 kg box, 4 $', 400, 'USD'),
		array('99% off 400 USD, 4USD', 400, 'USD'),
		array('99% off $400, 400 cents', 400, 'USD'),
		array('%99 indirim, 400 TL yerine 4TL', 400, 'TRY'),
		array('99% off ₺1.250,50, 12,51', 1251, 'TRY'),
		// A price said in two parts.
		array('99% off: not $499, set it to four ninety-nine', 499, 'USD'),
		array('99% off: not $450 but four dollars fifty', 450, 'USD'),
		array('%99 indirim: 450 TL değil dört lira elli kuruş', 450, 'TRY'),
		array('99% off: pas $9,000, quatre-vingt-dix dollars', 9000, 'USD'),
	);

	foreach ($say($cases) as $at => $said) {
		pg_assert_same('', $said, $cases[$at][0]);
	}

	// A per cent that is no discount says nothing of the sum: the line stands.
	pg_assert_same(array('You wrote 400 TL; this sets ₺4.00.'), $say(array(array('KDV %1, fiyat 400 TL', 400, 'TRY'))));
	pg_assert_contains('You wrote 5000 JPY; this sets ¥50', $say(array(array('KDV %1, fiyat 5000 JPY', 5000, 'JPY')))[0]);
}

/** The words of a job, a note and an answer, as the refusal reads them. */
function test_change_currency_doubt_request_words()
{
	$rows = array(change_currency_doubt_row(400));
	$line = array('You wrote 400 TL; this sets ₺4.00.');
	pg_assert_same($line, change_currency_doubt_lines($rows, '', array('message_id' => 0, 'note_text' => CHANGE_CURRENCY_DOUBT_LINE)));
	$job = array('config' => array('instruction' => CHANGE_CURRENCY_DOUBT_LINE));
	pg_assert_same($line, change_currency_doubt_lines($rows, 'x', array('assist_job_id' => 9, 'message_id' => 0), $job));
	pg_assert_same(array(''), change_currency_doubt_lines($rows, 'x', array('assist_job_id' => 9, 'note_text' => '4 TL'), $job), 'the answer to its question names the small sum');
}

/** A drafted flow and a scheduled action: a note of the card, and the model is told. */
function test_change_currency_doubt_of_drafts()
{
	$flow = function ($minor) {
		return change_currency_doubt_run(array('do' => 'flow', 'request' => CHANGE_CURRENCY_DOUBT_LINE, 'args' => array('currency' => 'TRY', 'boxes' => array(array('id' => 'set', 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $minor)))))));
	};
	$line = 'You wrote 400 TL; this sets ₺4.00.';
	$small = $flow(400);
	pg_assert_same($line, $small['draft']['notes'][0] ?? null);
	pg_assert_same('₺4.00 = $0.08 (1 USD = 51.604 TRY)', $small['draft']['converted'] ?? null, 'the row of what was converted is as it was');
	pg_assert_contains('The card tells the person: "' . $line . '"', $small['answer']['note'] ?? '');
	$right = $flow(40000);
	pg_assert_false(strpos(json_encode($right, JSON_UNESCAPED_UNICODE), 'You wrote'), 'nothing where the sums agree');

	$scheduled = function ($value) {
		return change_currency_doubt_run(array('do' => 'scheduled', 'request' => 'Write when sales pass 1% of 400 TL', 'draft' => array('name' => 'x', 'when' => array('type' => 'at'), 'conditions' => array(array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => $value, 'currency' => 'TRY')), 'action' => array('type' => 'post'))));
	};
	$small = $scheduled(4);
	pg_assert_same($line, $small['draft']['notes'][0] ?? null);
	pg_assert_contains($line, $small['told']);
	pg_assert_false(strpos($scheduled(400)['told'], 'You wrote'));

	// A hundred times the sum, where the line counts a hundred things.
	$many = change_currency_doubt_run(array('do' => 'flow', 'request' => 'when 100 orders of $400 are in', 'args' => array('boxes' => array(array('id' => 'check', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => '40000')))))));
	pg_assert_same('You wrote $400; this sets $40,000.00.', $many['draft']['notes'][0] ?? null);
}

/** The card and the answers of the tools take it from one place. */
function test_change_currency_doubt_wired()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains('ws_change_currency_doubt_line($row, $fields)', pg_test_function_source('ws_change_card_warning'), 'a record\'s card and what propose_change tells');
	pg_assert_contains('ws_change_currency_doubt_line($row, $spec)', pg_test_function_source('ws_changes_map'), 'the card of a bulk change');
	pg_assert_contains('ws_change_currency_doubt_line(', pg_test_function_source('ws_ai_propose_bulk'), 'and its tool');
}
