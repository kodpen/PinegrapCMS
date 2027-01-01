<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order exports (includes/fn/order_export.php): the files a
 * mixed set of orders gives, byte for byte, whatever the size of the
 * portions they are read in; the archive; the portions; what is marked.
 *
 * The set (fixtures/order_export/rows.json) is of a shop in the United
 * States that also charged euros: several recipients, recipients the filter
 * left out, product forms, custom billing and shipping answers, a gift card,
 * a discount, a donation, carts, a cancelled order, products no longer there
 * and card data. The CSV files beside it were written from the same rows
 * when the exports still read all orders at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');

// The table of a fixture, as rows by column name.
function order_export_test_rows($table)
{
	static $tables = null;

	if ($tables === null) {
		$tables = array();

		foreach (json_decode(file_get_contents(__DIR__ . '/fixtures/order_export/rows.json'), true) as $name => $held) {
			foreach ($held['rows'] as $row) {
				$tables[$name][] = array_combine($held['columns'], $row);
			}
		}
	}

	return $tables[$table];
}

// The database of the copies below: answers the module's own queries.
function order_export_test_answer($sql, $key = '')
{
	$GLOBALS['order_export_test_queries'][] = $sql;
	// The last one: a name looked up in a column has a FROM of its own.
	pg_assert_true(preg_match_all('/\sFROM (\w+)/', $sql, $from) > 0, 'a table is read');
	$table = end($from[1]);
	pg_assert_true(preg_match('/(\w+) IN \(([\d,]+)\)/', $sql, $in) === 1, $table . ' is read for a portion only');
	$ids = array_flip(explode(',', $in[2]));
	$column = (($in[1] === 'id') && ($table !== 'orders') && ($table !== 'products')) ? 'order_id' : $in[1];
	$numbers = array_column(order_export_test_rows('orders'), 'order_number', 'id');
	$fields = array_column(order_export_test_rows('form_fields'), null, 'id');
	$rows = array();

	foreach (order_export_test_rows($table) as $row) {
		if (!isset($ids[$row[$column]])) {
			continue;
		}

		if ($table === 'form_data') {
			$billing = ($row['ship_to_id'] == 0) && ($row['order_item_id'] == 0);

			if (($column === 'order_id') && ((strpos($sql, "ship_to_id = '0'") !== false) ? !$billing : ($row['ship_to_id'] == 0))) {
				continue;
			}

			if ($column === 'order_item_id') {
				$row['name'] = ($row['name'] === '') ? ($fields[$row['form_field_id']]['name'] ?? '') : $row['name'];
				$row['file_name'] = null;
				$row += array('part_product_id' => 0);
			}
		} elseif ($table === 'shipping_tracking_numbers') {
			$row['order_number'] = $numbers[$row['order_id']];
		} elseif ($table === 'orders') {
			$row = ($GLOBALS['order_export_test_tax'][$row['id']] ?? array()) + $row;
			$row = ($GLOBALS['order_export_test_cards'][$row['id']] ?? array()) + $row;
		}

		$rows[] = $row;
	}

	if (strpos($sql, 'form_fields.sort_order') !== false) {
		usort($rows, function ($a, $b) use ($fields) {
			$sort = function ($row) use ($fields) {
				$field = $fields[$row['form_field_id']] ?? null;

				return array((int) $row['quantity_number'], ($field === null) ? 1 : 0, (int) ($field['sort_order'] ?? 0), (int) $row['id']);
			};

			return $sort($a) <=> $sort($b);
		});
	}

	if (strpos($sql, 'COUNT(*)') !== false) {
		$counts = array_count_values(array_column($rows, 'order_id'));

		return array_map(function ($id, $count) {
			return array('order_id' => $id, 'lines_held' => $count);
		}, array_keys($counts), $counts);
	}

	return ($key === '') ? $rows : array_column($rows, null, $key);
}

// The module with portions of the given size, in a namespace of its own whose
// database functions and settings are the fixture's.
function order_export_test_module($portion)
{
	$namespace = 'PgOrderExportTest' . $portion;

	if (!function_exists($namespace . '\\pg_order_export_single')) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');
		$source = str_replace("'orders' => 500", "'orders' => " . (int) $portion, $source, $count);
		pg_assert_same(1, $count, 'the size of a portion is set in one place');

		eval('namespace ' . $namespace . ';
			const BASE_CURRENCY_CODE = "USD";
			const ENCRYPTION_KEY = "order-export-test";
			function defined($name) { return ($name === "ENCRYPTION_KEY") || \defined($name); }
			const ECOMMERCE_MULTICURRENCY = false;
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL = \'Color "X"\';
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL = "";
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL = "HS code";
			const ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL = "";
			function db_items($sql, $key = "") { return \order_export_test_answer($sql, $key); }
			function pg_schema_has() { return true; }
			function pg_order_charged_ready() { return true; }
			function pg_payment_provider_select() { return ", orders.payment_driver"; }
			function pg_order_item_active_sql() { return ""; }
			function pg_order_amount_currency($order, $base) { return \pg_order_currency_code((string) $order["charged_currency"]) ?: $base; }
			function pg_order_page_list_export_currency_on($orders, $base, $all) {
				return $all || array_diff(array_filter(array_column($orders, "charged_currency")), array($base)); }
			function pg_order_discount_donation_since() { return ' . PHP_INT_MAX . '; }
			function pg_csv_export_time($time) { return \pg_csv_export_time($time, "month_day", "twelve_hours"); }
			function pg_orders_units_refunded($ids) { return array_intersect_key($GLOBALS["order_export_test_refunded"] ?? array(), array_flip($ids)); }
			function pg_orders_units_to_send($ids) { return array_intersect_key($GLOBALS["order_export_test_units"] ?? array(), array_flip($ids)); }
			function prepare_form_data_for_output($data, $type) { return \order_export_test_date($data); }
			function pg_order_export_date_cell($data) { return \order_export_test_date($data); }
			' . substr($source, strpos($source, '/**', strpos($source, 'require_once('))));
	}

	return $namespace;
}

// A date as the shop writes it: month first.
function order_export_test_date($date)
{
	return (((string) $date === '') || ($date === '0000-00-00')) ? '' : date('n/j/Y', strtotime($date));
}

// What an export prints, in the shop's time zone, and what it marks.
function order_export_test_run($portion, $kind, array $user = array('role' => 0, 'view_card_data' => 1))
{
	$orders = order_export_test_rows('orders');
	$ids = array_column($orders, 'id');

	if ($kind === 'single') {
		usort($orders, function ($a, $b) {
			return array((int) $a['order_number'], (int) $a['id']) <=> array((int) $b['order_number'], (int) $b['id']);
		});
		$ids = array_column($orders, 'id');
	}

	$zone = date_default_timezone_get();
	date_default_timezone_set('America/Chicago');
	$GLOBALS['order_export_test_queries'] = array();
	$GLOBALS['pg_order_export_until'] = microtime(true) + 60;
	ob_start();

	try {
		$marks = (order_export_test_module($portion) . '\\pg_order_export_' . $kind)(array_map('intval', $ids), array(
			'joins' => array('order_items' => '', 'ship_tos' => ''), 'where' => 'WHERE 1', 'status' => '', 'type' => ''),
			$user);
	} finally {
		$output = ob_get_clean();
		date_default_timezone_set($zone);
	}

	return array($output, $marks);
}

function order_export_test_golden($file)
{
	return (string) file_get_contents(__DIR__ . '/fixtures/order_export/' . $file);
}

// The files of an archive, read through its directory; the sums are checked.
function order_export_test_unzip($zip)
{
	$end = unpack('vfiles/vall/Vsize/Voffset', substr($zip, -14, 12));
	$at = $end['offset'];
	$files = array();

	pg_assert_same(strlen($zip), $end['offset'] + $end['size'] + 22, 'the directory ends the archive');

	for ($i = 0; $i < $end['files']; $i++) {
		$entry = unpack('Vcrc/Vpacked/Vsize/vname', substr($zip, $at + 16, 14));
		$offset = unpack('V', substr($zip, $at + 42, 4))[1];
		$name = substr($zip, $at + 46, $entry['name']);
		$text = (string) gzinflate(substr($zip, $offset + 30 + $entry['name'], $entry['packed']));

		pg_assert_same("PK\x03\x04", substr($zip, $offset, 4), $name . ' begins where the directory says');
		pg_assert_same($entry['size'], strlen($text), $name . ' is whole');
		pg_assert_same($entry['crc'], crc32($text), $name . ' has its sum');
		$files[$name] = $text;
		$at += 46 + $entry['name'];
	}

	return $files;
}

function test_order_export_single_file_as_before()
{
	foreach (array(500, 3, 1) as $portion) {
		list($output) = order_export_test_run($portion, 'single');
		pg_assert_same(order_export_test_golden('single.csv'), $output, 'portions of ' . $portion);
	}
}

function test_order_export_multiple_files_as_before()
{
	foreach (array(500, 3, 1) as $portion) {
		list($output) = order_export_test_run($portion, 'multiple');
		$files = order_export_test_unzip($output);

		pg_assert_same(array('orders.csv', 'ship_tos.csv', 'order_items.csv', 'shipping_tracking_numbers.csv'), array_keys($files));

		foreach ($files as $name => $text) {
			pg_assert_same(order_export_test_golden($name), $text, $name . ', portions of ' . $portion);
		}
	}
}

// The card number and the security code go by the rule of the order's screen,
// pg_card_number_for_user(), however the number is stored, in both forms.
function test_order_export_card_data_by_the_reader()
{
	$number = '4111111111111111';
	$sealed = extension_loaded('openssl') ? encrypt_credit_card_number($number, 'order-export-test') : null;
	$other = extension_loaded('openssl') ? encrypt_credit_card_number($number, 'another-key') : str_repeat('x', 40);
	// order id => stored, to a reader who may view card data, to one who may not
	$cards = array(
		1 => array('', '', ''),
		3 => array('************1111', '#************1111', '#************1111'),
		4 => array($number, '#' . $number, '#************1111'),
		6 => array($other, '#[decryption error]', '#[decryption error]'),
	) + (($sealed === null) ? array() : array(8 => array($sealed, '#' . $number, '#************1111')));
	$readers = array(
		'an administrator' => array(array('role' => 0, 'view_card_data' => false), 1),
		'a manager' => array(array('role' => 2, 'view_card_data' => false), 1),
		'a user with the right' => array(array('role' => 3, 'view_card_data' => true), 1),
		'a user without the right' => array(array('role' => 3, 'view_card_data' => false), 2),
	);

	foreach ($readers as $who => list($user, $column)) {
		$may = ($column === 1);

		if ($may) {
			pg_assert_same(order_export_test_golden('single.csv'), order_export_test_run(500, 'single', $user)[0], $who . ': the single file as it was');
			pg_assert_same(order_export_test_golden('orders.csv'), order_export_test_unzip(order_export_test_run(500, 'multiple', $user)[0])['orders.csv'], $who . ': the orders file as it was');
		}

		foreach ($cards as $id => $card) {
			$GLOBALS['order_export_test_cards'][$id] = array('card_number' => $card[0], 'card_verification_number' => ($card[0] === '') ? '' : '123');
		}

		try {
			$files = array(
				'single' => order_export_test_run(500, 'single', $user)[0],
				'multiple' => order_export_test_unzip(order_export_test_run(500, 'multiple', $user)[0])['orders.csv'],
			);
		} finally {
			unset($GLOBALS['order_export_test_cards']);
		}

		foreach ($files as $kind => $text) {
			$rows = order_export_test_order_rows($text);

			foreach (order_export_test_rows('orders') as $order) {
				if (isset($cards[$order['id']])) {
					$card = $cards[$order['id']];
					$name = $who . ', ' . $kind . ', order ' . $order['id'];
					pg_assert_same($card[$column], $rows[$order['order_number']]['card_number'], $name);
					pg_assert_same(($card[0] === '') ? '' : ($may ? '123' : '***'), $rows[$order['order_number']]['card_verification_number'], $name . ': the code');
				}
			}

			pg_assert_same($may, strpos($text, $number) !== false, $who . ', ' . $kind . ': a whole number anywhere in the file');
		}
	}
}

// The rows of the orders in either form, by order number, by heading.
function order_export_test_order_rows($text)
{
	$handle = fopen('php://memory', 'w+b');
	fwrite($handle, substr($text, 3));
	rewind($handle);
	$headings = fgetcsv($handle, 0, ',', '"', '\\');
	$rows = array();

	while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
		if (count($row) === count($headings)) {
			$row = array_combine($headings, $row);
			$rows[$row['order_number']] = $row;
		}
	}

	fclose($handle);

	return $rows;
}

// Units refunded before they were sent are not made and not packed: a file
// that holds some says how many, in a last column of the lines.
function test_order_export_units_refunded_before_sending()
{
	$lines = order_export_test_rows('order_items');
	$line = $lines[0];
	$GLOBALS['order_export_test_refunded'] = array((int) $line['order_id'] => array((int) $line['id'] => array('refunded' => 1, 'returned' => 0)));
	$GLOBALS['order_export_test_units'] = array((int) $line['order_id'] => array((int) $line['id'] => array('refunded' => 1, 'known' => true)));

	try {
		foreach (array(500, 1) as $portion) {
			$rows = array_map(function ($row) {
				return str_getcsv($row, ',', '"', '\\');
			}, explode("\n", trim(order_export_test_unzip(order_export_test_run($portion, 'multiple')[0])['order_items.csv'])));
			$headings = array_shift($rows);

			pg_assert_same(array('notes', 'refunded_before_sending'), array_slice($headings, -2), 'no other column moves');

			foreach ($rows as $row) {
				if (count($row) === count($headings)) {
					pg_assert_same(($row[0] === (string) $line['id']) ? '1' : '0', end($row), 'line ' . $row[0]);
				}
			}

			list($single) = order_export_test_run($portion, 'single');
			pg_assert_same(1, substr_count($single, ',"refunded_before_sending"' . "\n"), 'the single file names it once');
			pg_assert_same(1, substr_count($single, ',"1"' . "\n"), 'on one line');
		}

		// Units that came back had been sent.
		$GLOBALS['order_export_test_refunded'][(int) $line['order_id']][(int) $line['id']] = array('refunded' => 0, 'returned' => 1);
		$GLOBALS['order_export_test_units'][(int) $line['order_id']][(int) $line['id']]['refunded'] = 0;
		pg_assert_same(order_export_test_golden('single.csv'), order_export_test_run(500, 'single')[0], 'a file without one stays as it was');
	} finally {
		unset($GLOBALS['order_export_test_refunded'], $GLOBALS['order_export_test_units']);
	}
}

// In the workbook the shirts are counted and their prices summed: a
// recipient's and a line's cells take the type of their own heading.
function test_order_export_workbook_counts_the_lines()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php';
	$read = function ($csv, $stacked) {
		$handle = fopen('php://memory', 'w+b');
		fwrite($handle, $csv);
		rewind($handle);
		$table = pg_list_excel_table($handle, pg_order_export_excel_types(), 'month_day', $stacked);
		fclose($handle);

		return $table['rows'];
	};
	$csv = '"order_number","code","name","total","city","zip"' . "\n"
		. ',"ship_to_name","zip_code","shipping_cost"' . "\n"
		. ',,"product_name","quantity","price"' . "\n"
		. '"","","Ann","12.50","1","2"' . "\n"
		. ',"Ann","08001","25.20"' . "\n"
		. ',,"KIT-SH","2","22.00"' . "\n"
		. ',,,"print_name","print_number"' . "\n"
		. ',,,"7","08"' . "\n";
	$rows = $read($csv, true);

	pg_assert_same(array('', '', 'Ann', array('money' => 12.5), '1', '2'), $rows[2], 'an order without a number');
	pg_assert_same(array('', 'Ann', '08001', array('money' => 25.2)), $rows[3], 'a recipient: the postcode keeps its zero');
	pg_assert_same(array('', '', 'KIT-SH', 2, array('money' => 22.0)), $rows[4], 'a line');
	pg_assert_same(array('', '', '', '7', '08'), $rows[6], 'an answer is text, not the amount above it');
	pg_assert_same(array('money' => 7.0), $read($csv, false)[6][3], 'a file with one heading is read by it');

	$quantity = 0;

	foreach ($read(order_export_test_golden('single.csv'), true) as $row) {
		$quantity += (count($row) > 4 && ($row[0] === '') && ($row[1] === '') && ($row[2] !== '') && is_int($row[4])) ? $row[4] : 0;
	}

	pg_assert_same((int) array_sum(array_column(order_export_test_rows('order_items'), 'quantity')), $quantity, 'the units of the file can be summed');
	pg_assert_contains("pg_list_excel_capture(pg_order_export_excel_types(), lang('Orders'), true)", pg_test_function_source('pg_order_export'));
}

// Who took the payment, in the last column. Whichever way to pay was chosen,
// a cart, a free order and one whose money has not arrived have none.
function test_order_export_payment_provider()
{
	$order = array('status' => 'exported', 'total' => '1000', 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'x', 'payment_driver' => 'stripe',
		'type' => 'online', 'paid_at' => '1770146600', 'order_date' => '1770146548');

	pg_assert_same('Stripe', pg_order_export_provider($order));
	pg_assert_same('Stripe', pg_order_export_provider(array('payment_driver' => '', 'transaction_id' => 'pi_1') + $order), 'an older order whose payment id tells it');
	pg_assert_same('', pg_order_export_provider(array('payment_driver' => '') + $order), 'the gateway of now is only a guess');
	pg_assert_same('Stripe', pg_order_export_provider(array('status' => 'cancelled') + $order), 'taken, then cancelled');
	pg_assert_same('', pg_order_export_provider(array('status' => 'incomplete', 'paid_at' => '0') + $order), 'a cart sent to the payment page');
	pg_assert_same('', pg_order_export_provider(array('total' => '0', 'payment_method' => 'PayPal Checkout', 'payment_driver' => '') + $order), 'nothing to pay');
	pg_assert_same('', pg_order_export_provider(array('payment_method' => 'Offline Payment', 'payment_driver' => '') + $order), 'a bank transfer');

	$pending = array('payment_method' => 'PayPal Checkout', 'payment_driver' => 'paypal') + $order;
	pg_assert_same('PayPal Checkout', pg_order_export_provider($pending));
	pg_assert_same('', pg_order_export_provider(array('paid_at' => '0') + $pending), 'held for review');
	unset($pending['paid_at']);
	pg_assert_same('PayPal Checkout', pg_order_export_provider($pending), 'a shop that keeps no payment time');

	$headings = pg_order_export_order_headings(array('currency' => false, 'billing' => array('Colour')));
	pg_assert_same(array('installment_charges', 'Colour', 'payment_provider', 'order_note'), array_slice($headings, -4), 'no other column moves');
}

// The buyer's note, in the last column: whole, its line breaks inside the
// cell, and never read as a formula.
function test_order_export_order_note()
{
	$module = order_export_test_module(500);
	$columns = array_fill_keys(array('order_number', 'custom_field_1', 'custom_field_2', 'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_email_address',
		'billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number',
		'billing_fax_number', 'payment_method', 'card_type', 'cardholder', 'card_number', 'expiration_month', 'expiration_year', 'card_verification_number',
		'referral_source_code', 'po_number', 'tax_exempt', 'opt_in', 'subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'total', 'commission',
		'order_date', 'transaction_id', 'authorization_code', 'special_offer_code', 'reference_code', 'tracking_code', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term',
		'utm_content', 'member_id', 'affiliate_code', 'http_referer', 'ip_address', 'installment_charges', 'status', 'charged_currency'), '');
	$cell = function ($note) use ($columns, $module) {
		$cells = call_user_func($module . '\\pg_order_export_order_cells', array('notes' => $note) + $columns, array(), array('currency' => false, 'billing' => array()), array('role' => 0, 'view_card_data' => true));

		return end($cells);
	};

	pg_assert_same("Ring \"\"twice\"\"\nThank you", $cell("Ring \"twice\"\nThank you"));
	pg_assert_same('', $cell(null));
	pg_assert_same("'=1+1", $cell('=1+1'));
}

// Queries go with the portions, never with the orders or their lines.
function test_order_export_queries_by_portion()
{
	order_export_test_run(500, 'single');
	$one = count($GLOBALS['order_export_test_queries']);
	order_export_test_run(3, 'single');
	$portions = (int) ceil(count(order_export_test_rows('orders')) / 3);

	pg_assert_true($one <= 20, 'one portion: ' . $one . ' queries');
	pg_assert_true(count($GLOBALS['order_export_test_queries']) <= $one * $portions, 'no more for each further portion');
}

function test_order_export_portions_cut()
{
	$limits = array('orders' => 3, 'lines' => 10);

	pg_assert_same(array(), pg_order_export_portions(array(), array(), $limits));
	pg_assert_same(array(array(9, 2, 5), array(1)), pg_order_export_portions(array(9, 2, 5, 1), array(), $limits), 'by orders, their order kept');
	pg_assert_same(array(array(1, 2), array(3), array(4)), pg_order_export_portions(array(1, 2, 3, 4), array(1 => 4, 2 => 6, 3 => 1, 4 => 40), $limits), 'by lines; a big order stands alone');
}

function test_order_export_names_in_order_of_first_answer()
{
	pg_assert_same(array('Size', '1', 'size'), pg_order_export_names(array('1' => 7, 'Size' => 3, '01' => 9, 'size' => 12)));
}

// Every filter table keeps its own join out; a join takes each row once.
function test_order_export_sql_filters()
{
	$filter = array('joins' => array('order_items' => 'JOIN_ITEMS', 'ship_tos' => 'JOIN_SHIP', 'billing_states' => 'JOIN_STATES'), 'where' => 'WHERE w', 'status' => 'AND s', 'type' => 'AND t');
	$orders = pg_order_export_sql($filter, 'orders', 'orders.id', 'orders.id', array(4, '7x'));
	$ship_tos = pg_order_export_sql($filter, 'ship_tos', 'ship_tos.id', 'ship_tos.id');

	pg_assert_contains('SELECT DISTINCT orders.id FROM orders LEFT JOIN user', $orders);
	pg_assert_contains('JOIN_ITEMS JOIN_SHIP JOIN_STATES WHERE w AND s AND t AND orders.id IN (4,7) ORDER BY orders.id', $orders);
	pg_assert_contains('SELECT DISTINCT ship_tos.id FROM ship_tos LEFT JOIN orders ON ship_tos.order_id = orders.id', $ship_tos);
	pg_assert_contains(' JOIN_ITEMS JOIN_STATES WHERE', $ship_tos);

	$filter['joins'] = array('order_items' => '', 'ship_tos' => '');
	pg_assert_same(false, strpos(pg_order_export_sql($filter, 'orders', 'orders.id', 'orders.id'), 'DISTINCT'), 'no temporary table without a join');
}

// Only what the file held is marked: complete orders and card data.
function test_order_export_marks()
{
	$marks = array();
	pg_order_export_mark($marks, array('id' => '1', 'status' => 'complete', 'card_number' => '', 'card_verification_number' => ''));
	pg_order_export_mark($marks, array('id' => '2', 'status' => 'incomplete', 'card_number' => '', 'card_verification_number' => ''));
	pg_order_export_mark($marks, array('id' => '3', 'status' => 'cancelled', 'card_number' => '4111111111111111', 'card_verification_number' => ''));
	pg_order_export_mark($marks, array('id' => '4', 'status' => 'complete', 'card_number' => '4111111111111111', 'card_verification_number' => '123'));

	pg_assert_same(array(1 => 1, 3 => 2, 4 => 3), $marks);
}

// The marks are written after the file went out, and not when the browser left.
function test_order_export_marks_after_sending()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');
	$export = substr($source, strpos($source, 'function pg_order_export('), strpos($source, 'function pg_order_export_seconds(') - strpos($source, 'function pg_order_export('));
	$received = substr($export, strpos($export, 'function pg_order_export_received('));

	pg_assert_true(strrpos($export, 'pg_order_export_received($marks);') > strpos($export, 'pg_export_hold_send('), 'a CSV or an archive: after it was sent');
	pg_assert_true(strpos($export, 'register_shutdown_function(') > strpos($export, 'pg_list_excel_capture('), 'a workbook: after the function that sends it');
	pg_assert_true(strpos($received, 'connection_aborted()') < strpos($received, 'pg_order_export_done('), 'a download that was cut off marks nothing');
}

function test_order_export_time()
{
	pg_assert_same(50.0, pg_order_export_seconds(0), 'the limit was lifted');
	pg_assert_same(24.0, pg_order_export_seconds(30));
	pg_assert_same(50.0, pg_order_export_seconds(300));

	pg_assert_same(12000, pg_order_export_offer(12500));
	pg_assert_same(500, pg_order_export_offer(500));
	pg_assert_same(40, pg_order_export_offer(47));
	pg_assert_same(1, pg_order_export_offer(0));
}

// An archive filled side by side, and one whose file is empty.
function test_zip_stream_files_side_by_side()
{
	$one = pg_zip_stream_file('one.csv');
	$two = pg_zip_stream_file('two.csv');
	$text = array('', '');

	for ($i = 0; $i < 2000; $i++) {
		pg_zip_stream_add($one, 'a' . $i . "\n");
		pg_zip_stream_add($two, md5((string) $i));
		$text[0] .= 'a' . $i . "\n";
		$text[1] .= md5((string) $i);
	}

	ob_start();
	pg_zip_stream_print(array($one, $two, pg_zip_stream_file('none.csv')));

	pg_assert_same(array('one.csv' => $text[0], 'two.csv' => $text[1], 'none.csv' => ''), order_export_test_unzip(ob_get_clean()));
}
