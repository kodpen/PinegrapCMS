<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the box of a flow that finds records (records_find,
 * includes/workspace/flow_records_find.php): the fields its conditions
 * compare, the settings it keeps and refuses, a condition of every type as
 * SQL, an age in days on the site's clock, the ready conditions, the sums
 * by currency, the list a For each box walks, and the reach of a role 3
 * owner for each kind. The runs are the box's own SQL on tables in memory
 * (helpers/records_find_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A table whose first row names its columns, the given rows filled up.
function workspace_flow_records_find_test_table($columns, $rows)
{
	$blank = array_fill_keys(array_merge(array('id'), $columns), '');
	$out = array($blank);

	foreach ($rows as $row) {
		$out[] = array_merge($blank, $row);
	}

	return $out;
}

// The columns of a kind's own table the box reads.
function workspace_flow_records_find_test_fields($kind, $more = array())
{
	$columns = array();

	foreach (ws_flow_record_get_fields()[$kind]['fields'] as $field) {
		if (strpos($field[1], '__') !== 0) {
			$columns[] = $field[1];
		}
	}

	return array_values(array_unique(array_merge($columns, $more)));
}

// What an order's kind, its return and what is due of it are read from.
function workspace_flow_records_find_test_order_columns()
{
	return array('charged_currency', 'follows_order_id', 'follows_kind', 'return_paid', 'paid_at', 'transaction_id', 'type', 'gift_card_short', 'refunded_amount', 'erp_invoice_id');
}

// Noon, a number of days ago, on the clock the runs use.
function workspace_flow_records_find_test_ago($days)
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$time = mktime(12, 0, 0, (int) date('n'), (int) date('j') - $days, (int) date('Y'));
	date_default_timezone_set($zone);

	return $time;
}

// Runs the box: each run a viewer and a config.
function workspace_flow_records_find_test_run($tables, $runs)
{
	$file = tempnam(sys_get_temp_dir(), 'pgfind');
	file_put_contents($file, json_encode(array('tables' => $tables, 'runs' => $runs)));
	$command = escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 '
		. escapeshellarg(__DIR__ . '/helpers/records_find_run.php') . ' ' . escapeshellarg($file) . ' 2>&1';
	$printed = (string) shell_exec($command);
	unlink($file);
	$at = strpos($printed, '@@RESULT@@');
	pg_assert_same(0, $at, substr($printed, 0, 600));
	$out = json_decode(substr($printed, 10), true);

	foreach ($out as $place => $result) {
		$out[$place]['ids'] = isset($result['data']) ? array_column(json_decode($result['data']['list'], true), 'record_id') : null;
	}

	return $out;
}

function workspace_flow_records_find_test_config($kind, $conditions = array(), $more = array())
{
	$where = array();

	foreach ($conditions as $condition) {
		$where[] = array('column' => $condition[0], 'op' => $condition[1], 'value' => $condition[2] ?? '');
	}

	return $more + array('record' => $kind, 'where' => json_encode($where), 'match' => 'all', 'dir' => 'asc');
}

// Runs the box for the cases of each viewer ([viewer, cases], a case its
// conditions, the ids the list must hold and more settings), and gives back
// what the other runs gave. One process a call, as one takes a second.
function workspace_flow_records_find_test_cases($tables, $kind, $groups, $more = array())
{
	$runs = array();
	$cases = array();

	foreach ($groups as $group) {
		foreach ($group[1] as $case) {
			$cases[] = $case;
			$runs[] = array('viewer' => $group[0], 'config' => workspace_flow_records_find_test_config($kind, $case[0], $case[2] ?? array()));
		}
	}

	$out = workspace_flow_records_find_test_run($tables, array_merge($runs, $more));

	foreach ($cases as $place => $case) {
		$name = $kind . ' ' . json_encode($case[0]) . ' #' . $place;
		pg_assert_same('', $out[$place]['error'], $name);
		pg_assert_same($case[1], $out[$place]['ids'], $name);
		pg_assert_same(count($case[1]), $out[$place]['data']['count'], $name . ' counted');
	}

	return array_slice($out, count($cases));
}

function workspace_flow_records_find_test_staff()
{
	return array('id' => 1, 'role' => 1, 'member' => true, 'ecommerce' => true, 'contacts' => true, 'forms' => true, 'erp' => true, 'assign' => true, 'board' => true);
}

function workspace_flow_records_find_test_user($more = array())
{
	return $more + array('id' => 7, 'role' => 3, 'member' => true, 'ecommerce' => false, 'contacts' => true, 'forms' => true, 'erp' => false, 'assign' => false, 'board' => false);
}

/* ---------------------------------------------------------------------------
   The fields and the settings
   --------------------------------------------------------------------------- */

function test_find_records_compares_the_fields_a_record_gives()
{
	foreach (ws_flow_record_get_fields() as $kind => $info) {
		$columns = ws_step_records_find_columns($kind);
		$extra = array('product' => array('low_stock'), 'erp_invoice' => array('overdue'))[$kind] ?? array();

		foreach ($info['fields'] as $key => $field) {
			if ($field[0] === 'answers') {
				pg_assert_false(isset($columns[$key]), $kind . '.' . $key);
				continue;
			}

			pg_assert_true(isset($columns[$key]), $kind . '.' . $key);
			$extra[] = $key;

			if (in_array($field[0], array('time', 'day'), true)) {
				$extra[] = $key . '_age';
				pg_assert_same('number', $columns[$key . '_age']['type']);
			}
		}

		// Nothing a record does not give is compared either.
		pg_assert_same(array(), array_diff(array_keys($columns), $extra), $kind);
	}
}

function test_find_records_keeps_its_settings()
{
	$config = ws_step_records_find_normalize(array('record' => 'order', 'limit' => '900', 'sum' => 'total', 'dir' => 'up', 'page_id' => 4));
	pg_assert_same(array('order', 0, 'desc', WS_FLOW_LOOP_ITEMS_MAX, 'total'), array($config['record'], $config['page_id'], $config['dir'], $config['limit'], $config['sum']));

	$config = ws_step_records_find_normalize(array('record' => 'form', 'limit' => 3, 'sum' => 'total', 'dir' => 'asc', 'page_id' => '4'));
	pg_assert_same(array('form', 4, 'asc', 3, ''), array($config['record'], $config['page_id'], $config['dir'], $config['limit'], $config['sum']));

	// A money field alone is summed, a kind the box does not know is none.
	pg_assert_same('', ws_step_records_find_normalize(array('record' => 'order', 'sum' => 'order_number'))['sum']);
	pg_assert_same('', ws_step_records_find_normalize(array('record' => 'gift_card'))['record']);
	pg_assert_same('', ws_step_records_find_normalize(array('record' => array('order')))['record']);
	pg_assert_same(WS_FLOW_LOOP_ITEMS_MAX, ws_step_records_find_normalize(array('record' => 'order', 'limit' => true))['limit']);
}

function test_find_records_gives_a_count_a_list_and_sums()
{
	pg_assert_same(array('count', 'more', 'list', 'sum', 'sums'), array_column(ws_step_records_find_outputs(), 'key'));
	$form = ws_step_records_find_form('erp_invoice');
	pg_assert_same(array('total', 'open_amount'), array_column($form['sums'], 'key'));
	pg_assert_true(in_array('overdue', array_column($form['where'], 'id'), true));
	pg_assert_same(array(), ws_step_records_find_form('contact')['sums']);
}

function test_find_records_never_adds_two_currencies()
{
	$said = ws_step_records_find_sums_said(array('USD' => 250, 'EUR' => 100005));
	pg_assert_same('1000.05 EUR, 2.50 USD', $said['sum']);
	pg_assert_same('[{"currency":"EUR","amount":"1000.05"},{"currency":"USD","amount":"2.50"}]', $said['sums']);
	pg_assert_same(array('sum' => '', 'sums' => '[]'), ws_step_records_find_sums_said(array()));
}

function test_find_records_picks_the_first_ids_over_the_currencies()
{
	$met = array(array('records' => 3, 'ids' => '1,4'), array('records' => 1, 'ids' => '2'));
	pg_assert_same(array(1, 2), ws_step_records_find_picked($met, array('dir' => 'asc', 'limit' => 2)));
	pg_assert_same(array(9, 4), ws_step_records_find_picked(array(array('records' => 5, 'ids' => '9,3'), array('records' => 1, 'ids' => '4')), array('dir' => 'desc', 'limit' => 2)));
	// A server that cuts the text of ids short leaves fewer, or a part of one.
	pg_assert_same(null, ws_step_records_find_picked($met, array('dir' => 'asc', 'limit' => 3)));
	pg_assert_same(null, ws_step_records_find_picked(array(array('records' => 1, 'ids' => str_repeat('1', 1024))), array('dir' => 'asc', 'limit' => 1)));
}

function test_find_records_says_when_it_stopped_counting()
{
	pg_assert_contains('more than 20', ws_step_records_find_said('Order', 20, true, 5, true));
	pg_assert_contains('first 5', ws_step_records_find_said('Order', 20, true, 5, true));
	pg_assert_false(strpos(ws_step_records_find_said('Order', 5, false, 5, false), 'more than') !== false);
}

/* ---------------------------------------------------------------------------
   A condition as SQL
   --------------------------------------------------------------------------- */

function test_find_records_an_age_begins_at_the_sites_midnight()
{
	$zone = date_default_timezone_get();
	// The night the clocks go forward in Berlin is an hour short.
	date_default_timezone_set('Europe/Berlin');
	$now = mktime(9, 0, 0, 3, 31, 2025);
	$midnight = mktime(0, 0, 0, 3, 30, 2025);
	$next = mktime(0, 0, 0, 3, 31, 2025);
	$one = ws_step_records_find_age_sql('time', 'x', 'eq', '1', $now);
	$older = ws_step_records_find_age_sql('time', 'x', 'gt', '1', $now);
	$half = ws_step_records_find_age_sql('time', 'x', 'gt', '0.5', $now);
	$day = ws_step_records_find_age_sql('day', 'x', 'gte', '2', $now);
	date_default_timezone_set($zone);

	pg_assert_same(82800, $next - $midnight);
	pg_assert_same('(x >= ' . $midnight . ' AND x < ' . $next . ')', $one);
	pg_assert_same('(x > 0 AND x < ' . $midnight . ')', $older);
	pg_assert_same('(x > 0 AND x < ' . $next . ')', $half);
	pg_assert_same("(x >= '1000-01-01' AND x <= '2025-03-29')", $day);
}

function test_find_records_a_condition_it_cannot_read_meets_nothing()
{
	$columns = ws_step_records_find_columns('order');

	foreach (array(array('total', 'eq', 'abc'), array('total', 'contains', '1'), array('order_date', 'gt', 'soon'), array('order_date_age', 'gt', ''), array('status', 'eq', 'paid')) as $case) {
		pg_assert_same('(0 = 1)', ws_step_records_find_condition_sql($columns[$case[0]], 'x', $case[1], $case[2], 0), json_encode($case));
	}
}

function test_find_records_a_value_never_leaves_its_quotes()
{
	$source = pg_test_function_source('ws_step_records_find_text_sql') . pg_test_function_source('ws_step_records_find_condition_sql');
	// Each value is escaped, a number spelled by the server itself.
	pg_assert_same(0, preg_match("/'\\\\?\" \\. \\\$value/", $source));
	pg_assert_same('(x = 5)', ws_step_records_find_text_sql('digits', 'x', 'eq', '5'));
	pg_assert_same('(0 = 1)', ws_step_records_find_text_sql('digits', 'x', 'eq', '5 OR 1=1'));
	pg_assert_same('(x >= 1050)', ws_step_records_find_number_sql('x', 'gte', '10.5', 100));
	// A whole-number column never equals a fraction, however a server rounds it.
	pg_assert_same('(0 = 1)', ws_step_records_find_number_sql('x', 'eq', '2.5', 1));
	pg_assert_same('(1 = 1)', ws_step_records_find_number_sql('x', 'neq', '10.505', 100));
	pg_assert_same('(x = 1)', ws_step_records_find_number_sql('x', 'eq', '1 OR 1=1', 1));
}

/* ---------------------------------------------------------------------------
   Every kind, run
   --------------------------------------------------------------------------- */

function test_find_records_finds_orders_and_sums_by_currency()
{
	$ago = 'workspace_flow_records_find_test_ago';
	$tables = array('orders' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('order', workspace_flow_records_find_test_order_columns()), array(
		array('id' => 1, 'order_number' => 100, 'status' => 'complete', 'order_date' => $ago(0), 'total' => 1050, 'charged_currency' => 'EUR', 'billing_city' => 'Bonn', 'tax_exempt' => 1, 'billing_email_address' => 'a@shop.test', 'follows_order_id' => 0, 'follows_kind' => '', 'return_paid' => 0),
		array('id' => 2, 'order_number' => 101, 'status' => 'complete', 'order_date' => $ago(2), 'total' => 2000, 'charged_currency' => '', 'billing_city' => 'Bonn', 'tax_exempt' => 0, 'follows_order_id' => 1, 'follows_kind' => 'exchange', 'return_paid' => 1500),
		array('id' => 3, 'order_number' => 102, 'status' => 'cancelled', 'order_date' => $ago(9), 'total' => 333, 'charged_currency' => 'EUR', 'billing_city' => '', 'tax_exempt' => 0, 'billing_email_address' => str_repeat('ab', 32), 'follows_order_id' => 1, 'follows_kind' => 'resend_lost', 'return_paid' => 0),
		array('id' => 4, 'order_number' => 103, 'status' => 'incomplete', 'order_date' => 0, 'total' => 1, 'charged_currency' => 'EUR', 'billing_city' => 'Kars', 'tax_exempt' => 0, 'follows_order_id' => 0, 'follows_kind' => '', 'return_paid' => 0),
	)));
	$staff = workspace_flow_records_find_test_staff();

	$out = workspace_flow_records_find_test_cases($tables, 'order', array(
		array($staff, array(
			array(array(), array(1, 2, 3, 4)),
			array(array(array('status', 'eq', 'complete')), array(1, 2)),
			array(array(array('status', 'neq', 'complete')), array(3, 4)),
			array(array(array('city', 'eq', 'Bonn'), array('total', 'gt', '10.50')), array(2)),
			array(array(array('city', 'eq', 'Kars'), array('total', 'gte', '20')), array(2, 4), array('match' => 'any')),
			array(array(array('city', 'empty')), array(3)),
			array(array(array('city', 'contains', 'on')), array(1, 2)),
			array(array(array('city', 'starts', 'Ka')), array(4)),
			array(array(array('order_number', 'eq', '101')), array(2)),
			array(array(array('tax_exempt', 'eq', '1')), array(1)),
			array(array(array('tax_exempt', 'eq', '0')), array(2, 3, 4)),
			array(array(array('order_date_age', 'gte', '2')), array(2, 3)),
			array(array(array('order_date_age', 'gte', '1'), array('order_date_age', 'lte', '3')), array(2)),
			array(array(array('order_date', 'eq', date('Y-m-d', $ago(9)))), array(3)),
			array(array(array('order_date', 'empty')), array(4)),
			array(array(array('own_sale', 'eq', '1')), array(1, 4)),
			array(array(array('own_sale', 'eq', '0')), array(2, 3)),
			array(array(array('follows_kind', 'eq', 'exchange')), array(2)),
			array(array(array('follows_kind', 'empty')), array(1, 4)),
			array(array(array('follows_order_number', 'eq', '100')), array(2, 3)),
			array(array(array('follows_order_number', 'empty')), array(1, 4)),
			array(array(array('return_paid', 'gte', '15')), array(2)),
			// The hash kept in place of an erased address is no address.
			array(array(array('email', 'not_empty')), array(1)),
			array(array(array('email', 'contains', 'ab')), array()),
		)),
	), array(
		array('viewer' => $staff, 'config' => workspace_flow_records_find_test_config('order', array(), array('sum' => 'total', 'limit' => 2, 'dir' => 'desc'))),
		array('viewer' => $staff, 'config' => workspace_flow_records_find_test_config('order', array(array('city', 'eq', 'Nowhere')), array('sum' => 'total'))),
	));
	pg_assert_same(array(4, 3), $out[0]['ids']);
	pg_assert_same(4, $out[0]['data']['count']);
	pg_assert_same('13.84 EUR, 20.00 TRY', $out[0]['data']['sum']);
	pg_assert_same(2, $out[0]['queries']);
	// Nothing met: the list is empty, and no second query is asked.
	pg_assert_same(array(0, '[]', '', 1), array($out[1]['data']['count'], $out[1]['data']['list'], $out[1]['data']['sum'], $out[1]['queries']));
}

// The amount still due, asked of the database and of one order read, is the
// same: the difference of an exchange, never its total.
function test_find_records_reads_the_amount_still_due()
{
	$sale = array('status' => 'complete', 'order_date' => 9, 'payment_method' => 'Offline Payment', 'paid_at' => 0, 'total' => 10000, 'gift_card_short' => 0,
		'follows_order_id' => 0, 'follows_kind' => '', 'return_paid' => 0, 'refunded_amount' => 0, 'erp_invoice_id' => 0, 'charged_currency' => '', 'transaction_id' => '');
	$exchange = array('paid_at' => 5, 'follows_order_id' => 1, 'follows_kind' => 'exchange', 'return_paid' => 7600, 'gift_card_short' => 2400) + $sale;
	$cases = array(
		1  => array('100.00', $sale),
		2  => array('0.00', array('paid_at' => 5) + $sale),
		3  => array('24.00', $exchange),
		4  => array('0.00', array('gift_card_short' => 0) + $exchange),
		5  => array('0.00', array('status' => 'cancelled') + $exchange),
		6  => array('0.00', array('status' => 'cancelled') + $sale),
		7  => array('0.00', array('status' => 'incomplete') + $sale),
		8  => array('130.00', array('gift_card_short' => 3000) + $sale),
		9  => array('60.00', array('erp_invoice_id' => 71) + $sale, 4000),
		10 => array('0.00', array('erp_invoice_id' => 72, 'refunded_amount' => 1000) + $sale, 4000),
		11 => array('0.00', array('total' => 0) + $sale),
		12 => array('55.00', array('erp_invoice_id' => 73) + $sale, 0, 4500),
	);
	$rows = array();

	foreach ($cases as $id => $case) {
		$rows[] = array('id' => $id, 'order_number' => 100 + $id) + $case[1];
		// Without its id no line is looked up.
		$row = $case[1] + array('received' => $case[2] ?? 0, 'returned' => $case[3] ?? 0);
		pg_assert_same($case[0], ws_flow_record_get_money(pg_order_amount_due($row)), 'order ' . $id . ', by the rule of one order');
	}

	$settled = array(array('id' => 1, 'invoice_id' => 71, 'account_txn_id' => 1, 'amount' => 4000, 'amount_base' => 4000), array('id' => 2, 'invoice_id' => 72, 'account_txn_id' => 1, 'amount' => 4000, 'amount_base' => 4000));
	$tables = array(
		'orders' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('order', workspace_flow_records_find_test_order_columns()), $rows),
		'erp_settlements' => workspace_flow_records_find_test_table(array('invoice_id', 'account_txn_id', 'amount', 'amount_base'), $settled),
		'erp_account_transactions' => workspace_flow_records_find_test_table(array('doc_type'), array(array('id' => 1, 'doc_type' => 'collection'))),
		'erp_invoices' => workspace_flow_records_find_test_table(array('parent_invoice_id', 'doc_type', 'status', 'grand_total'), array(array('id' => 90, 'parent_invoice_id' => 73, 'doc_type' => 'return', 'status' => 'issued', 'grand_total' => 4500))),
	);
	$out = workspace_flow_records_find_test_cases($tables, 'order', array(array(workspace_flow_records_find_test_staff(), array(
		array(array(array('amount_due', 'gt', '0')), array(1, 3, 8, 9, 12)),
		array(array(array('amount_due', 'eq', '24')), array(3)),
	))), array(array('viewer' => workspace_flow_records_find_test_staff(), 'config' => workspace_flow_records_find_test_config('order', array(), array('sum' => 'amount_due')))));
	$list = json_decode($out[0]['data']['list'], true);

	pg_assert_same(array_column($cases, 0), array_column($list, 'amount_due'), 'asked of the database');
	pg_assert_same('100.00', $list[2]['total'], 'the total of an exchange stays the total');
	pg_assert_same('369.00 TRY', $out[0]['data']['sum']);
	pg_assert_contains('amount_due', ws_flow_ai_catalogue_text(ws_flow_ai_catalogue_hints(ws_flow_kind_catalogue(), array())), 'an assistant is told of it');
}

function test_find_records_finds_products_running_low()
{
	$tables = array(
		'products' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('product', array('recycled', 'backorder')), array(
			array('id' => 1, 'name' => 'P1', 'enabled' => 1, 'inventory' => 1, 'inventory_quantity' => 3, 'backorder' => 0, 'recycled' => 0, 'price' => 100),
			array('id' => 2, 'name' => 'P2', 'enabled' => 1, 'inventory' => 1, 'inventory_quantity' => 90, 'backorder' => 0, 'recycled' => 0, 'price' => 200),
			array('id' => 3, 'name' => 'P3', 'enabled' => 1, 'inventory' => 1, 'inventory_quantity' => 2, 'backorder' => 0, 'recycled' => 1, 'price' => 300),
			array('id' => 4, 'name' => 'P4', 'enabled' => 1, 'inventory' => 0, 'inventory_quantity' => 1, 'backorder' => 0, 'recycled' => 0, 'price' => 400),
			array('id' => 5, 'name' => 'P5', 'enabled' => 1, 'inventory' => 1, 'inventory_quantity' => 40, 'backorder' => 0, 'recycled' => 0, 'price' => 500),
		)),
		// A product's own minimum stands in place of the shop's threshold.
		'erp_stock_minimums' => workspace_flow_records_find_test_table(array('product_id', 'min_quantity'), array(array('id' => 1, 'product_id' => 5, 'min_quantity' => 50))),
	);

	workspace_flow_records_find_test_cases($tables, 'product', array(
		array(workspace_flow_records_find_test_staff(), array(
			array(array(array('low_stock', 'eq', '1')), array(1, 5)),
			array(array(array('low_stock', 'eq', '0')), array(2, 4)),
			array(array(array('low_stock', 'eq', '1'), array('quantity', 'lt', '10')), array(1)),
			array(array(array('price', 'gte', '4')), array(4, 5)),
			array(array(array('name', 'eq', 'P3')), array()),
		)),
	));
}

function test_find_records_finds_overdue_invoices()
{
	$day = function ($days) {
		return date('Y-m-d', workspace_flow_records_find_test_ago($days));
	};
	$sale = array('direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued', 'currency' => 'TRY', 'issue_date' => $day(40), 'parent_invoice_id' => 0, 'order_id' => 0);
	$tables = array(
		'erp_invoices' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('erp_invoice', array('parent_invoice_id', 'order_id', 'grand_total_base')), array(
			array('id' => 1, 'due_date' => $day(10), 'grand_total' => 10000) + $sale,
			array('id' => 2, 'due_date' => $day(-5), 'grand_total' => 20000) + $sale,
			array('id' => 3, 'due_date' => $day(10), 'grand_total' => 5000, 'currency' => 'EUR', 'status' => 'partially_paid') + $sale,
			array('id' => 4, 'due_date' => $day(10), 'grand_total' => 700, 'status' => 'paid') + $sale,
			array('id' => 5, 'due_date' => $day(10), 'grand_total' => 800, 'direction' => 'purchase') + $sale,
			array('id' => 6, 'due_date' => $day(10), 'grand_total' => 900, 'status' => 'draft') + $sale,
			array('id' => 7, 'due_date' => $day(10), 'grand_total' => 4000, 'doc_type' => 'return', 'parent_invoice_id' => 1) + $sale,
		)),
		'erp_settlements' => workspace_flow_records_find_test_table(array('invoice_id', 'amount', 'doc_date'), array(
			array('id' => 1, 'invoice_id' => 3, 'amount' => 2000, 'doc_date' => $day(3)),
			array('id' => 2, 'invoice_id' => 4, 'amount' => 700, 'doc_date' => $day(3)),
		)),
	);
	$viewer = array('id' => 9, 'role' => 3, 'member' => false, 'erp' => true);

	$out = workspace_flow_records_find_test_cases($tables, 'erp_invoice', array(
		array($viewer, array(
			array(array(array('overdue', 'eq', '1')), array(1, 3)),
			array(array(array('overdue', 'eq', '0')), array(2, 4, 5, 6, 7)),
			array(array(array('direction', 'eq', 'purchase')), array(5)),
			array(array(array('open_amount', 'gt', '50'), array('due_date_age', 'gt', '0')), array(1)),
			array(array(array('due_date', 'gt', $day(0))), array(2)),
		)),
	), array(
		array('viewer' => $viewer, 'config' => workspace_flow_records_find_test_config('erp_invoice', array(array('overdue', 'eq', '1')), array('sum' => 'open_amount'))),
		array('viewer' => array('erp' => false) + $viewer, 'config' => workspace_flow_records_find_test_config('erp_invoice')),
	));
	// What is open: the return and the payment are taken off.
	pg_assert_same('30.00 EUR, 60.00 TRY', $out[0]['data']['sum']);
	pg_assert_false($out[1]['checked']);
}

function test_find_records_finds_cart_quotes_by_their_state_now()
{
	$ago = 'workspace_flow_records_find_test_ago';
	$tables = array(
		'cart_quotes' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('cart_quote', array('status')), array(
			array('id' => 1, 'status' => 'open', 'valid_until' => $ago(3), 'created_at' => $ago(9), 'contact_id' => 1),
			array('id' => 2, 'status' => 'open', 'valid_until' => $ago(-3), 'created_at' => $ago(9), 'contact_id' => 1),
			array('id' => 3, 'status' => 'ordered', 'valid_until' => $ago(3), 'created_at' => $ago(1), 'contact_id' => 0),
		)),
		'contacts' => workspace_flow_records_find_test_table(array('first_name', 'last_name', 'company'), array(array('id' => 1, 'company' => 'Zed'))),
		'cart_quote_items' => workspace_flow_records_find_test_table(array('cart_quote_id'), array(array('id' => 1, 'cart_quote_id' => 2), array('id' => 2, 'cart_quote_id' => 2))),
	);

	workspace_flow_records_find_test_cases($tables, 'cart_quote', array(
		array(workspace_flow_records_find_test_staff(), array(
			array(array(array('status', 'eq', 'expired')), array(1)),
			array(array(array('status', 'eq', 'open')), array(2)),
			array(array(array('ordered', 'eq', '1')), array(3)),
			array(array(array('lines', 'eq', '2')), array(2)),
			array(array(array('company', 'eq', 'Zed')), array(1, 2)),
			array(array(array('created_at_age', 'lt', '5')), array(3)),
		)),
	));
}

/* ---------------------------------------------------------------------------
   The reach of a role 3 owner
   --------------------------------------------------------------------------- */

function test_find_records_reaches_the_contacts_of_the_owners_groups()
{
	$tables = array(
		'contacts' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('contact'), array(
			array('id' => 1, 'company' => 'A'), array('id' => 2, 'company' => 'A'), array('id' => 3, 'company' => 'A'), array('id' => 4, 'company' => 'B'), array('id' => 5, 'company' => 'A'),
		)),
		'contacts_contact_groups_xref' => workspace_flow_records_find_test_table(array('contact_id', 'contact_group_id'), array(
			array('contact_id' => 1, 'contact_group_id' => 10), array('contact_id' => 1, 'contact_group_id' => 11), array('contact_id' => 4, 'contact_group_id' => 10), array('contact_id' => 5, 'contact_group_id' => 12),
		)),
		'users_contact_groups_xref' => workspace_flow_records_find_test_table(array('user_id', 'contact_group_id'), array(
			array('user_id' => 7, 'contact_group_id' => 10), array('user_id' => 7, 'contact_group_id' => 11), array('user_id' => 8, 'contact_group_id' => 12),
		)),
	);
	$user = workspace_flow_records_find_test_user();

	$out = workspace_flow_records_find_test_cases($tables, 'contact', array(
		array(workspace_flow_records_find_test_staff(), array(array(array(array('company', 'eq', 'A')), array(1, 2, 3, 5)))),
		array($user, array(
			array(array(), array(1, 4)),
			array(array(array('company', 'eq', 'A')), array(1)),
			// Any-of widens the conditions, never the reach.
			array(array(array('company', 'eq', 'A'), array('company', 'eq', 'B')), array(1, 4), array('match' => 'any')),
		)),
	), array(
		// The newest four are out of reach but one: a limit takes the first
		// two within it.
		array('viewer' => $user, 'config' => workspace_flow_records_find_test_config('contact', array(), array('limit' => 2, 'dir' => 'desc'))),
		// The group is taken away between the check and the box.
		array('viewer' => $user, 'config' => workspace_flow_records_find_test_config('contact'), 'lost' => 'DELETE FROM users_contact_groups_xref WHERE user_id = 7'),
		array('viewer' => array('contacts' => false) + $user, 'config' => workspace_flow_records_find_test_config('contact')),
	));
	pg_assert_same(array(4, 1), $out[0]['ids']);
	pg_assert_same(array(true, 0, array()), array($out[1]['checked'], $out[1]['data']['count'], $out[1]['ids']));
	pg_assert_false(strpos($out[1]['text'], 'reach') !== false);
	pg_assert_false($out[2]['checked']);
}

function test_find_records_reaches_the_forms_of_folders_the_owner_edits()
{
	$ago = 'workspace_flow_records_find_test_ago';
	$tables = array(
		'forms' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('form'), array(
			array('id' => 1, 'page_id' => 21, 'submitted_timestamp' => $ago(5), 'complete' => 1),
			array('id' => 2, 'page_id' => 22, 'submitted_timestamp' => $ago(5), 'complete' => 1),
			array('id' => 3, 'page_id' => 23, 'submitted_timestamp' => $ago(5), 'complete' => 1),
			array('id' => 4, 'page_id' => 21, 'submitted_timestamp' => $ago(1), 'complete' => 0),
		)),
		'page' => workspace_flow_records_find_test_table(array('page_id', 'page_folder', 'page_name'), array(
			array('page_id' => 21, 'page_folder' => 2), array('page_id' => 22, 'page_folder' => 3), array('page_id' => 23, 'page_folder' => 4),
		)),
		// 3 lies in 2, which the owner edits; 4 they only view.
		'folder' => workspace_flow_records_find_test_table(array('folder_id', 'folder_parent'), array(
			array('folder_id' => 2, 'folder_parent' => 1), array('folder_id' => 3, 'folder_parent' => 2), array('folder_id' => 4, 'folder_parent' => 1),
		)),
		'aclfolder' => workspace_flow_records_find_test_table(array('aclfolder_user', 'aclfolder_folder', 'aclfolder_rights'), array(
			array('aclfolder_user' => 7, 'aclfolder_folder' => 2, 'aclfolder_rights' => 2), array('aclfolder_user' => 7, 'aclfolder_folder' => 4, 'aclfolder_rights' => 1),
		)),
		'form_fields' => workspace_flow_records_find_test_table(array('page_id', 'name', 'label', 'type', 'sort_order'), array(array('id' => 31, 'page_id' => 21, 'name' => 'msg', 'label' => 'Message', 'type' => 'text box', 'sort_order' => 1))),
		'form_data' => workspace_flow_records_find_test_table(array('form_id', 'form_field_id', 'data'), array(array('id' => 1, 'form_id' => 1, 'form_field_id' => 31, 'data' => 'Hello'))),
	);
	$user = workspace_flow_records_find_test_user();

	$out = workspace_flow_records_find_test_cases($tables, 'form', array(
		array(workspace_flow_records_find_test_staff(), array(array(array(array('submitted_age', 'gt', '2')), array(1, 2, 3)))),
		array($user, array(
			array(array(), array(1, 2, 4)),
			array(array(array('submitted_age', 'gt', '2')), array(1, 2)),
			array(array(array('page_id', 'eq', '23')), array()),
			array(array(array('complete', 'eq', '0')), array(4)),
		)),
	), array(
		array('viewer' => $user, 'config' => workspace_flow_records_find_test_config('form')),
		array('viewer' => $user, 'config' => workspace_flow_records_find_test_config('form'), 'lost' => 'DELETE FROM aclfolder'),
	));
	// The answers of the whole list come at once: the folders (two), the
	// count, the list, the fields and the answers.
	pg_assert_same(6, $out[0]['queries']);
	pg_assert_contains('Hello', json_decode($out[0]['data']['list'], true)[0]['answers']);
	pg_assert_same(array(0, array()), array($out[1]['data']['count'], $out[1]['ids']));
}

function test_find_records_reaches_the_bookings_of_the_owners_agenda()
{
	$ago = 'workspace_flow_records_find_test_ago';
	$tables = array(
		'bookings' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('booking'), array(
			array('id' => 1, 'staff_id' => 5, 'status' => 'confirmed', 'service_id' => 2, 'start_at' => $ago(-1)),
			array('id' => 2, 'staff_id' => 6, 'status' => 'confirmed', 'service_id' => 2, 'start_at' => $ago(-1)),
			array('id' => 3, 'staff_id' => 5, 'status' => 'held', 'service_id' => 2, 'start_at' => $ago(-1)),
			array('id' => 4, 'staff_id' => 5, 'status' => 'cancelled', 'service_id' => 0, 'start_at' => $ago(4)),
		)),
		'booking_services' => workspace_flow_records_find_test_table(array('name'), array(array('id' => 2, 'name' => 'Cut'))),
		'booking_staff' => workspace_flow_records_find_test_table(array('user_id', 'enabled'), array(array('id' => 5, 'user_id' => 7, 'enabled' => 1), array('id' => 6, 'user_id' => 8, 'enabled' => 1))),
	);
	$user = workspace_flow_records_find_test_user();

	$out = workspace_flow_records_find_test_cases($tables, 'booking', array(
		array(workspace_flow_records_find_test_staff(), array(
			array(array(), array(1, 2, 4)),
			// Tomorrow is one day short of today.
			array(array(array('start_age', 'eq', '-1')), array(1, 2)),
		)),
		array($user, array(
			array(array(), array(1, 4)),
			array(array(array('service', 'eq', 'Cut')), array(1)),
			array(array(array('status', 'eq', 'cancelled')), array(4)),
		)),
	), array(
		array('viewer' => $user, 'config' => workspace_flow_records_find_test_config('booking'), 'lost' => 'UPDATE booking_staff SET enabled = 0'),
		array('viewer' => array('id' => 12) + $user, 'config' => workspace_flow_records_find_test_config('booking')),
	));
	pg_assert_same(array(0, array()), array($out[0]['data']['count'], $out[0]['ids']));
	// Without a place on the agenda the check itself refuses.
	pg_assert_false($out[1]['checked']);
}

function test_find_records_reaches_the_tasks_the_owner_may_change()
{
	$tables = array(
		'ws_tasks' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('task', array('department_id', 'deleted_at')), array(
			array('id' => 1, 'creator_id' => 7, 'channel_id' => 40, 'department_id' => 1, 'deleted_at' => 0, 'status' => 'todo'),
			array('id' => 2, 'creator_id' => 8, 'channel_id' => 40, 'department_id' => 1, 'deleted_at' => 0, 'status' => 'todo'),
			array('id' => 3, 'creator_id' => 8, 'channel_id' => 41, 'department_id' => 2, 'deleted_at' => 0, 'status' => 'todo'),
			array('id' => 4, 'creator_id' => 8, 'channel_id' => 42, 'department_id' => 2, 'deleted_at' => 0, 'status' => 'todo'),
			array('id' => 5, 'creator_id' => 7, 'channel_id' => 40, 'department_id' => 1, 'deleted_at' => 99, 'status' => 'todo'),
			array('id' => 6, 'creator_id' => 8, 'channel_id' => 0, 'department_id' => 2, 'deleted_at' => 0, 'status' => 'todo'),
		)),
		// 40 is public, 41 private with the owner in it, 42 private without.
		'ws_channels' => workspace_flow_records_find_test_table(array('name', 'kind', 'department_id', 'contact_id', 'archived_at', 'agent_channel'), array(
			array('id' => 40, 'kind' => 'public'), array('id' => 41, 'kind' => 'private'), array('id' => 42, 'kind' => 'private'),
		)),
		'ws_channel_members' => workspace_flow_records_find_test_table(array('channel_id', 'user_id'), array(array('channel_id' => 41, 'user_id' => 7))),
		'ws_task_assignees' => workspace_flow_records_find_test_table(array('task_id', 'user_id'), array(array('task_id' => 4, 'user_id' => 9))),
		'ws_department_members' => workspace_flow_records_find_test_table(array('department_id', 'user_id', 'is_lead'), array(array('department_id' => 2, 'user_id' => 8, 'is_lead' => 1))),
	);
	$user = workspace_flow_records_find_test_user();

	// Assigned to a task of a channel they do not read, and a lead.

	$out = workspace_flow_records_find_test_cases($tables, 'task', array(
		array($user, array(array(array(), array(1)))),
		array(array('assign' => true) + $user, array(array(array(array('status', 'eq', 'todo')), array(1, 2, 3)))),
		array(array('id' => 9) + $user, array(array(array(), array(4)))),
		array(array('id' => 8) + $user, array(array(array(), array(2, 3, 4, 6)))),
	), array(
		array('viewer' => array('assign' => true) + $user, 'config' => workspace_flow_records_find_test_config('task', array(), array('limit' => 1, 'dir' => 'desc')), 'lost' => 'DELETE FROM ws_channel_members'),
		array('viewer' => array('member' => false) + $user, 'config' => workspace_flow_records_find_test_config('task')),
	));
	pg_assert_same(array(2, array(2)), array($out[0]['data']['count'], $out[0]['ids']));
	pg_assert_false($out[1]['checked']);
}

/* ---------------------------------------------------------------------------
   The list a For each box walks, and where the box is named
   --------------------------------------------------------------------------- */

function test_find_records_gives_a_list_for_each_walks_to_its_end()
{
	$rows = array();

	for ($id = 1; $id <= 60; $id++) {
		$rows[] = array('id' => $id, 'order_number' => 1000 + $id, 'status' => 'complete', 'charged_currency' => 'EUR', 'total' => $id, 'custom_field_1' => str_repeat('ğ', 600), 'follows_order_id' => 0, 'follows_kind' => '', 'return_paid' => 0);
	}

	$tables = array('orders' => workspace_flow_records_find_test_table(workspace_flow_records_find_test_fields('order', workspace_flow_records_find_test_order_columns()), $rows));
	$out = workspace_flow_records_find_test_run($tables, array(
		array('viewer' => workspace_flow_records_find_test_staff(), 'config' => workspace_flow_records_find_test_config('order', array(), array('sum' => 'total'))),
	))[0];
	$read = ws_flow_loop_items($out['data']['list']);

	pg_assert_same('', $read['error']);
	pg_assert_same(60, $out['data']['count']);
	// Long texts are cut and the list kept within what a loop takes.
	pg_assert_true(count($read['items']) > 10 && count($read['items']) <= WS_FLOW_LOOP_ITEMS_MAX);
	pg_assert_contains('first ' . count($read['items']), $out['text']);

	foreach ($read['items'] as $place => $item) {
		$values = ws_flow_loop_item_values(array('fields' => array('record_id', 'order_number', 'total')), $read['json'], $place + 1);
		pg_assert_same(array((string) ($place + 1), (string) (1001 + $place)), array($values['record_id'], $values['order_number']));
		pg_assert_same(WS_RECORDS_FIND_TEXT_MAX, mb_strlen($item['custom_field_1']));
	}
}

function test_find_records_lists_what_reading_one_gives()
{
	// The fields of "Read a record" and no other: found is said by the count.
	foreach (array_keys(ws_flow_record_get_fields()) as $kind) {
		$one = ws_step_record_get_data($kind, array('id' => 3));
		unset($one['found']);
		pg_assert_same(array($one), ws_step_records_find_items($kind, array(array('id' => 3))), $kind);
	}
}

function test_find_records_asks_the_owners_right_at_publish_and_at_each_run()
{
	pg_assert_contains('ws_step_record_get_kind_allowed($viewer, $kind)', pg_test_function_source('ws_step_records_find_check'));
	pg_assert_contains('ws_step_records_find_check(', pg_test_function_source('ws_step_check'));
	pg_assert_contains("\$source['reach']", pg_test_function_source('ws_step_records_find_list_sql'));
}
