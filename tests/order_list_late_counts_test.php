<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counts of the Orders list's quick filters over a period of many orders
 * (includes/fn/order_list_late_counts.php): when they come after the screen,
 * the places that wait for them, and that the first reading without them says
 * the same of the list as the whole one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_late_counts.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/order_list_figures_test.php');

function test_order_list_late_counts_leave_the_lists_figures_alone()
{
	$db = _order_list_figures_db();

	if ($db === null) {
		return;
	}

	$read = function ($filter, $quick, $counts) use ($db) {
		$st = $db->query(pg_order_list_figures_sql($filter, $quick, 'orders.order_date % 3', false, true, $counts));
		pg_assert_true($st !== false, 'the figures run');
		return pg_order_list_figures($st ? $st->fetchAll(PDO::FETCH_ASSOC) : array(), $quick);
	};

	foreach (array('', "AND (orders.status = 'complete')") as $status) {
		foreach (array('', 'awaiting_payment', 'to_ship', 'shipped', 'delivered') as $quick) {
			$filter = _order_list_figures_filter($status, '', '', $quick, true);
			$whole = $read($filter, $quick, true);
			$first = $read($filter, $quick, false);
			$own = 'n_' . (($quick === '') ? 'all' : $quick);
			// To ship reads its own orders alone, so it cannot say All.
			if ($quick !== 'to_ship') {
				pg_assert_same($whole['quick']['n_all'], $first['quick']['n_all'], $quick . ': the count of All');
			}

			pg_assert_same($whole['quick'][$own], $first['quick'][$own], $quick . ': its own count');
			pg_assert_same($whole['quick'], $read(_order_list_figures_filter($status, '', '', '', true), '', true)['quick'], $quick . ': the later request counts the same');
			unset($whole['quick'], $first['quick']);
			ksort($whole['buckets']);
			ksort($first['buckets']);
			pg_assert_same($whole, $first, $quick . ': the figures');
		}
	}
}

function test_order_list_late_counts_do_not_walk_the_lines_first()
{
	$sql = pg_order_list_figures_sql(_order_list_figures_filter('', '', '', '', true), '', "''", false, true, false);
	pg_assert_false(strpos($sql, 'shipping_tracking_numbers AS p ON') !== false, 'no walk over the parcels');
}

function test_order_list_late_counts_follow_the_number_of_orders()
{
	$db = _order_list_figures_db();

	if ($db === null) {
		return;
	}

	$filter = _order_list_figures_filter('', '', '', '', true) + array('date_type' => 'order_date');
	$n = (int) $db->query('SELECT COUNT(*) FROM orders ' . $filter['where_period'])->fetchColumn();
	$above = function ($limit) use ($db, $filter) {
		$probes = pg_order_list_late_probes($filter, $limit);
		pg_assert_same(1, count($probes), 'the order date needs one question');
		return (bool) $db->query($probes[0])->fetchColumn();
	};
	pg_assert_true($n > 1, 'the period has orders');
	pg_assert_true($above($n - 1), 'more orders than the limit');
	pg_assert_false($above($n), 'as many as the limit');

	$ship = pg_order_list_late_probes(array('date_type' => 'ship_date', 'where_period' => "WHERE (ship_tos.ship_date >= '2026-01-01')"), 7);
	pg_assert_same('SELECT 1 FROM orders LIMIT 1 OFFSET 7', $ship[0], 'a small shop is not asked for its ship dates');
	pg_assert_contains('LEFT JOIN ship_tos ON orders.id = ship_tos.order_id WHERE (ship_tos.', $ship[1], 'the ship dates are joined');

	foreach (array('to_ship', 'shipped', 'delivered', 'proof') as $quick) {
		pg_assert_true(pg_order_list_figures_late($quick), $quick . ' walks over the lines, so its figures wait too');
	}

	foreach (array('', 'awaiting_payment') as $quick) {
		pg_assert_false(pg_order_list_figures_late($quick), 'the figures of "' . $quick . '" need no line');
	}
}

function test_order_list_late_counts_places_wait()
{
	$known = array('n_all' => 163903, 'n_awaiting_payment' => 12, 'n_to_ship' => 0);
	$html = pg_order_list_quick_late_html('awaiting_payment', $known, 'abc', true);
	$plain = pg_order_list_quick_html('awaiting_payment', array('n_proof' => 1, 'n_no_certificate' => 1, 'n_hand_over' => 1), 'abc');

	pg_assert_same(6, substr_count($html, 'data-count="'), 'All and the one in use have their count');
	pg_assert_same(6, substr_count($html, '<span class="spinner-border" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Loading...')) . '</span>'), 'each mark has a name');
	pg_assert_contains('>' . pg_format_number(12, 0) . '</span>', $html, 'the count in use');
	pg_assert_contains('--pg-seg-count-width: ' . strlen(pg_format_number(163903, 0)) . 'ch', $html, 'the place is as wide as All');
	pg_assert_contains('aria-busy="true"', $html, 'the strip says it waits');
	pg_assert_contains('data-src="view_orders.php?counts=1&amp;list_tab=abc"', $html, 'asked with the filters of the page');

	// The same filters, in their order, as the strip drawn whole.
	$links = function ($strip) {
		preg_match_all('/<a class="([^"]*)"[^>]* href="([^"]*)">([^<]*)/', $strip, $found);
		return array($found[1], $found[2], array_map('trim', $found[3]));
	};
	pg_assert_same($links($plain), $links($html), 'the filters of the whole strip');

	pg_assert_same(1, substr_count(pg_order_list_quick_late_html('', $known, 'abc', false), '<a class="pg-seg-item" hidden href="view_orders.php?quick=proof'), 'no proofs, no filter until one is counted');
	pg_assert_false(strpos($html, ' hidden href="view_orders.php?quick=proof') !== false, 'a shop with proofs has it at once');

	// Rows drawn before their figures: no count is known yet, All included.
	$none = pg_order_list_quick_late_html('to_ship', array(), 'abc', true, 1000000);
	pg_assert_same(8, substr_count($none, 'class="spinner-border"'), 'every filter waits');
	pg_assert_contains('data-count="all"', $none, 'All too');
	pg_assert_contains('--pg-seg-count-width: ' . strlen(pg_format_number(1000000, 0)) . 'ch', $none, 'as wide as the most there can be');
}

// The reads that ask To ship alone keep the orders, the total, the days and
// what the filters hide of the whole reading: over parcels, returns, refunds,
// cancelled lines and pre-orders, one order at a time and from the lines.
function test_order_list_to_ship_alone_says_what_the_whole_reading_says()
{
	$seen = 0;

	foreach (array(_order_list_quick_samples(), _order_list_quick_states()[0], _order_list_goods_seeded(300)) as $set => $orders) {
		$db = _order_list_figures_db($orders);

		if ($db === null) {
			return;
		}

		$db->exec('CREATE INDEX lines ON order_items (order_id)');
		$db->exec('CREATE INDEX parcels ON shipping_tracking_numbers (order_id, ship_to_id)');
		$db->exec('CREATE INDEX refunds ON order_refunds (order_id)');
		_order_list_late_preorders($db);
		$kept = array();

		foreach (array(false, true) as $preorders) {
			foreach (array(array('', ''), array("AND (orders.status = 'complete')", "AND (orders.type = 'online')")) as $shape) {
				$filter = _order_list_figures_filter($shape[0], $shape[1], '', 'to_ship', true);
				$filter['where_period'] = $filter['where'] = 'WHERE (orders.order_date >= 1003) AND (orders.order_date <= 1250)';
				$filter['where_previous_period'] = $filter['where_period'];
				$filter['preorder_known'] = $preorders;
				$read = function ($from_lines, $previous, $counts) use ($db, $filter) {
					$sql = pg_order_list_figures_sql(array('from_lines' => $from_lines) + $filter, 'to_ship', 'orders.id', $previous, true, $counts);
					$st = $db->query($sql);
					pg_assert_true($st !== false, 'the figures run');
					$figures = pg_order_list_figures($st ? $st->fetchAll(PDO::FETCH_ASSOC) : array(), 'to_ship');
					$figures['quick'] = $figures['quick']['n_to_ship'] ?? 0;
					ksort($figures['buckets']);

					return $figures;
				};
				$what = 'set ' . $set . ($preorders ? ', pre-orders' : '') . (($shape[0] === '') ? '' : ', Status and Type');
				$whole = $read(false, false, true);
				$seen += $whole['n'];
				$kept[$shape[0]][(int) $preorders] = $whole['n'];

				// The buckets are the orders' ids.
				pg_assert_same($whole, $read(false, false, false), $what . ': one order at a time');
				pg_assert_same($whole, $read(true, false, false), $what . ': from the lines');

				$before = $read(true, true, true);
				pg_assert_same(array($whole['n'], $whole['total']), array($before['n'], $before['total']), $what . ': the period before');
			}
		}

		pg_assert_true($kept[''][1] < $kept[''][0], 'set ' . $set . ': some orders wait for their pre-order day');
	}

	pg_assert_true($seen > 100, 'the sets hold orders to ship');
}

// Lines sold on pre-order: the product of one half comes out later, that of
// the other is out.
function _order_list_late_preorders($db)
{
	$db->exec('ALTER TABLE order_items ADD COLUMN preorder_date TEXT');
	$db->exec('ALTER TABLE order_items ADD COLUMN product_id INT DEFAULT 0');
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)');
	$db->exec("INSERT INTO products VALUES (1, 1, 0, 1, '2026-12-20'), (2, 1, 0, 1, '2026-11-01')");
	$db->exec("UPDATE order_items SET product_id = 1 + (order_id % 2), preorder_date = '2026-12-20' WHERE order_id % 4 < 2");
}

function test_order_list_late_counts_are_written_as_the_panel_does()
{
	pg_assert_same(
		array('all' => pg_format_number(9999, 0), 'awaiting_payment' => '0', 'to_ship' => pg_format_number(1170, 0), 'shipped' => '3', 'delivered' => '0', 'proof' => '0', 'no_certificate' => '0', 'hand_over' => '0'),
		pg_order_list_late_counts(array('n_all' => 9999, 'n_to_ship' => 1170, 'n_shipped' => 3)),
		'every filter with its number');
}

function test_order_list_late_request_is_gated_and_holds_nothing()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php');
	$reply = strpos($screen, 'pg_order_list_late_reply($user');
	pg_assert_true(($reply !== false) && (strpos($screen, 'validate_ecommerce_access($user);') < $reply), 'the rights of the list come first');
	pg_assert_true($reply < strpos($screen, 'pg_order_page_list_opening_state('), 'none of the request is kept as a filter');

	$figures = strpos($screen, 'pg_order_list_late_figures_reply($user');
	pg_assert_true(($figures !== false) && (strpos($screen, 'validate_ecommerce_access($user);') < $figures) && ($figures < strpos($screen, 'pg_order_page_list_opening_state(')), 'the figures stand behind the same rights');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_list_late_counts.php');

	foreach (array('pg_order_list_late_reply', 'pg_order_list_late_figures_reply') as $name) {
		$body = substr($source, strpos($source, 'function ' . $name . '('));
		pg_assert_true(strpos($body, 'session_write_close();') < strpos($body, 'pg_order_list_figures_read('), $name . ' closes the session before the counting');
	}
}

// What the real screen answers to the request of one user, whose row the
// database holds as given at that moment; null when PHP cannot be started.
function _order_list_late_asked($role, $commerce, $drawn, $what = 'counts')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_list_late_request_run.php') . ' ' . (int) $role . ' ' . $commerce . ' ' . ($drawn ? '1' : '0') . ' ' . $what, $lines);

	return json_decode(implode("\n", $lines), true);
}

function test_order_list_late_counts_are_refused_without_the_commerce_right()
{
	$asked = _order_list_late_asked(3, 'no', false);

	if ($asked === null) {
		pg_assert_true(!function_exists('exec'), 'the screen answered');
		return;
	}

	pg_assert_same(array('answer' => 'REFUSED Access denied. Go back.', 'queries' => 0), $asked, 'a refusal, no number, nothing counted');
	pg_assert_same(array('answer' => '{"counts":null}', 'queries' => 0), _order_list_late_asked(3, 'yes', false), 'a list this user never drew has no counts');
	pg_assert_same(array('answer' => 'REFUSED Access denied. Go back.', 'queries' => 0), _order_list_late_asked(3, 'no', false, 'figures'), 'the figures are refused the same way');
	pg_assert_same(array('answer' => '{"places":null}', 'queries' => 0), _order_list_late_asked(3, 'yes', false, 'figures'), 'nor any figures');
}

function test_order_list_late_counts_are_refused_once_the_right_is_taken_away()
{
	// The page drew the list while the user had the right.
	$before = _order_list_late_asked(3, 'yes', true);

	if ($before === null) {
		pg_assert_true(!function_exists('exec'), 'the screen answered');
		return;
	}

	pg_assert_same(1, $before['queries'], 'with the right the orders are counted');
	pg_assert_same('7143', preg_replace('/\D/', '', (string) json_decode($before['answer'], true)['counts']['to_ship']), 'and the number comes back');

	// The same session, the right gone from the user's row.
	pg_assert_same(array('answer' => 'REFUSED Access denied. Go back.', 'queries' => 0), _order_list_late_asked(3, 'no', true), 'a refusal, no number, nothing counted');

	$figures = _order_list_late_asked(3, 'yes', true, 'figures');
	$answer = json_decode($figures['answer'], true);
	pg_assert_same(2, $figures['queries'], 'the list and the period before are read');
	pg_assert_same(array('to_ship', 7143, '7143'), array($answer['code'], $answer['total'], preg_replace('/\D/', '', $answer['places']['count'])), 'and the figures come back');
	pg_assert_same(array(7143, 7143), array(array_sum($answer['spark']['counts']), max($answer['spark']['counts'])), 'the sparkline holds them on their day');
	pg_assert_same(count($answer['spark']['labels']), count($answer['spark']['totals']), 'an empty month is 0');
	pg_assert_same(array('answer' => 'REFUSED Access denied. Go back.', 'queries' => 0), _order_list_late_asked(3, 'no', true, 'figures'), 'no figure once the right is gone');
}

function test_order_list_late_places()
{
	foreach (array('total', 'count') as $name) {
		pg_assert_contains('data-late="' . $name . '"', pg_order_list_late_place($name), $name);
		pg_assert_contains(pg_order_list_late_mark_html(), pg_order_list_late_place($name), $name . ' shows the waiting mark');
	}

	pg_assert_same('<div class="pg-orders-late-line" data-late="hidden"></div>', pg_order_list_late_place('hidden'), 'a line of its own keeps its height');

	$zero = pg_order_list_figures(array(), 'to_ship');
	pg_assert_same(array('total', 'count', 'change_total', 'change_count', 'hidden', 'refunded'), array_keys(pg_order_list_late_places($zero, $zero, 'abc')), 'every place has its answer');
}

function test_order_list_late_spark_days()
{
	$state = array('start_month' => 1, 'start_day' => 30, 'start_year' => 2026, 'stop_month' => 2, 'stop_day' => 2, 'stop_year' => 2026);
	$keys = pg_order_list_spark_days($state)['keys'];
	pg_assert_same(array('2026-01-30', '2026-01-31', '2026-02-01', '2026-02-02'), array_keys($keys), 'a day each');
	pg_assert_same(array('2025-01', '2025-02'), array_slice(array_keys(pg_order_list_spark_days(array('start_year' => 2025, 'start_day' => 30) + $state)['keys']), 0, 2), 'a month each past a year, none left out after the 30th');
}

// The table drawn before its rows are counted says so; 0 would be a count.
function test_order_list_late_total_is_left_empty()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
	$source = pg_list_table_source(array('list' => 'view_orders', 'columns' => array('name' => array('heading' => 'Name'))));
	$total = function ($total) use ($source) {
		preg_match('/ data-pg-list-total="([^"]*)"/', pg_list_table_html($source, array('rows' => array(), 'next' => null, 'total' => $total), 'Orders'), $found);
		return $found[1];
	};
	pg_assert_same(array('', '0', '1187'), array($total(null), $total(0), $total(1187)));
}

// The list, its next rows, its figures in both forms, the number on its quick
// filter and the main menu's count ask one rule: an order in one of them is in
// all. With units left, an address sent of two and a pre-order not out yet.
function test_order_list_to_ship_agrees_with_the_menu()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_list_to_ship_agrees_run.php') . ' 2>&1', $lines);
	$seen = json_decode(implode("\n", $lines), true);

	if (!pg_assert_true(is_array($seen), implode("\n", $lines))) {
		return;
	}

	$to_ship = array(
		'nothing sent',
		'units left, in the shop',
		'one address sent of two',
		'one address sent, one with units in the shop',
		'a pre-order not out, the other address unsent',
		'a pre-order that is out',
	);

	pg_assert_same($to_ship, $seen['rows'], 'the list');
	pg_assert_same($to_ship, $seen['next'], 'its next rows');
	pg_assert_same(true, $seen['next_differs'], 'which ask the lines of one order at a time');

	foreach (array('menu', 'whole', 'by_order', 'from_lines', 'count') as $reading) {
		pg_assert_same(count($to_ship), $seen[$reading], $reading);
	}

	pg_assert_same(null, $seen['refused'], 'no source without the Commerce right');
}
