<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the figures of the orders list (includes/fn/order_list_figures.php):
 * the one query over the period, run on an in-memory SQLite copy of the
 * tables, says what a query for each figure says, with every filter, and the
 * light walk that settles most orders never disagrees with the full rules.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_figures.php');
require_once(__DIR__ . '/order_list_quick_test.php');

/** The quick filters' sample orders with a type, a contact and a refund each. */
function _order_list_figures_db($orders = null)
{
	$db = _order_list_quick_db(($orders === null) ? _order_list_quick_samples() : $orders);

	if ($db === null) {
		return null;
	}

	$if = function ($condition, $yes, $no) {
		return $condition ? $yes : $no;
	};

	if (method_exists($db, 'createFunction')) {
		$db->createFunction('IF', $if);
	} else {
		$db->sqliteCreateFunction('IF', $if);
	}

	$db->exec("ALTER TABLE orders ADD COLUMN type TEXT DEFAULT 'online'");
	$db->exec('ALTER TABLE orders ADD COLUMN contact_id INT DEFAULT 0');
	$db->exec('ALTER TABLE orders ADD COLUMN refunded_amount INT DEFAULT 0');
	$db->exec('ALTER TABLE order_items ADD COLUMN proof_required INT DEFAULT 0');
	$db->exec('CREATE TABLE order_item_proofs (id INTEGER PRIMARY KEY, order_item_id INT, status TEXT)');
	$db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT)');
	$db->exec("INSERT INTO contacts VALUES (1, 'Ada'), (2, 'Can')");
	$db->exec("UPDATE orders SET type = CASE WHEN id % 5 = 0 THEN 'local' WHEN id % 7 = 0 THEN 'marketplace' ELSE 'online' END, contact_id = id % 3");

	return $db;
}

/** A filter as pg_order_page_list_filter() answers it. */
function _order_list_figures_filter($status, $type, $rest, $quick, $status_ready, $where = '', $join = '')
{
	$quick_sql = pg_order_list_quick_sql($quick, '2026-11-22', true, $status_ready, null, null, null, true);
	$period = 'WHERE (orders.order_date >= 1010) AND (orders.order_date <= 1050)';

	return array(
		'where' => $period . $where,
		'where_period' => $period,
		'where_previous_period' => 'WHERE (orders.order_date >= 1000) AND (orders.order_date <= 1009)',
		'status' => $status,
		'type_only' => $type,
		'type_without_quick' => $type . $rest,
		'type' => $type . $rest . (($quick_sql === '') ? '' : ' AND ' . $quick_sql),
		'joins' => array('order_items' => $join, 'ship_tos' => ''),
		'today' => '2026-11-22',
		'paid_known' => true,
		'status_ready' => $status_ready,
	);
}

function test_order_list_figures_say_what_a_query_each_says()
{
	$db = _order_list_figures_db();

	if ($db === null) {
		return;
	}

	$one = function ($sql) use ($db) {
		$st = $db->query($sql);
		pg_assert_true($st !== false, 'the query runs');
		return $st ? (array) $st->fetch(PDO::FETCH_ASSOC) : array();
	};
	$lines = ' LEFT JOIN order_items ON orders.id = order_items.order_id';
	$user = " LEFT JOIN contacts ON orders.contact_id = contacts.id";
	$shapes = array(
		'plain' => array('', '', '', '', ''),
		'status' => array("AND (orders.status = 'complete')", '', '', '', ''),
		'type' => array("AND (orders.status <> 'incomplete')", "AND (orders.type = 'online')", '', '', ''),
		'profit filter' => array("AND (orders.status = 'complete')", "AND (orders.type = 'online')", ' AND (orders.id % 2 = 0)', '', ''),
		'a joined line' => array('', '', '', ' AND (order_items.quantity > 0)', $lines),
		'a contact' => array('', '', '', " AND (contacts.first_name = 'Ada')", ''),
	);

	foreach (array(true, false) as $ready) {
		foreach ($shapes as $name => $shape) {
			foreach (array_keys(pg_order_list_quick_filters()) as $quick) {
				if ($quick === 'proof') {
					continue;
				}

				$what = $name . ', ' . ($quick === '' ? 'All' : $quick) . ($ready ? '' : ', no parcel status');
				$filter = _order_list_figures_filter($shape[0], $shape[1], $shape[2], $quick, $ready, $shape[3], $shape[4]);
				$from = 'FROM orders' . $user . $filter['joins']['order_items'] . ' ';
				$list = 'SELECT DISTINCT orders.id, orders.total, orders.order_date ' . $from;
				$cells = $db->query(pg_order_list_figures_sql($filter, $quick, 'orders.order_date % 3', false, true));
				pg_assert_true($cells !== false, $what . ': the figures run');
				$figures = pg_order_list_figures($cells ? $cells->fetchAll(PDO::FETCH_ASSOC) : array(), $quick);

				$all = $one('SELECT COUNT(*) AS n, COALESCE(SUM(f.total), 0) AS t FROM (' . $list . $filter['where'] . ' ' . $filter['status'] . ' ' . $filter['type'] . ') AS f');
				pg_assert_same(array((int) $all['n'], (int) $all['t']), array($figures['n'], $figures['total']), $what . ': the orders and their total');

				$hidden = $one(pg_order_list_hidden_counts_sql($from . $filter['where'], $filter['status'], $filter['type_only'], substr($filter['type'], strlen($filter['type_only']))));
				pg_assert_same(
					array((int) $hidden['without_type'], (int) $hidden['without_status'], (int) $hidden['without_both']),
					array($figures['without_type'], $figures['without_status'], $figures['without_both']),
					$what . ': what the filters hide'
				);

				$counts = $one(pg_order_list_quick_counts_sql('SELECT DISTINCT orders.id ' . $from . $filter['where'] . ' ' . $filter['status'] . ' ' . $filter['type_without_quick'], $filter['today'], true, $ready, true));

				foreach (array('n_all', 'n_awaiting_payment', 'n_to_ship', 'n_shipped', 'n_delivered') as $count) {
					pg_assert_same((int) $counts[$count], $figures['quick'][$count] ?? 0, $what . ': ' . $count);
				}

				$days = array();

				foreach ($db->query('SELECT f.order_date % 3 AS day, COUNT(*) AS n, SUM(f.total) AS t FROM (' . $list . $filter['where'] . ' ' . $filter['status'] . ' ' . $filter['type'] . ') AS f GROUP BY day')->fetchAll(PDO::FETCH_ASSOC) as $day) {
					$days[$day['day']] = array('n' => (int) $day['n'], 'total' => (int) $day['t']);
				}

				ksort($days);
				ksort($figures['buckets']);
				pg_assert_same($days, $figures['buckets'], $what . ': the days');

				$before = $db->query(pg_order_list_figures_sql($filter, $quick, "''", true, true));
				pg_assert_true($before !== false, $what . ': the period before runs');
				$before = pg_order_list_figures($before ? $before->fetchAll(PDO::FETCH_ASSOC) : array(), $quick);
				$was = $one('SELECT COUNT(*) AS n, COALESCE(SUM(f.total), 0) AS t FROM (' . $list . $filter['where_previous_period'] . $shape[3] . ' ' . $filter['status'] . ' ' . $filter['type'] . ') AS f');
				pg_assert_same(array((int) $was['n'], (int) $was['t']), array($before['n'], $before['total']), $what . ': the period before');
			}
		}
	}
}

// An order the light walk answers for has that state and waits for no proof.
function test_order_list_settled_orders_keep_the_full_rules()
{
	$db = _order_list_figures_db();

	if ($db === null) {
		return;
	}

	$settled = function () use ($db) {
		return $db->query('SELECT orders.id, ' . pg_order_list_settled_sql(true, true) . ' FROM orders')->fetchAll(PDO::FETCH_KEY_PAIR);
	};
	$state = $db->query('SELECT orders.id, COALESCE(' . pg_order_list_quick_sql('state', '2026-11-22', true, true, null, null, null, true) . ', 0) FROM orders')->fetchAll(PDO::FETCH_KEY_PAIR);
	$known = 0;

	foreach ($settled() as $id => $answer) {
		if ($answer !== null) {
			$known++;
			pg_assert_same((int) $state[$id], (int) $answer, 'order ' . $id);
		}
	}

	pg_assert_true($known >= 2, 'some orders are settled');
	pg_assert_same(1, (int) $settled()[8], 'every parcel delivered');
	pg_assert_same(0, (int) $settled()[11], 'no line to an address');

	$db->exec('UPDATE order_items SET proof_required = 1 WHERE order_id = 8');
	pg_assert_same(null, $settled()[8], 'a line that asks for a proof');
	$db->exec('UPDATE order_items SET proof_required = 0');
	$db->exec("INSERT INTO order_item_proofs (order_item_id, status) SELECT MIN(id), 'sent' FROM order_items WHERE order_id = 8");
	pg_assert_same(null, $settled()[8], 'a proof open on a line that asked for none');
	$db->exec("UPDATE order_item_proofs SET status = 'approved'");
	pg_assert_same(1, (int) $settled()[8], 'an approved one waits for nothing');
	pg_assert_same('', pg_order_list_settled_sql(false, true), 'nothing is settled without the parcels\' status');
}

function test_order_list_figures_add_the_cells_up()
{
	$cell = function ($bucket, $status, $type, $awaiting, $proof, $stage, $n) {
		return array('bucket' => $bucket, 'in_status' => $status, 'in_type' => $type, 'awaiting' => $awaiting, 'proof' => $proof, 'stage' => $stage, 'n' => $n, 'total' => $n * 100, 'refunded' => $n, 'other_currency' => 1);
	};
	$cells = array($cell('a', '1', '1', '0', '1', '4', '2'), $cell('b', '1', '1', '1', '0', '3', '3'), $cell('b', '1', '0', '0', '1', '1', '5'), $cell('a', '0', '1', '0', '0', '2', '7'), $cell('a', '0', '0', '0', '0', '0', '11'));

	$all = pg_order_list_figures($cells, '');
	pg_assert_same(array(5, 500, 5, 2), array($all['n'], $all['total'], $all['refunded'], $all['other_currency']), 'the orders Status and Type keep');
	pg_assert_same(array(10, 12, 28), array($all['without_type'], $all['without_status'], $all['without_both']), 'with a filter off');
	pg_assert_same(array('n_all' => 5, 'n_awaiting_payment' => 3, 'n_proof' => 2, 'n_no_certificate' => 0, 'n_to_ship' => 2, 'n_shipped' => 0, 'n_delivered' => 0), $all['quick'], 'the quick filters');
	pg_assert_same(array('a' => array('n' => 2, 'total' => 200), 'b' => array('n' => 3, 'total' => 300)), $all['buckets'], 'the days');

	$proof = pg_order_list_figures($cells, 'proof');
	pg_assert_same(array(2, 7, 2, 7), array($proof['n'], $proof['without_type'], $proof['without_status'], $proof['without_both']), 'narrowed by a quick filter');
	pg_assert_same(5, $proof['quick']['n_all'], 'whose counts are not');
	pg_assert_same(0, pg_order_list_figures(array(), '')['n'], 'no order');
}

function test_order_list_each_order_sql()
{
	pg_assert_same('a AND (CASE WHEN EXISTS (x) THEN 1 ELSE 0 END = 1)', pg_order_list_each_order_sql('a AND EXISTS (x)', array('EXISTS (x)', '', 'EXISTS (y)', 'EXISTS (x)')), 'wrapped once');
}
