<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock of a received return (includes/fn/returns_stock.php):
 * what is asked of which line, what is refused, that a correction moves the
 * difference alone, and that no cancel, deletion or marketplace puts the same
 * units back again.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations_closed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_kinds.php');

function returns_stock_test_locations()
{
	return array(
		array('id' => 1, 'name' => 'Warehouse', 'enabled' => 1, 'is_default' => 1, 'closed_to_sale' => 0),
		array('id' => 2, 'name' => 'Store', 'enabled' => 1, 'is_default' => 0, 'closed_to_sale' => 0),
		array('id' => 3, 'name' => 'Repairs', 'enabled' => 1, 'is_default' => 0, 'closed_to_sale' => 1),
		array('id' => 4, 'name' => 'Old shop', 'enabled' => 0, 'is_default' => 0, 'closed_to_sale' => 0),
	);
}

// Line 50 is a mug (three came back), line 51 a set of two cups and a pot
// (two sets came back). $changes: item, order, moves, kept, product 70.
function returns_stock_test_lines($changes = array())
{
	$product = function ($id, $name, $more = array()) {
		return $more + array('id' => $id, 'name' => 'SKU' . $id, 'short_description' => $name, 'inventory' => '1', 'bundle' => '0', 'recycled' => '0');
	};

	return pg_return_stock_lines_of(
		array(
			array('order_item_id' => 50, 'quantity' => 3, 'name' => 'Mug') + (isset($changes['item']) ? $changes['item'] : array()),
			array('order_item_id' => 51, 'quantity' => 2, 'name' => 'Tea set') + (isset($changes['set']) ? $changes['set'] : array()),
		),
		array(
			50 => (isset($changes['order']) ? $changes['order'] : array()) + array('product_id' => 70, 'stock_returned' => null),
			51 => array('product_id' => 71, 'stock_returned' => null),
		),
		empty($changes['no_contents']) ? array(51 => array(
			array('product_id' => 72, 'quantity' => 2, 'stock_returned' => null),
			array('product_id' => 73, 'quantity' => 1, 'stock_returned' => null),
		)) : array(),
		array(
			70 => $product(70, 'Mug', isset($changes['product']) ? $changes['product'] : array()),
			71 => $product(71, 'Tea set', array('bundle' => '1', 'inventory' => '0')),
			72 => $product(72, 'Cup'),
			73 => $product(73, 'Pot'),
		),
		isset($changes['moves']) ? $changes['moves'] : array(),
		array_key_exists('default', $changes) ? $changes['default'] : 1,
		isset($changes['kept']) ? $changes['kept'] : true);
}

function returns_stock_test_move($product_id, $location_id, $delta, $ref, $note = '')
{
	return array('product_id' => $product_id, 'location_id' => $location_id, 'delta' => $delta, 'ref' => $ref, 'note' => $note);
}

function returns_stock_test_changes($lines, $said, $locations = null)
{
	$checked = pg_return_stock_check($lines, $said, ($locations === null) ? returns_stock_test_locations() : $locations);
	pg_assert_same('', $checked['error']);

	return array_map(function ($change) {
		return array($change['product_id'], $change['location_id'], $change['delta'], $change['fit'], $change['note']);
	}, pg_return_stock_plan($lines, $checked['targets'], 'Damaged'));
}

function returns_stock_test_source($relative, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . '() is in ' . $relative);

	return substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
}

function test_returns_stock_reference_names_the_return_and_line()
{
	pg_assert_same(array('return_id' => 12, 'item_id' => 50, 'fit' => true), pg_return_stock_ref_read(pg_return_stock_ref(12, 50, true)));
	pg_assert_same(false, pg_return_stock_ref_read(pg_return_stock_ref(12, 50, false))['fit']);
	pg_assert_same(null, pg_return_stock_ref_read('1042'), 'an order number');
	pg_assert_same(null, pg_return_stock_ref_read('return:12'), 'half of one');
}

function test_returns_stock_nothing_said_moves_nothing()
{
	$lines = returns_stock_test_lines();

	foreach (array(array(), array(50 => array('fit_quantity' => '', 'location' => 0, 'unfit_location' => 0, 'reason' => '')), array(51 => array('parts' => array(72 => '', 73 => '')))) as $said) {
		$checked = pg_return_stock_check($lines, $said, returns_stock_test_locations());
		pg_assert_true($checked['ok']);
		pg_assert_same(array(), $checked['targets'], 'fit_quantity stays NULL');
	}
}

function test_returns_stock_fit_and_unfit_units()
{
	$lines = returns_stock_test_lines();

	pg_assert_same(array(array(70, 3, 1, false, 'cracked'), array(70, 1, 2, true, '')),
		returns_stock_test_changes($lines, array(50 => array('fit_quantity' => '2', 'location' => 1, 'unfit_location' => 3, 'reason' => 'cracked'))));
	pg_assert_same(array(array(70, 1, 2, true, '')),
		returns_stock_test_changes($lines, array(50 => array('fit_quantity' => 2, 'location' => 1, 'reason' => 'cracked'))), 'thrown away: in no stock');
	pg_assert_same(array(array(70, 3, 3, false, 'Damaged')),
		returns_stock_test_changes($lines, array(50 => array('fit_quantity' => 0, 'unfit_location' => 3))), 'no reason given: the return\'s own');
	pg_assert_same(array(array(70, 0, 2, true, '')),
		returns_stock_test_changes(returns_stock_test_lines(array('default' => 0, 'kept' => false)), array(50 => array('fit_quantity' => 2)), array()), 'without locations the total');
}

function test_returns_stock_parts_of_a_set()
{
	$lines = returns_stock_test_lines();
	$said = array(51 => array('parts' => array(72 => '3', 73 => '2'), 'location' => 2, 'unfit_location' => 3));

	pg_assert_same(array(4, 2), array($lines[51]['parts'][72]['units'], $lines[51]['parts'][73]['units']), 'two sets of two cups and a pot');
	pg_assert_same(array(array(72, 3, 1, false, 'Damaged'), array(72, 2, 3, true, ''), array(73, 2, 2, true, '')), returns_stock_test_changes($lines, $said));
	pg_assert_same(1, pg_return_stock_check($lines, $said, returns_stock_test_locations())['targets'][51]['fit_quantity'], 'one complete set is fit');
	pg_assert_same(array(array(72, 2, 4, true, ''), array(73, 2, 2, true, '')), returns_stock_test_changes($lines, array(51 => array('fit_quantity' => 2, 'location' => 2))), 'said in sets');
	pg_assert_false(pg_return_stock_check($lines, array(51 => array('parts' => array(72 => '3'), 'location' => 2)), returns_stock_test_locations())['ok'], 'a part left out is not guessed');
	pg_assert_false(pg_return_stock_check($lines, array(51 => array('parts' => array(70 => 1), 'location' => 2)), returns_stock_test_locations())['ok'], 'a product that is not in it');
}

function test_returns_stock_what_is_refused()
{
	$lines = returns_stock_test_lines();

	foreach (array(
		'fit_quantity'   => array('fit_quantity' => 4, 'location' => 1),
		'location'       => array('fit_quantity' => 2),
		'unfit_location' => array('fit_quantity' => 2, 'location' => 1, 'unfit_location' => 2),
	) as $field => $said) {
		$checked = pg_return_stock_check($lines, array(50 => $said), returns_stock_test_locations());
		pg_assert_same(array(false, $field), array($checked['ok'], $checked['field']));
	}

	foreach (array('-1', '1.5', 'two') as $typed) {
		pg_assert_false(pg_return_stock_check($lines, array(50 => array('fit_quantity' => $typed, 'location' => 1)), returns_stock_test_locations())['ok'], $typed);
	}

	foreach (array(3 => 'closed to sale', 4 => 'turned off', 9 => 'unknown') as $location => $why) {
		pg_assert_same('location', pg_return_stock_check($lines, array(50 => array('fit_quantity' => 2, 'location' => $location)), returns_stock_test_locations())['field'], $why);
	}

	pg_assert_same('fit_quantity', pg_return_stock_check($lines, array(50 => array('fit_quantity' => '', 'location' => 1)), returns_stock_test_locations())['field'], 'a place without a figure is not all of them');
	pg_assert_false(pg_return_stock_check($lines, array(99 => array('fit_quantity' => 1, 'location' => 1)), returns_stock_test_locations())['ok'], 'another order\'s line');
}

function test_returns_stock_correction_moves_the_difference()
{
	$lines = returns_stock_test_lines(array(
		'item'  => array('fit_quantity' => 3, 'fit_location_id' => 1),
		'moves' => array(returns_stock_test_move(70, 1, 3, 'return:12:50')),
	));

	pg_assert_same(array(), returns_stock_test_changes($lines, array(50 => array('fit_quantity' => 3, 'location' => 1))), 'the same said twice');
	pg_assert_same(array(array(70, 1, -1, true, ''), array(70, 3, 1, false, 'cracked')),
		returns_stock_test_changes($lines, array(50 => array('fit_quantity' => 2, 'location' => 1, 'unfit_location' => 3, 'reason' => 'cracked'))), 'three fit, in truth two');
	pg_assert_same(array(array(70, 1, -3, true, ''), array(70, 2, 3, true, '')),
		returns_stock_test_changes($lines, array(50 => array('fit_quantity' => 3, 'location' => 2))), 'the other place');
	pg_assert_false(pg_return_stock_check($lines, array(50 => array('fit_quantity' => '')), returns_stock_test_locations())['ok'], 'what was said is not unsaid by an empty box');

	$again = returns_stock_test_lines(array(
		'item'  => array('fit_quantity' => 2, 'fit_location_id' => 1),
		'moves' => array(returns_stock_test_move(70, 1, 3, 'return:12:50'), returns_stock_test_move(70, 1, -1, 'return:12:50'), returns_stock_test_move(70, 3, 1, 'return_unfit:12:50', 'cracked')),
	));
	pg_assert_same(array(array(1 => 2), array(3 => 1), 3, 'cracked'), array($again[50]['parts'][70]['fit'], $again[50]['parts'][70]['unfit'], $again[50]['unfit_location_id'], $again[50]['reason']), 'read back from the history');
	pg_assert_true(pg_return_stock_seen($lines) !== pg_return_stock_seen($again), 'a screen left open shows another state');

	$early = returns_stock_test_lines(array('item' => array('fit_quantity' => 3, 'fit_location_id' => 0), 'kept' => false));
	pg_assert_same(array(array(70, 1, -1, true, '')), returns_stock_test_changes($early, array(50 => array('fit_quantity' => 2, 'location' => 1))), 'said before the first location, which took the total over');

	$early = returns_stock_test_lines(array('item' => array('fit_quantity' => 1, 'fit_location_id' => 1), 'kept' => false, 'moves' => array(returns_stock_test_move(70, 1, -1, 'return:12:50'))));
	pg_assert_same(array(1 => 1), $early[50]['parts'][70]['fit'], 'and put right since: the history holds only the correction');
}

function test_returns_stock_who_is_not_asked()
{
	pg_assert_same('none', returns_stock_test_lines(array('product' => array('inventory' => '0')))[50]['state'], 'not tracked');
	pg_assert_same('none', returns_stock_test_lines(array('product' => array('recycled' => '1')))[50]['state'], 'in the Recycle Bin');
	pg_assert_same('none', returns_stock_test_lines(array('order' => array('product_id' => 0)))[50]['state'], 'deleted');
	pg_assert_same('bundle', returns_stock_test_lines(array('no_contents' => true))[51]['state'], 'a set whose contents are not known');
	pg_assert_same('cancelled', returns_stock_test_lines(array('order' => array('stock_returned' => 3)))[50]['state'], 'the cancel put them back');
	pg_assert_same('ask', returns_stock_test_lines(array('order' => array('stock_returned' => 1), 'item' => array('fit_quantity' => 1, 'fit_location_id' => 1)))[50]['state'], 'said before the cancel: it can be put right');
	pg_assert_same('final', returns_stock_test_lines(array('set' => array('fit_quantity' => 1), 'kept' => false, 'default' => 0))[51]['state']);

	// Three sold, one sent: the cancel gave two back, the sent one is still
	// out and may come back by its return.
	pg_assert_false(pg_return_stock_cancelled(2, 1, 1), 'the sent unit is asked for');
	pg_assert_true(pg_return_stock_cancelled(2, 1, 2), 'one of the two is back already');
	pg_assert_true(pg_return_stock_cancelled(3, 0, 1), 'the cancel gave all');
	pg_assert_false(pg_return_stock_cancelled(null, 3, 1), 'not cancelled');

	foreach (array('bundle' => array('no_contents' => true), 'cancelled' => array('order' => array('stock_returned' => 3))) as $state => $changes) {
		$lines = returns_stock_test_lines($changes);
		$id = ($state === 'bundle') ? 51 : 50;
		pg_assert_false(pg_return_stock_check($lines, array($id => array('fit_quantity' => 1, 'location' => 1)), returns_stock_test_locations())['ok'], $state . ' is refused from the API too');
		pg_assert_contains(h(pg_return_stock_state_text($lines[$id])), pg_return_stock_fields_html($lines, returns_stock_test_locations(), 'returns_stock_test_value'));
	}
}

function returns_stock_test_value($field, $default)
{
	return $default;
}

function test_returns_stock_goods_given_back_leave_the_stock()
{
	$lines = returns_stock_test_lines(array(
		'item'  => array('fit_quantity' => 0),
		'moves' => array(returns_stock_test_move(70, 3, 3, 'return_unfit:12:50')),
	));
	$targets = pg_return_stock_taken_out($lines);
	$changes = pg_return_stock_plan($lines, $targets);

	pg_assert_same(array(50), array_keys($targets), 'only lines somebody said something of');
	pg_assert_same(null, $targets[50]['fit_quantity'], 'and nobody has said again');
	pg_assert_same(array(3, -3), array($changes[0]['location_id'], $changes[0]['delta']));
	pg_assert_same(1, count($changes));
}

function test_returns_stock_cancel_leaves_returned_units()
{
	$row = array('item' => 50, 'each' => 1, 'inventory' => '1', 'stock_taken' => 3, 'asked' => 3);

	pg_assert_same(3, pg_order_stock_put_back_preview(array($row)), 'no return: as before');
	pg_assert_same(2, pg_order_stock_put_back_preview(array($row + array('settled' => 1))));
	pg_assert_same(2, pg_order_stock_put_back_preview(array(array('each' => 2, 'stock_taken' => 6, 'asked' => 6, 'settled' => 2) + $row)), 'a part of a set, two a set');

	$units = array(50 => array('known' => true, 'sent' => 2, 'ordered' => 3));
	pg_assert_same(1, pg_order_delete_stock_offer(array($row + array('settled' => 1)), $units)['here'], 'a returned unit left with the sent ones: not taken off twice');

	$back = returns_stock_test_source('includes/fn/stock_sales.php', 'pg_order_stock_put_back');
	pg_assert_true(strpos($back, 'pg_return_stock_settled(array($order_id))') < strpos($back, 'pg_bundle_return_stock('), 'a set\'s parts too');
	pg_assert_contains('pg_return_stock_settled(array($order_id))', returns_stock_test_source('includes/api/outbound/orders.php', 'mp_order_line_drop'));
	pg_assert_contains("status != 'given_back'", returns_stock_test_source('includes/fn/returns_stock.php', 'pg_return_stock_settled'));
}

// Five sold, three came back: the cancel gives the other two, whichever comes
// first.
function test_returns_stock_partly_returned_order_and_its_cancel()
{
	$sold = array('item' => 50, 'each' => 1, 'inventory' => '1', 'stock_taken' => 5, 'asked' => 5);

	pg_assert_same(2, pg_order_stock_put_back_preview(array($sold + array('settled' => 3))), 'returned, then cancelled');
	pg_assert_same(5, pg_order_stock_put_back_preview(array($sold + array('settled' => 0))), 'cancelled first: the cancel gives all');

	$lines = returns_stock_test_lines(array('order' => array('stock_returned' => 5)));
	$checked = pg_return_stock_check($lines, array(50 => array('fit_quantity' => 3, 'location' => 1)), returns_stock_test_locations());
	pg_assert_same(array(false, array()), array($checked['ok'], $checked['targets']), 'and the return after it nothing');
}

function test_returns_stock_screen_says_how_many_were_not_fit()
{
	$lines = returns_stock_test_lines(array('item' => array('fit_quantity' => 0)));
	pg_assert_same(lang(array('string' => '{var:1} not fit for sale, in no stock', 'vars' => array(3))), pg_return_stock_line_text($lines[50]), 'thrown away, all three');

	$set = returns_stock_test_lines(array('set' => array('fit_quantity' => 1), 'kept' => false, 'default' => 0));
	pg_assert_contains('2', pg_return_stock_line_text($set[51]), 'one of two sets');
}

// The cups went to a location closed to sale, the pot is for sale again: the
// reason belongs to the cups.
function test_returns_stock_reason_stands_beside_the_unfit_units()
{
	$unfit = function ($units, $location_id) {
		return lang(array('string' => '{var:1} not for sale at {var:2}', 'vars' => array($units, pg_stock_location_name($location_id))));
	};
	$fit = function ($units, $location_id) {
		return lang(array('string' => '{var:1} for sale at {var:2}', 'vars' => array($units, pg_stock_location_name($location_id))));
	};
	$lines = returns_stock_test_lines(array(
		'item'  => array('fit_quantity' => 2),
		'set'   => array('fit_quantity' => 0),
		'moves' => array(
			returns_stock_test_move(70, 1, 2, 'return:12:50'),
			returns_stock_test_move(70, 3, 1, 'return_unfit:12:50', 'Chipped'),
			returns_stock_test_move(72, 3, 4, 'return_unfit:12:51', 'Glass cracked'),
			returns_stock_test_move(73, 1, 2, 'return:12:51'),
		),
	));

	pg_assert_same('Cup: ' . $unfit(4, 3) . ' (Glass cracked); Pot: ' . $fit(2, 1), pg_return_stock_line_text($lines[51]));
	pg_assert_same($fit(2, 1) . ', ' . $unfit(1, 3) . ' (Chipped)', pg_return_stock_line_text($lines[50]), 'a line of one product');

	// Thrown away, no move carries the reason: the audit trail is given it.
	$nowhere = lang(array('string' => '{var:1} not fit for sale, in no stock', 'vars' => array(4)));
	$lines = returns_stock_test_lines(array('set' => array('fit_quantity' => 0), 'moves' => array(returns_stock_test_move(73, 1, 2, 'return:12:51'))));
	$audit = pg_return_stock_audit(array(51 => $lines[51]), array(51 => array('reason' => 'Glass cracked')));

	$either = lang(array('string' => '{var:1} in no stock: kept by the buyer or thrown away', 'vars' => array(4)));
	pg_assert_same('Cup: ' . $either . '; Pot: ' . $fit(2, 1), pg_return_stock_line_text($lines[51]), 'read back later, no move says which');
	pg_assert_same('Cup: ' . $nowhere . ' (Glass cracked); Pot: ' . $fit(2, 1), $audit['stock'][51]);

	// Sets counted without their parts have no words of their own for the
	// units that are not fit: the reason ends the line.
	$lines = returns_stock_test_lines(array('set' => array('fit_quantity' => 1), 'kept' => false, 'default' => 0));
	$audit = pg_return_stock_audit(array(51 => $lines[51]), array(51 => array('reason' => 'Glass cracked')));

	pg_assert_same(pg_return_stock_line_text($lines[51]) . ' (Glass cracked)', $audit['stock'][51]);
}

function test_returns_stock_one_writer_inside_one_transaction()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
	pg_assert_same(0, preg_match('/UPDATE products|(?:UPDATE|INSERT INTO|DELETE FROM) product_stock|INSERT INTO stock_moves/', $source), 'no second path to the stock');

	foreach (array('pg_return_stock_save', 'pg_return_stock_move') as $name) {
		$body = returns_stock_test_source('includes/fn/returns_stock.php', $name);
		$start = strpos($body, 'START TRANSACTION');
		$hold = strpos($body, 'pg_stock_closed_hold()');
		$write = strpos($body, 'pg_return_stock_write(');
		pg_assert_true(($start !== false) && ($start < $hold) && ($hold < $write) && ($write < strpos($body, 'COMMIT')), $name . ': the locations are held before a stock row is locked');
	}

	$announce = returns_stock_test_source('includes/fn/returns_stock.php', 'pg_return_stock_announce');
	pg_assert_true(strpos($announce, 'pg_stock_give_waiting(') < strpos($announce, 'pg_product_stock_changed('), 'waiting orders first');
	pg_assert_true(strpos($announce, "\$product['after'] === \$product['before']") < strpos($announce, 'pg_stock_give_waiting('), 'units at a closed location announce nothing');

	$staff = returns_stock_test_source('includes/fn/returns.php', 'pg_return_staff_move');
	pg_assert_true(strpos($staff, 'RELEASE_LOCK') < strpos($staff, 'pg_return_stock_announce('), 'announced once the lock is let go');
}

function test_returns_stock_screen_reads_its_own_fields()
{
	$lines = returns_stock_test_lines();
	$html = pg_return_stock_fields_html($lines, returns_stock_test_locations(), 'returns_stock_test_value');

	foreach (array('fit_50', 'fit_into_50', 'unfit_into_50', 'unfit_reason_50', 'part_51_72', 'part_51_73', 'fit_into_51') as $name) {
		pg_assert_contains('name="' . $name . '"', $html);
	}

	pg_assert_same(array('', '2'), array((string) pg_return_stock_posted($lines, array('unfit_reason_50' => ''))[50]['fit_quantity'], pg_return_stock_posted($lines, array('unfit_reason_50' => '', 'fit_50' => ' 2 '))[50]['fit_quantity']));
	pg_assert_same(array(), pg_return_stock_posted($lines, array('fit_50' => '2')), 'a page drawn before the fields says nothing');
	pg_assert_same(array(1, 2), array_keys(pg_return_stock_places(returns_stock_test_locations(), true)), 'on and open to sale');
	pg_assert_same(array(3), array_keys(pg_return_stock_places(returns_stock_test_locations(), false)));

	$plain = pg_return_stock_fields_html(returns_stock_test_lines(array('default' => 0)), array(), 'returns_stock_test_value');
	pg_assert_false(strpos($plain, '<select') !== false, 'a site without locations is offered none');
	pg_assert_same('', pg_return_stock_fields_html(array(50 => returns_stock_test_lines(array('product' => array('inventory' => '0')))[50]), returns_stock_test_locations(), 'returns_stock_test_value'), 'an untracked product is asked nothing');
	pg_assert_contains('FORMKEYS', pg_return_stock_card_html($lines, returns_stock_test_locations(), 'returns_stock_test_value', 'FORMKEYS', false));
}

function test_returns_stock_assistant_entries()
{
	pg_assert_same(array(50 => array('fit_quantity' => 2, 'parts' => array(), 'location' => 1, 'unfit_location' => 3, 'reason' => 'cracked glass')), ws_ai_store_return_goods(array('50 fit=2 into=1 unfit_into=3 reason=cracked glass')));
	pg_assert_same(array(72 => 3, 73 => 2), ws_ai_store_return_goods(array('51/72 fit=3 into=2', '51/73 fit=2'))[51]['parts']);

	$set = ws_ai_store_return_goods(array('51/72 fit=3 kept=1 into=2', '51/74 kept=0'))[51];
	pg_assert_same(array(array(72 => 3), array(72 => 1, 74 => 0), 2), array($set['parts'], $set['kept'], $set['location']));

	foreach (array('50 kept=1', '50 fit=1 kept=1', '51/72', '51/72 into=2') as $entry) {
		pg_assert_same(null, ws_ai_store_return_goods(array($entry)), $entry);
	}

	pg_assert_same(null, ws_ai_store_return_goods(array('51/74 kept=1', '51/74 fit=1')), 'one part twice');

	foreach (array('50', '50 fit=two', 'all fit=2', '50 fit=2 to=1') as $entry) {
		pg_assert_same(null, ws_ai_store_return_goods(array($entry)), $entry);
	}

	pg_assert_same(null, ws_ai_store_return_goods(array('50 fit=2', '50 fit=1')), 'one line twice');
	pg_assert_same('', ws_ai_store_return_refusal('approved', array('status' => 'received', 'goods' => array('50 fit=2')), array('received')));
	pg_assert_true(ws_ai_store_return_refusal('received', array('status' => 'closed', 'goods' => array('50 fit=2')), array('closed')) !== '');
}
