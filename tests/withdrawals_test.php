<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the online right of withdrawal (includes/fn/withdrawals.php):
 * which orders and lines may be withdrawn from and until when, the pieces
 * left, the repeat guard, what a statement refuses, and the product's mark on
 * its way through the screen, the file and a copy. The readers and the writer
 * run over SQLite in tests/helpers/withdrawals_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

function _withdrawals_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/withdrawals_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// One line as pg_withdrawal_order_state() gives it.
function _withdrawals_line(array $with = array())
{
	return $with + array('name' => 'Mug', 'exempt' => '', 'until' => '2026-12-20', 'estimated' => false, 'open' => true, 'can' => 2);
}

function test_withdrawals_orders_that_take_a_statement()
{
	$problem = function ($status, $type) { return pg_withdrawal_order_problem(array('status' => $status, 'type' => $type)); };

	pg_assert_same('', $problem('complete', 'online'));
	pg_assert_same('', $problem('exported', ''), 'an order from before the types');
	pg_assert_same('not_placed', $problem('incomplete', 'online'));
	pg_assert_same('cancelled', $problem('cancelled', 'online'));
	pg_assert_same('counter', $problem('complete', 'local'));
	pg_assert_same('marketplace', $problem('complete', 'marketplace'));
	pg_assert_same('order_missing', pg_withdrawal_order_problem(null));
	pg_assert_same('order_missing', pg_withdrawal_order_problem(''));
}

function test_withdrawals_what_a_line_counts_from()
{
	$from = function ($ship_to_id, $product, $shipping_on) { return pg_withdrawal_line_counts_from(array('ship_to_id' => $ship_to_id) + $product, $shipping_on); };
	$gone = array('shippable' => null);

	pg_assert_same('delivery', $from(5, $gone, true), 'sent to an address, whatever its product became');
	pg_assert_same('order', $from(0, array('shippable' => '0'), true), 'a download or a service');
	pg_assert_same('order', $from(0, $gone, true));
	pg_assert_same('unknown', $from(0, array('shippable' => '0', 'selection_type' => 'quantity'), false), 'with Shipping off nothing tells when goods were handed over');
	pg_assert_same('unknown', $from(0, $gone, false));
	pg_assert_same('order', $from(0, array('shippable' => '0', 'recurring' => '1'), false), 'a subscription hands nothing over');
}

function test_withdrawals_period_of_a_line()
{
	$delivery = array('deadline' => '2026-12-20', 'estimated' => false, 'open' => false);
	$guess = array('estimated' => true) + $delivery;

	pg_assert_same(array('until' => '2026-12-20', 'estimated' => false, 'open' => false), pg_withdrawal_line_period('delivery', '2026-12-15', $delivery, '2026-12-21'), 'a recorded day closes it');
	pg_assert_same(array('until' => '', 'estimated' => true, 'open' => true), pg_withdrawal_line_period('delivery', '2026-12-15', $guess, '2026-12-21'), 'an estimate never does');
	pg_assert_same(array('until' => '2026-12-20', 'estimated' => true, 'open' => true), pg_withdrawal_line_period('delivery', '2026-12-15', array('open' => true) + $guess, '2026-12-18'), 'it is told while it lies ahead');
	pg_assert_same(array('until' => '', 'estimated' => false, 'open' => true), pg_withdrawal_line_period('delivery', '2026-12-15', null, '2027-12-21'), 'no date known: open');
	pg_assert_same(array('until' => '', 'estimated' => false, 'open' => true), pg_withdrawal_line_period('unknown', '2026-12-15', $delivery, '2027-12-21'));
	pg_assert_same(array('until' => '2026-12-15', 'estimated' => false, 'open' => true), pg_withdrawal_line_period('order', '2026-12-15', $delivery, '2026-12-15'), 'the last day is in it');
	pg_assert_false(pg_withdrawal_line_period('order', '2026-12-15', $delivery, '2026-12-16')['open']);
	pg_assert_true(pg_withdrawal_line_period('order', '', null, '2026-12-16')['open'], 'an order without a day');
}

function test_withdrawals_pieces_taken()
{
	$statement = function ($id, $status, $quantity) { return array('withdrawal_id' => $id, 'status' => $status, 'order_item_id' => '7', 'quantity' => $quantity); };
	$return = function ($withdrawal_id, $status, $quantity) { return array('withdrawal_id' => $withdrawal_id, 'status' => $status, 'order_item_id' => '7', 'quantity' => $quantity); };

	pg_assert_same(array(), pg_withdrawal_taken(array(), array()));
	pg_assert_same(array(7 => 3), pg_withdrawal_taken(array($statement(1, 'received', 1), $statement(2, 'handled', 2), $statement(3, 'refused', 4)), array()), 'a refused one gives its pieces back');
	pg_assert_same(array(7 => 5), pg_withdrawal_taken(array($statement(1, 'received', 3)), array($return(1, 'approved', 2), $return(0, 'requested', 2), $return(0, 'rejected', 9))), 'a return opened from the statement is about its pieces');
	pg_assert_same(array(7 => 4), pg_withdrawal_taken(array($statement(1, 'received', 1)), array($return(1, 'approved', 2), $return(1, 'approved', 2))), 'two returns of one statement');
	pg_assert_same(array(7 => 2), pg_withdrawal_taken(array($statement(1, 'refused', 2)), array($return(1, 'received', 2))), 'goods that came back count whatever became of the statement');

	$refunds = function ($screen, $paid = 0) { return array(7 => array('screen' => $screen, 'paid' => $paid)); };
	pg_assert_same(array(7 => 2), pg_withdrawal_taken(array(), array(), $refunds(2)), 'refunded by lines with no statement and no return');
	pg_assert_same(array(7 => 2), pg_withdrawal_taken(array($statement(1, 'handled', 2)), array(), $refunds(2)), 'the refund that answered the statement');
	pg_assert_same(array(7 => 3), pg_withdrawal_taken(array(), array($return(0, 'refunded', 1)), $refunds(2, 1)), 'a return that was paid is about other pieces');
	pg_assert_same(array(7 => 1), pg_withdrawal_taken(array(), array($return(0, 'refunded', 1)), array(7 => array('screen' => 1, 'recorded' => 1))), 'a return recorded with 0 after the refund is about its pieces');
}

function test_withdrawals_state_of_the_lines()
{
	$state = function (array $lines) { return array_values(pg_withdrawal_state_of_lines($lines)); };
	$ended = _withdrawals_line(array('until' => '2026-12-01', 'open' => false, 'can' => 0));
	$exempt = _withdrawals_line(array('exempt' => 'dated', 'can' => 0));
	$taken = _withdrawals_line(array('can' => 0));

	pg_assert_same(array(true, '', '2026-12-24', true), $state(array(_withdrawals_line(), _withdrawals_line(array('until' => '2026-12-24', 'estimated' => true)), $ended)), 'the latest day');
	pg_assert_same(array(true, '', '', false), $state(array(_withdrawals_line(), _withdrawals_line(array('until' => '')))), 'no day while one line has none');
	pg_assert_same(array(false, 'ended', '2026-12-01', false), $state(array($ended, $exempt)));
	pg_assert_same(array(false, 'exempt', '', false), $state(array($exempt, $exempt)));
	pg_assert_same(array(false, 'nothing_left', '', false), $state(array($taken, $exempt)));
	pg_assert_same(array(false, 'nothing_left', '', false), $state(array($ended, $taken)), 'a line whose period runs was named already: the period of the order has not ended');
	pg_assert_same(array(false, 'nothing_left', '', false), $state(array()));
}

function test_withdrawals_words()
{
	$problem = function (array $with) { return array_values(pg_withdrawal_words_problem(pg_withdrawal_input($with + array('name' => 'Zoë Ødegård', 'email' => 'zoe@example.com')))); };

	pg_assert_same(array('', ''), $problem(array()));
	pg_assert_same(array('', ''), $problem(array('name' => '山田太郎', 'note' => "Danke.\nZoë")), 'a name in any script');
	pg_assert_same(array('name', 'name'), $problem(array('name' => "  \n ")));
	pg_assert_same(array('name', 'name'), $problem(array('name' => array('x'))), 'a page may be sent a list');
	pg_assert_same(array('', ''), $problem(array('name' => str_repeat('ş', PG_WITHDRAWAL_NAME_MAX))), 'characters, not bytes');
	pg_assert_same(array('name_long', 'name'), $problem(array('name' => str_repeat('ş', PG_WITHDRAWAL_NAME_MAX + 1))), 'refused, never cut');
	pg_assert_same(array('email', 'email'), $problem(array('email' => 'zoe')));
	pg_assert_same(array('email', 'email'), $problem(array('email' => str_repeat('a', 250) . '@example.com')));
	pg_assert_same(array('note_long', 'note'), $problem(array('note' => str_repeat('é', PG_WITHDRAWAL_NOTE_MAX + 1))));
	pg_assert_same("a\nb", pg_withdrawal_input(array('note' => " a\r\nb "))['note']);
}

function test_withdrawals_lines_of_a_statement()
{
	$lines = array(
		1 => _withdrawals_line(),
		2 => _withdrawals_line(array('name' => 'Ring', 'exempt' => 'made_to_order', 'can' => 0)),
		3 => _withdrawals_line(array('name' => 'Song', 'open' => false, 'can' => 0)),
		4 => _withdrawals_line(array('name' => 'Cup', 'can' => 0)),
	);
	$check = function ($boxes, $whole = false) use ($lines) { return array_values(pg_withdrawal_check_lines(array('whole' => $whole, 'lines' => $boxes), $lines)); };

	pg_assert_same(array('', array(), array(1 => 2)), $check(array(), true), 'the whole order is what can still be named');
	pg_assert_same(array('', array(), array(1 => 2)), $check(array('1' => ' 2 ', '2' => '', '3' => '0')), 'an empty box and 0 name nothing');
	pg_assert_same('line_left', $check(array(1 => 3))[0]);
	pg_assert_same(array('Ring', pg_withdrawal_exempt_reasons()['made_to_order']), $check(array(2 => 1))[1], 'the line and its reason');
	pg_assert_same('line_exempt', $check(array(2 => 1))[0]);
	pg_assert_same('line_ended', $check(array(3 => 1))[0]);
	pg_assert_same(array('line_left', array('Cup', 0), array()), $check(array(4 => 1)));
	pg_assert_same('line_missing', $check(array(1 => 1, 9 => 1))[0], 'a line of another order');
	pg_assert_same('lines', $check(array())[0]);

	foreach (array('1.5', '-1', '1e3', 'two', -1, 1.5, true, null, array(1)) as $wrong) {
		pg_assert_same('line_number', $check(array(1 => $wrong))[0], 'not a number of pieces: ' . json_encode($wrong));
	}

	pg_assert_same('nothing_left', pg_withdrawal_check_lines(array('whole' => true, 'lines' => array()), array(2 => $lines[2]))['code']);
}

function test_withdrawals_repeat()
{
	$first = array('id' => '4', 'name' => 'Ada', 'email' => 'ada@example.com', 'note' => '', 'whole' => '0', 'submitted_at' => '1000', 'lines' => array(2 => '1', 1 => '3'));
	$again = array('name' => 'Ada', 'email' => 'ada@example.com', 'note' => '', 'whole' => false, 'lines' => array('1' => '3', '2' => 1, '3' => ''));
	$of = function (array $with, $now = 1060) use ($first, $again) { return pg_withdrawal_repeat_of(array($first), $with + $again, $now); };

	pg_assert_same(4, $of(array()));
	pg_assert_same(0, $of(array(), 1061), 'a minute later it is another one');
	pg_assert_same(0, $of(array(), 999));

	foreach (array('name' => 'Bob', 'email' => 'bob@example.com', 'note' => 'Too large', 'whole' => true, 'lines' => array(1 => 3)) as $field => $other) {
		pg_assert_same(0, $of(array($field => $other)), 'another ' . $field);
	}
}

function test_withdrawals_every_refusal_has_its_words()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php'));
	preg_match_all("/(?:return|refuse\(|failed\(|[?:]|'code' =>|\['code'\] =) ?'([a-z_]+)'/", substr($source, (int) strpos($source, 'function pg_withdrawal_order_problem(')), $codes);
	$failed = pg_withdrawal_refusal('failed');
	$found = array_diff(array_unique($codes[1]), array('failed', 'delivery', 'order', 'unknown', 'received'));

	pg_assert_true(count($found) >= 20, 'the codes are read from the source');

	foreach ($found as $code) {
		pg_assert_true(pg_withdrawal_refusal($code, array('a', 'b')) !== $failed, 'a sentence for ' . $code);
	}
}

function test_withdrawals_written()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _withdrawals_run();

	pg_assert_same(array(11 => 'not_placed', 12 => 'cancelled', 13 => 'counter', 14 => 'marketplace', 99 => 'order_missing', 0 => 'order_missing'), $run['no statement']);
	pg_assert_same(array(false, 'exempt', '', array(151 => array('Ring', 1, 0, 'made_to_order', ''))), $run['exempt alone']);

	$lines = function ($mugs, $songs, $delivered) {
		return array(101 => array('Mug', 3, $mugs, '', $delivered), 102 => array('Ring', 1, 0, 'made_to_order', $delivered), 103 => array('Song', 1, $songs, '', '2026-12-15'));
	};

	pg_assert_same(array(true, '', '', $lines(3, 0, '')), $run['before a date'], 'goods with no date stay open; the line saved for later is none');
	pg_assert_same(array(true, '', '2026-12-20', $lines(3, 1, '2026-12-20')), $run['delivered'], 'the download counts from the order, its last day included');
	pg_assert_same(array(true, '', '2026-12-20', $lines(3, 0, '2026-12-20')), $run['download ended']);
	pg_assert_same(array(false, 'ended', '2026-12-20', $lines(0, 0, '2026-12-20')), $run['ended']);
	pg_assert_same(array(false, 'no_period', '', array()), $run['no legal period']);

	pg_assert_same(array(true, array(101 => 1), 'Ada Lovelace', array(0, 0)), $run['checked'], 'the first step writes nothing');
	pg_assert_same(array(true, '', 1, 0, array(101 => 1)), $run['part']);
	pg_assert_same(array('GET lock_10', 'RELEASE lock_10'), $run['locks'], 'the lock a return request takes');
	pg_assert_same(array(10, 7, 'link', 'de', 'received', 0, array(101 => 1)), array((int) $run['row']['order_id'], (int) $run['row']['user_id'], $run['row']['source'], $run['row']['language'], $run['row']['status'], (int) $run['row']['whole'], $run['row']['lines']));
	pg_assert_same($run['row']['submitted_at'], $run['row']['updated_at']);
	pg_assert_same(array(true, '', 1, 1, array(101 => 1)), $run['repeated'], 'answered with the first one');
	pg_assert_same(array(true, '', 2, 0, array(101 => 1)), $run['a minute later']);
	pg_assert_same(array(false, 'line_left', 0, 0, array()), $run['too many'], 'the two before took theirs');
	pg_assert_same(array(array(false, 'failed', 0, 0, array()), array(2, 2)), $run['broken'], 'both tables or neither');
	pg_assert_same(array(false, 'busy', 0, 0, array()), $run['busy']);
	pg_assert_same(array(true, '', 3, 0, array(101 => 1, 103 => 1)), $run['whole'], 'what is left, without the ring');
	pg_assert_same(array(true, '', 3, 3, array(101 => 1, 103 => 1)), $run['whole again']);
	pg_assert_same(array(false, 'nothing_left', 0, 0, array()), $run['nothing left']);
	pg_assert_same(array(array(3, 2, 1), '', array(3)), $run['of the order'], 'the newest first; an unknown source is not stored');
	pg_assert_same(array(101 => 2), $run['refused']);
	pg_assert_same(array(array(101 => 2, 103 => 1), array(1 => array(1))), $run['with returns']);
	pg_assert_same(array(array(101 => 2, 103 => 1), array(101 => 2, 103 => 1), array(101 => 3, 103 => 1)), $run['refunded by lines'], 'the order screen gave pieces back: the larger count, never both');
	pg_assert_same(array(false, 'nothing_left', 0, 0, array()), $run['refunded, nothing left']);
	pg_assert_same(array('MUG' => 'Mug, blue', 'RING' => 'Ring', 'SONG' => 'Song'), $run['names'], 'a product renamed since does not rename what was bought');
	pg_assert_same(array('', '', 'often', ''), $run['often'], 'five in an hour');
	pg_assert_same(array(array('open' => false, 'code' => 'not_ready', 'until' => '', 'estimated' => false, 'lines' => array()), array(false, 'not_ready', 0, 0, array()), array(), null, array(), array(), null), $run['before the upgrade'], 'no table is asked');
}

// The mark is read when it is asked, for orders already placed too.
function test_withdrawals_mark_of_today()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _withdrawals_run();

	pg_assert_same(array(false, 'exempt', 'made_to_order', 0, false, 'exempt'), $run['mark there']);
	pg_assert_same(array(true, '', '', 1, true, ''), $run['mark taken off'], 'taken off after the order');
	pg_assert_same(array(false, 'exempt', 'dated', 0, false, 'exempt'), $run['mark set'], 'set after the order');
	pg_assert_same(array(false, 'exempt', 'no_purchase', 0, false, 'exempt'), $run['donation'], 'a donation or a payment on an account alone');
	pg_assert_same($run['mark taken off'], $run['donation, a purchase'], 'the shop says that it is a purchase');
	pg_assert_same($run['mark taken off'], $run['purchase of another kind']);
	pg_assert_same(array(true, '', '', 1, true, ''), $run['product gone'], 'no mark can be read: the buyer has the right');
	pg_assert_same(array(true, true, false, false), $run['ordered']);
	pg_assert_same(true, $run['right before the upgrade']);
	pg_assert_contains('if (!pg_withdrawal_sent_goods_have_right($order_id)) {', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php'), 'the last day the order view tells');
}

function test_withdrawals_no_purchase_is_no_mark()
{
	pg_assert_same('no_purchase', pg_withdrawal_line_exempt(array('withdrawal_exempt' => '', 'selection_type' => 'donation')));
	pg_assert_same('digital', pg_withdrawal_line_exempt(array('withdrawal_exempt' => 'digital', 'selection_type' => 'donation')), 'what the shop marked is said first');
	pg_assert_same('', pg_withdrawal_line_exempt(array('withdrawal_exempt' => null, 'selection_type' => null)), 'a product that is gone');
	pg_assert_same('A donation or a payment on an account, not a purchase', pg_withdrawal_line_reason('no_purchase'));
	pg_assert_same('Sold at a public auction', pg_withdrawal_line_reason('auction'));
	pg_assert_same(null, pg_withdrawal_exempt_code('no_purchase'), 'no product can be marked with it');
}

function test_withdrawals_only_a_recorded_day_closes()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _withdrawals_run();

	pg_assert_same(array(true, '', true), $run['estimate passed']);
	pg_assert_same(array(
		array('until' => '', 'estimated' => true, 'late' => false),
		array('until' => '2026-12-20', 'estimated' => false, 'late' => true),
	), $run['timing'], 'staff read that nobody can tell, then that it was late');
	pg_assert_same(array('until' => '', 'estimated' => false, 'late' => false), pg_withdrawal_timing_of_lines(array()));
	pg_assert_same(array(true, false), $run['period'], 'a legal period of 0 switches the function off');
}

function test_withdrawals_reasons()
{
	foreach (pg_withdrawal_exempt_reasons() as $code => $words) {
		pg_assert_true((strlen($code) <= 16) && ($words !== ''), $code . ' fits its column');
		pg_assert_same($code, pg_withdrawal_exempt_code(' ' . strtoupper($code) . ' '));
	}

	pg_assert_same(array(), array_diff_key(pg_withdrawal_exempt_conditions(), pg_withdrawal_exempt_reasons()), 'a condition belongs to a reason');
	pg_assert_same(array('', '', null, null), array(pg_withdrawal_exempt_code(''), pg_withdrawal_exempt_code(null), pg_withdrawal_exempt_code('custom'), pg_withdrawal_exempt_code(array('dated'))));
	pg_assert_contains('<option value="" selected ', pg_withdrawal_exempt_options(''));
	pg_assert_same(1, substr_count(pg_withdrawal_exempt_options('dated'), ' selected'));
	pg_assert_contains('<option value="dated" selected>', pg_withdrawal_exempt_options('dated'));
}

// "purchase" is a mark of the kind whose amount the buyer types, and says
// that the buyer has the right.
function test_withdrawals_marked_as_a_purchase()
{
	pg_assert_false(array_key_exists('purchase', pg_withdrawal_exempt_reasons()), 'no reason of the list');
	pg_assert_same(array('purchase', null, null), array(pg_withdrawal_exempt_code(' Purchase', 'donation'), pg_withdrawal_exempt_code('purchase', 'quantity'), pg_withdrawal_exempt_code('purchase')));
	pg_assert_same(array('purchase', '', 'dated', 'dated', ''), array(pg_withdrawal_exempt_mark('purchase', 'donation'), pg_withdrawal_exempt_mark('purchase', 'quantity'), pg_withdrawal_exempt_mark('dated', 'donation'), pg_withdrawal_exempt_mark('dated', 'quantity'), pg_withdrawal_exempt_mark(null, null)));

	foreach (array('donation', 'quantity', null) as $kind) {
		pg_assert_same('', pg_withdrawal_line_exempt(array('withdrawal_exempt' => 'purchase', 'selection_type' => $kind)), 'never read as "no right"');
	}

	$typed = pg_withdrawal_exempt_options('', 'donation');
	pg_assert_contains('>A donation or a payment on an account: no withdrawal</option>', $typed);
	pg_assert_contains('<option value="purchase">It is a purchase: the buyer has it</option>', $typed);
	pg_assert_contains('<option value="purchase" selected>', pg_withdrawal_exempt_options('purchase', 'donation'));

	$other = pg_withdrawal_exempt_options('purchase', 'quantity');
	pg_assert_contains('>The buyer has it</option>', $other);
	pg_assert_contains('<option value="purchase" hidden disabled>', $other);
	pg_assert_contains('<option value="" selected ', $other);

	// The products file, there and back.
	require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
	require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');
	pg_assert_same(array('GIFT', 'purchase'), pg_products_import_withdrawal_row(array('GIFT', 'Purchase'), 1, 'donation'));
	pg_assert_same(false, pg_products_import_withdrawal_row(array('MUG', 'purchase'), 1, 'quantity'));
	pg_assert_same('donation', pg_products_import_withdrawal_kind(array('GIFT', 'purchase', ' Donation'), 1, 2, 'GIFT'), 'the kind the row itself gives');
	pg_assert_same('', pg_products_import_withdrawal_kind(array('MUG', 'dated', 'donation'), 1, 2, 'MUG'), 'asked for that word alone');

	$column = array('heading' => 'withdrawal_exempt', 'column' => 'withdrawal_exempt', 'kind' => 'raw');
	pg_assert_same('purchase', pg_products_export_value(array('withdrawal_exempt' => 'purchase', 'selection_type' => 'donation'), $column));
	pg_assert_same('', pg_products_export_value(array('withdrawal_exempt' => 'purchase', 'selection_type' => 'quantity'), $column));
	pg_assert_same('dated', pg_products_export_value(array('withdrawal_exempt' => 'dated', 'selection_type' => 'quantity'), $column));
}

function test_withdrawals_product_mark()
{
	$read = function ($path) { return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path)); };

	pg_assert_contains("\$common['withdrawal_exempt'] = (string) pg_withdrawal_exempt_code(\$post('withdrawal_exempt'), \$post('selection_type'));", $read('product_builder.php'), 'read from the screen');
	pg_assert_contains("'heading' => 'withdrawal_exempt'", $read('export_products_f.php'));
	pg_assert_same('withdrawal_exempt', pg_products_import_fixed_column('Withdrawal_exempt'));

	$copy = pg_product_copy_extra_sql(array('withdrawal_exempt' => 'dated'), false);
	pg_assert_same(array('withdrawal_exempt,', "'dated',"), array($copy['columns'], $copy['values']));

	require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');
	pg_assert_same(array('MUG', 'dated'), pg_products_import_withdrawal_row(array('MUG', ' Dated'), 1));
	pg_assert_same(array('MUG', ''), pg_products_import_withdrawal_row(array('MUG', ''), 1), 'an empty cell leaves the product as it is');
	pg_assert_same(array('MUG', 'none'), pg_products_import_withdrawal_row(array('MUG', '0'), 1), '0 takes the reason off');
	pg_assert_same(false, pg_products_import_withdrawal_row(array('MUG', 'yes'), 1));
	pg_assert_same(array('MUG'), pg_products_import_withdrawal_row(array('MUG'), false), 'no such column');
	pg_assert_same(2, substr_count($read('import_products.php'), "if ((\$column_name == 'withdrawal_exempt') && (\$column_value === 'none')) {"), 'a new product and an old one');

	// The Workspace's list of values is written out, so that a page of the
	// Workspace does not load the module.
	preg_match("/'withdrawal_exempt' +=> array\('enum', array\((.*?)\), lang/s", $read('includes/workspace/changes.php'), $enum);
	preg_match_all("/'([a-z_]*)'/", $enum[1] ?? '', $codes);
	pg_assert_same(array_merge(array('', 'purchase'), array_keys(pg_withdrawal_exempt_reasons())), $codes[1]);
}

// A deleted order takes its statements with it.
function test_withdrawals_go_with_the_order()
{
	pg_assert_contains("pg_withdrawals_delete_for_order(\$order['id']);", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/delete_order.php'));
}

// Two people of one address: a statement is told apart by its account, else
// by the name typed into it.
function test_withdrawals_whose_statement_it_is()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

	pg_assert_same(array('email' => 'email', 'user' => 'user_id', 'name' => array('name')), pg_privacy_address_owners()['order_withdrawals'] ?? null);
}

// Loaded by the functions that ask it, never by every request.
function test_withdrawals_module_stands_at_its_callers()
{
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'withdrawals.php') !== false);
	pg_assert_same(0, preg_match('/^require_once.*withdrawals\.php/m', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php')), 'the last day of the order view loads it when it is read');
}
