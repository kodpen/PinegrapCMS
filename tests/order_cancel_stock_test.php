<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock of a cancelled order (includes/fn/order_cancel_stock.php):
 * the units that have not left the shop go back, those that left only when
 * asked for, a set's components too, and a restore takes again what went back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');

function _order_cancel_stock_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// Each story: the stock (lamps, boxes) after the sale, the order's lines as
// product (1 lamp, 2 box, 3 untracked, 4 set), quantity, shipped, taken and
// parts, and by hand what is offered and the stock once it is cancelled.
function _order_cancel_stock_stories()
{
	$none = array(array(1, 2, 0, 2), array(2, 2, 0, 2));
	$part = array(array(1, 2, 1, 2), array(2, 2, 0, 2));
	$all = array(array(1, 2, 2, 2), array(2, 2, 2, 2));
	// Three sets of two lamps and a box, one set sent: 2 lamps and 1 box left.
	$set = array(array(4, 3, 1, 0, array(array(1, 2, 6), array(2, 1, 3))));
	$sale = array(14, 41);

	return array(
		'nothing sent'                       => array(array('stock' => $sale, 'lines' => $none), array(4, 0), array(16, 43)),
		'nothing sent, first off'            => array(array('stock' => $sale, 'lines' => $none, 'here' => false), array(4, 0), $sale),
		'part sent, nobody asked'            => array(array('stock' => $sale, 'lines' => $part, 'number' => true), array(3, 1), array(15, 43)),
		'part sent, first on, second off'    => array(array('stock' => $sale, 'lines' => $part, 'number' => true, 'here' => true), array(3, 1), array(15, 43)),
		'part sent, both on'                 => array(array('stock' => $sale, 'lines' => $part, 'number' => true, 'here' => true, 'sent' => true), array(3, 1), array(16, 43)),
		'part sent, first off, second on'    => array(array('stock' => $sale, 'lines' => $part, 'number' => true, 'here' => false, 'sent' => true), array(3, 1), array(15, 41)),
		'part sent, both off'                => array(array('stock' => $sale, 'lines' => $part, 'number' => true, 'here' => false), array(3, 1), $sale),
		'part sent, no number'               => array(array('stock' => $sale, 'lines' => $part), array(3, 1), array(15, 43)),
		'all sent'                           => array(array('stock' => $sale, 'lines' => $all, 'number' => true), array(0, 4), $sale),
		'all sent, second on'                => array(array('stock' => $sale, 'lines' => $all, 'number' => true, 'sent' => true), array(0, 4), array(16, 43)),
		'a number, nothing typed'            => array(array('stock' => $sale, 'lines' => array(array(1, 2, null, 2)), 'number' => true), array(0, 2), $sale),
		'an untracked line beside'           => array(array('stock' => $sale, 'lines' => array(array(3, 3, 1, 0), array(1, 2, 1, 2)), 'number' => true), array(1, 1), array(15, 41)),
		'a set sent in part'                 => array(array('stock' => array(10, 30), 'lines' => $set, 'number' => true), array(6, 3), array(14, 32)),
		'a set, both on'                     => array(array('stock' => array(10, 30), 'lines' => $set, 'number' => true, 'sent' => true), array(6, 3), array(16, 33)),
		'a set, first off, second on'        => array(array('stock' => array(10, 30), 'lines' => $set, 'number' => true, 'here' => false, 'sent' => true), array(6, 3), array(12, 31)),
		'three asked, two taken, one sent'   => array(array('stock' => array(0, 30), 'lines' => array(array(1, 3, 1, 2)), 'number' => true), array(1, 1), array(1, 30)),
		'a line with no figure, one of two'  => array(array('stock' => array(5, 30), 'lines' => array(array(1, 2, 1, null)), 'number' => true), array(1, 1), array(6, 30)),
		'the sent unit came back by a return' => array(array('stock' => array(5, 30), 'lines' => array(array(1, 4, 1, 4)), 'number' => true, 'settled' => 1, 'sent' => true), array(3, 0), array(8, 30)),
		'two of four returned, one was sent' => array(array('stock' => array(5, 30), 'lines' => array(array(1, 4, 1, 4)), 'number' => true, 'settled' => 2, 'sent' => true), array(2, 0), array(7, 30)),
		'one of two sent ones returned'      => array(array('stock' => array(5, 30), 'lines' => array(array(1, 4, 2, 4)), 'number' => true, 'settled' => 1, 'sent' => true), array(2, 1), array(8, 30)),
		'a counter sale'                     => array(array('stock' => array(5, 30), 'lines' => array(array(1, 2, null, 2)), 'type' => 'local'), array(2, 0), array(7, 30)),
		'a counter pre-order, none came in'  => array(array('stock' => array(5, 30), 'lines' => array(array(1, 2, 0, 0)), 'type' => 'local'), array(0, 0), array(5, 30)),
		'a counter pre-order, one of two in' => array(array('stock' => array(5, 30), 'lines' => array(array(1, 2, 0, 1)), 'type' => 'local'), array(1, 0), array(6, 30)),
		'an old order with nothing recorded' => array(array('stock' => array(5, 30), 'lines' => array(array(1, 2, null, 2)), 'days' => 200), array(2, 0), array(7, 30)),
	);
}

function test_order_cancel_stock_stories()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$stories = _order_cancel_stock_stories();
	$file = tempnam(sys_get_temp_dir(), 'pgcs');
	file_put_contents($file, json_encode(array_map(function ($story) { return $story[0]; }, $stories)));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	foreach ($stories as $name => $story) {
		list($case, $offer, $stock) = $story;
		$left = $seen[$name];
		$back = array_sum($stock) - array_sum($case['stock']);

		pg_assert_same(array('here' => $offer[0], 'sent' => $offer[1]), $left['offer'], $name . ': what the box offers');
		pg_assert_same($stock, $left['cancelled'], $name . ': the stock after the cancel');
		pg_assert_same($back, $left['units'], $name . ': the units answered');
		pg_assert_same(array($back, 0), array($left['restored']['taken'], $left['restored']['short']), $name . ': a restore takes again what went back');
		pg_assert_same($case['stock'], $left['after restore'], $name . ': no more and no less');
		pg_assert_same($stock, $left['cancelled again'], $name . ': cancelled after the restore');
	}
}

function test_order_cancel_stock_sent_units()
{
	$units = array(
		5 => array('sent' => 1, 'ordered' => 2, 'known' => true),
		6 => array('sent' => 0, 'ordered' => 2, 'known' => true),
		7 => array('sent' => 0, 'ordered' => 3, 'known' => false),
	);

	pg_assert_same(array(5 => 1), pg_order_cancel_stock_sent($units, false), 'nothing recorded counts as still here');
	pg_assert_same(array(), pg_order_cancel_stock_sent($units, true), 'a counter sale\'s goods are expected at the counter');
}

function test_order_cancel_stock_parts()
{
	pg_assert_same(array('here' => 3, 'sent' => 1), pg_stock_put_back_parts(4, 1, 1, 0));
	pg_assert_same(array('here' => 4, 'sent' => 2), pg_stock_put_back_parts(6, 2, 1, 0), 'two in a set');
	pg_assert_same(array('here' => 0, 'sent' => 0), pg_stock_put_back_parts(2, 1, 2, 2), 'sent and settled by a return');
	pg_assert_same(array('here' => 0, 'sent' => 1), pg_stock_put_back_parts(1, 1, 3, 0), 'never more than the sale took');
}

// Every way to cancel goes through the one function, and only the box, the
// API, a marketplace's own cancel and a proposed change (which a person sees
// on its card) ever ask for the sent units.
function test_order_cancel_stock_every_path()
{
	pg_assert_contains("pg_order_cancel_stock_back(\$order_id, \$put_stock_back, !empty(\$ask['sent_stock_back']), \$stock_source)", _order_cancel_stock_source('includes/fn/ecommerce.php'));
	pg_assert_contains("true, 0, false, true, null, null, null, array('sent_stock_back' => true))", _order_cancel_stock_source('includes/api/outbound/orders.php'), 'a marketplace\'s own cancel gives all');
	pg_assert_contains("array('sent_stock_back' => !empty(\$params['put_sent_stock_back']))", _order_cancel_stock_source('includes/api/resources/orders.php'));
	pg_assert_contains("array('sent_stock_back' => \$stock['sent'])", _order_cancel_stock_source('includes/workspace/changes.php'));
	pg_assert_contains("array('sent_stock_back' => (\$cancel_put_sent_stock_back === true))", _order_cancel_stock_source('view_order.php'));
	pg_assert_contains('$cancel_stock_offer = pg_order_cancel_stock_offer($cancel_order_id);', _order_cancel_stock_source('view_order.php'));
	pg_assert_contains('pg_order_cancel_stock_switches($cancel_stock_offer, $order_is_local)', _order_cancel_stock_source('view_order.php'));

	foreach (array('cancel_order.php', 'edit_orders.php', 'job.php', 'includes/fn/order_refund.php', 'includes/fn/form_fee_delete.php') as $path) {
		pg_assert_false(strpos(_order_cancel_stock_source($path), 'sent_stock_back'), $path . ' asks nobody, so the sent units stay out');
	}
}

function test_order_cancel_stock_loose_set_parts_left_with_the_parcel()
{
	// Three sets of two pralines, two sent, the third's pralines in the same box.
	pg_assert_same(array('here' => 0, 'sent' => 6), pg_stock_put_back_parts(6, 2, 2, 0, 2));
	pg_assert_same(array('here' => 2, 'sent' => 4), pg_stock_put_back_parts(6, 2, 2, 0));
	pg_assert_same(array('here' => 0, 'sent' => 4), pg_stock_put_back_parts(6, 2, 2, 1, 2), 'one sent set came back');
	$row = array('item' => 1, 'each' => 2, 'inventory' => '1', 'stock_taken' => 6, 'asked' => 6, 'settled' => 0);
	pg_assert_same(array('here' => 0, 'sent' => 6), pg_order_cancel_stock_split(array($row + array('loose' => 2)), array(1 => 2)));
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');
	$units = array(1 => array('known' => true, 'sent' => 2, 'ordered' => 3));
	pg_assert_same(0, pg_order_delete_stock_offer(array($row + array('loose' => 2)), $units)['here']);
}
