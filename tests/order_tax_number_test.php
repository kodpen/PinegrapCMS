<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax number an order keeps itself
 * (includes/fn/order_tax_number.php): the one reader, what a checkout
 * writes, the doors that write it and the account an order opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/checkout_source.php');

function order_tax_test_row($number, $office = '')
{
	return array('tax_number' => $number, 'tax_office' => $office);
}

function test_order_tax_the_orders_own_else_the_cards()
{
	$card = order_tax_test_row('DE123456789', 'Berlin');

	pg_assert_same(order_tax_test_row('FR40303265045', 'Paris'), pg_order_tax_pair(order_tax_test_row('FR40303265045', 'Paris'), $card), 'the order\'s own');
	pg_assert_same($card, pg_order_tax_pair(order_tax_test_row(''), $card), 'the card\'s');
	pg_assert_same($card, pg_order_tax_pair(array('id' => 4), $card), 'a row read before the columns');
	pg_assert_same(order_tax_test_row(''), pg_order_tax_pair(null, null), 'neither');
	pg_assert_same(order_tax_test_row('FR40303265045'), pg_order_tax_pair(order_tax_test_row('FR40303265045'), $card), 'the card\'s office belongs to another number');
	pg_assert_same(order_tax_test_row('DE 123.456.789', 'Berlin'), pg_order_tax_pair(order_tax_test_row('DE 123.456.789'), $card), 'one number written two ways');
}

// An order without a number of its own takes the card's only when it does
// not name another person. The comparison is the billing step's.
function test_order_tax_another_person_takes_none()
{
	$card = order_tax_test_row('1234567890', 'Kadıköy') + array('first_name' => 'John', 'last_name' => 'Smith');
	$order = function ($first, $last, $company = '', $number = '', $office = '') {
		return order_tax_test_row($number, $office) + array('billing_first_name' => $first, 'billing_last_name' => $last, 'billing_company' => $company);
	};
	$cards = order_tax_test_row('1234567890', 'Kadıköy');
	$none = order_tax_test_row('');

	foreach (array(
		'another person' => array($order('Jane', 'Doe'), $card, $none),
		'a shortened name' => array($order('J.', 'Smith'), $card, $none),
		'another person, with a company' => array($order('Jane', 'Doe', 'ACME'), $card, $cards),
		'a company of spaces is none' => array($order('Jane', 'Doe', ' '), $card, $none),
		'the same name in other case and spaces' => array($order(' JOHN', 'smith  '), $card, $cards),
		'an order that names nobody' => array($order('', null), $card, $cards),
		'a card that names nobody' => array($order('Jane', 'Doe'), array('first_name' => '', 'last_name' => null) + $card, $cards),
		'a number typed for the order' => array($order('Jane', 'Doe', '', '10000000146', 'Beşiktaş'), $card, order_tax_test_row('10000000146', 'Beşiktaş')),
		'the card\'s number typed for the order' => array($order('Jane', 'Doe', '', '123 456 78 90'), $card, order_tax_test_row('123 456 78 90', 'Kadıköy')),
		'no card' => array($order('Jane', 'Doe'), null, $none),
	) as $name => $case) {
		pg_assert_same($case[2], pg_order_tax_of($case[0], $case[1]), $name);
	}
}

// pg_order_tax() and pg_order_tax_settle() over rows held in memory: what an
// order is placed with, and what it goes by afterwards.
function test_order_tax_another_person_is_placed_without_one()
{
	if (!function_exists('PgOrderTaxPlaced\\pg_order_tax')) {
		$code = '';

		foreach (array('pg_order_tax_own', 'pg_order_tax_row', 'pg_order_tax_card', 'pg_order_tax', 'pg_order_tax_settle') as $function) {
			$code .= pg_test_function_source($function) . "\n";
		}

		eval('namespace PgOrderTaxPlaced;
			function pg_order_tax_ready() { return true; }
			function pg_contact_since_of($table, $id, $contact_id) { return $contact_id; }
			function db_item($sql) {
				preg_match("/FROM (\\w+) WHERE id = .(\\d+)/", $sql, $at);
				preg_match("/^SELECT (.+?) FROM/", $sql, $columns);
				$row = $GLOBALS["order_tax_placed"][$at[1]][$at[2]] ?? null;
				return $row ? array_intersect_key($row, array_flip(explode(", ", $columns[1]))) : null;
			}
			function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
			function pg_order_tax_write($id, $values) { $GLOBALS["order_tax_placed"]["orders"][$id] = $values + $GLOBALS["order_tax_placed"]["orders"][$id]; }
			' . $code);
	}

	$row = function ($id, $first, $last, $number = '', $company = '') {
		return array('id' => $id, 'contact_id' => 7, 'billing_first_name' => $first, 'billing_last_name' => $last, 'billing_company' => $company) + order_tax_test_row($number);
	};
	$GLOBALS['order_tax_placed'] = array(
		'contacts' => array(7 => array('id' => 7, 'first_name' => 'John', 'last_name' => 'Smith') + order_tax_test_row('1234567890')),
		'orders' => array(1 => $row(1, 'Jane', 'Doe'), 2 => $row(2, 'JOHN', 'Smith'), 3 => $row(3, 'Jane', 'Doe', '', 'ACME'), 4 => $row(4, 'Jane', 'Doe', '10000000146')),
	);
	$orders = &$GLOBALS['order_tax_placed']['orders'];

	try {
		foreach (array(1 => '', 2 => '1234567890', 3 => '1234567890', 4 => '10000000146') as $id => $number) {
			\PgOrderTaxPlaced\pg_order_tax_settle($id);
			pg_assert_same($number, $orders[$id]['tax_number'], 'order ' . $id . ' is placed with');
			pg_assert_same($number, \PgOrderTaxPlaced\pg_order_tax($id)['tax_number'], 'order ' . $id . ' by its id');
			pg_assert_same($number, \PgOrderTaxPlaced\pg_order_tax($id, 7)['tax_number'], 'order ' . $id . ' and its contact');
			pg_assert_same($number, \PgOrderTaxPlaced\pg_order_tax($orders[$id])['tax_number'], 'order ' . $id . ' by its row');
			pg_assert_same($number, \PgOrderTaxPlaced\pg_order_tax(array('id' => $id, 'contact_id' => 7))['tax_number'], 'order ' . $id . ', a row read without the names');
		}

		pg_assert_same('1234567890', \PgOrderTaxPlaced\pg_order_tax(0, 7)['tax_number'], 'a sale that is no order yet');

		// Staff write one on View Order, and an order placed before keeps the
		// card's that stands on it.
		foreach (array('20000000046', '1234567890') as $number) {
			$orders[1]['tax_number'] = $number;
			\PgOrderTaxPlaced\pg_order_tax_settle(1);
			pg_assert_same($number, \PgOrderTaxPlaced\pg_order_tax(1)['tax_number'], 'written on the order');
		}
	} finally {
		unset($orders, $GLOBALS['order_tax_placed']);
	}
}

// What a checkout's tax boxes start with.
function test_order_tax_the_boxes_start_without_another_persons()
{
	foreach (array('get_billing_information.php', 'includes/fn/widgets_billing_information.php', 'includes/fn/widgets_express_order.php', 'includes/fn/vat_checkout.php') as $file) {
		$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_order_tax_of(', $code, $file);
		pg_assert_false(strpos($code, 'pg_order_tax_pair('), $file);
	}
}

function test_order_tax_what_a_checkout_writes()
{
	pg_assert_same(order_tax_test_row('3130557669', 'Kadıköy'), pg_order_tax_typed(' 313 055.76-69', ' Kadıköy ', 'TR'));
	pg_assert_same(order_tax_test_row('12.345.678/0001-95'), pg_order_tax_typed('12.345.678/0001-95', null, 'BR'), 'a new number drops the office of the one before');
	pg_assert_same(order_tax_test_row(''), pg_order_tax_typed('', '', 'DE'), 'an emptied box clears it');
	pg_assert_same(array('tax_office' => 'Berlin'), pg_order_tax_typed(null, 'Berlin', 'DE'));
	pg_assert_same(array(), pg_order_tax_typed(null, null, 'DE'), 'a form without the boxes');

	$long = pg_order_tax_typed(str_repeat('7', 40), str_repeat('ğ', 140), 'DE');
	pg_assert_same(array(20, 100), array(mb_strlen($long['tax_number']), mb_strlen($long['tax_office'])), 'cut to the columns');
}

// The columns are as wide as the card's, on a new site and on an upgraded one.
function test_order_tax_columns_are_the_cards()
{
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	foreach (array('tax_number' => 'varchar(32)', 'tax_office' => 'varchar(100)') as $column => $type) {
		foreach (array('contacts', 'orders') as $table) {
			$start = (int) strpos($baseline, 'CREATE TABLE `' . $table . '` (');
			$create = substr($baseline, $start, strpos($baseline, ';', $start) - $start);
			pg_assert_contains('`' . $column . '` ' . $type . " NOT NULL DEFAULT ''", $create, $table);
		}
	}
}

// Every door that takes or places an order writes the number, and before
// anything reads it.
function test_order_tax_every_door_writes_it()
{
	$read = function ($file) {
		return pg_test_checkout_source($file);
	};

	foreach (array('express_order.php', 'billing_information.php', 'submit_order.php') as $file) {
		$code = $read($file);
		$typed = strpos($code, 'pg_order_tax_save_typed(');
		pg_assert_true(($typed !== false) && ($typed < strpos($code, "['update_contact'] : null) !== false)")), $file . ': whatever the buyer chose for the card');
	}

	$complete = $read('includes/fn/order_completion.php');
	$settle = strpos($complete, 'pg_order_tax_settle($order_id)');
	pg_assert_true(($settle !== false) && ($settle < strpos($complete, "pg_announce('order.created'")), 'a web order, a renewal, a fee');

	$counter = $read('includes/fn/local_order.php');
	$settle = strpos($counter, 'pg_order_tax_settle($order_id)');
	pg_assert_true(($settle !== false) && ($settle > strpos($counter, "contact_id = '\" . (int) \$contact_id")), 'a counter sale, once its contact is written');

	pg_assert_contains('pg_order_tax_write($order_id, mp_order_tax($customer, $billing))', $read('includes/api/outbound/orders.php'));
	pg_assert_contains("array('tax_number' => '', 'tax_office' => '')", $read('order_history_retrieve_order.php'), 'an order handed to another person');

	// A cart opened through its link shows nothing of who filled it before.
	$reset = pg_cart_link_reset_columns(false, true);
	pg_assert_same(array('', ''), array($reset['tax_number'] ?? null, $reset['tax_office'] ?? null), 'a cart link');
	pg_assert_false(array_key_exists('tax_number', pg_cart_link_reset_columns(false, false)), 'before the columns');
}

function test_order_tax_a_renewal_keeps_the_first_orders()
{
	$columns = pg_subscription_renewal_tax_columns(array('tax_exempt' => 0) + order_tax_test_row('DE123456789', 'Berlin'));

	pg_assert_same(array('DE123456789', 'Berlin'), array($columns['tax_number'], $columns['tax_office']));
	pg_assert_false(array_key_exists('tax_number', pg_subscription_renewal_tax_columns(array('tax_exempt' => 0))), 'before the columns');
}

function test_order_tax_a_marketplace_names_its_buyer()
{
	foreach (array('orders.php', 'connectors/trendyol.php', 'connectors/n11.php') as $file) {
		require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/' . $file);
	}

	$billing = array('country' => 'TR');
	pg_assert_same(order_tax_test_row('3130557669', 'Kadıköy'), mp_order_tax(array('tax_number' => '313 055 7669', 'tax_office' => 'Kadıköy'), $billing));

	foreach (array('', '11111111111', '00000000000', '123****8901', null, array('1')) as $none) {
		pg_assert_same(array(), mp_order_tax(array('tax_number' => $none, 'tax_office' => 'x'), $billing), 'names nobody');
	}

	$address = array('taxNumber' => '3130557669', 'taxOffice' => 'Kadıköy');
	pg_assert_same(order_tax_test_row('3130557669', 'Kadıköy'), mp_trendyol_tax(array('commercial' => true, 'identityNumber' => '11111111111', 'invoiceAddress' => $address)));
	pg_assert_same(order_tax_test_row('10000000146'), mp_trendyol_tax(array('commercial' => false, 'identityNumber' => '10000000146', 'invoiceAddress' => array())));

	pg_assert_same(order_tax_test_row('3130557669', 'Kadıköy'), mp_n11_tax(array('taxId' => '3130557669', 'taxOffice' => 'Kadıköy', 'tcIdentityNumber' => '10000000146')));
	pg_assert_same(order_tax_test_row('3130557669', 'Kadıköy'), mp_n11_tax(array('taxId' => '', 'billingAddress' => array('taxId' => '3130557669', 'taxHouse' => 'Kadıköy'))));
	pg_assert_same(order_tax_test_row('10000000146'), mp_n11_tax(array('billingAddress' => array('tcId' => '10000000146', 'taxId' => null))));
	pg_assert_same(order_tax_test_row(''), mp_n11_tax(array()));
}

// The person's number on the card and on the order go together.
function test_order_tax_an_erasure_takes_it_off_the_order()
{
	$fields = pg_privacy_erase_tables()['orders']['fields'];

	pg_assert_same(array('', ''), array($fields['tax_number'] ?? null, $fields['tax_office'] ?? null));
}

// The account an order opens carries the order's number. Where the card names
// another one, the name and the address come from the order with it.
function test_order_tax_the_account_an_order_opens()
{
	$card = array('title' => 'Alpha GmbH', 'is_person' => false, 'address' => 'Alphaweg 1', 'city' => 'Berlin', 'district' => '', 'state' => '',
		'postcode' => '10115', 'country_code' => 'DE', 'email' => 'a@example.com', 'phone' => '1') + order_tax_test_row('DE123456789', 'Berlin');
	$order = array('id' => 9, 'billing_company' => 'Beta SARL', 'billing_address_1' => 'Rue B 2', 'billing_city' => 'Paris', 'billing_zip_code' => '75001', 'billing_country' => 'FR');
	$picked = function ($data) {
		return array($data['title'], $data['address'], $data['tax_number'], $data['tax_office']);
	};

	pg_assert_same(array('Beta SARL', 'Rue B 2', 'FR40303265045', ''), $picked(erp_account_data_with_order($card, $order + order_tax_test_row('FR40303265045'), 7)), 'another firm');
	pg_assert_same(array('Alpha GmbH', 'Alphaweg 1', 'DE123456789', 'Berlin'), $picked(erp_account_data_with_order($card, $order + order_tax_test_row('DE123456789'), 7)), 'the card\'s firm keeps its name');
	pg_assert_same(array('Alpha GmbH', 'Alphaweg 1', 'DE123456789', 'Berlin'), $picked(erp_account_data_with_order($card, $order + order_tax_test_row(''), 7)), 'an order without a number');
	pg_assert_same(array('Alpha GmbH', 'Alphaweg 1', 'FR40303265045', ''), $picked(erp_account_data_with_order(order_tax_test_row('') + $card, $order + order_tax_test_row('FR40303265045'), 7)), 'a card without one');
}

function test_order_tax_the_difference_says_where_the_number_is()
{
	$difference = array('contact_tax_number' => 'FR40303265045', 'account_tax_number' => 'DE123456789', 'account_title' => 'Alpha GmbH', 'own' => true);

	pg_assert_contains('contact card gives', erp_order_tax_number_difference_text($difference));
	pg_assert_contains('order was placed with the tax number FR40303265045', erp_order_tax_number_difference_text($difference + array('on_order' => true)));
	pg_assert_contains("empty(\$difference['on_order'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php'), 'the card is not offered for a number it does not decide');
}

// The fill keeps its place and its end in the database and holds no schema.
function test_order_tax_the_fill_goes_on_and_ends_once()
{
	$steps = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$step = substr($steps, (int) strpos($steps, 'function upgrade_2026_11_0_order_tax_number_fill('));
	$step = substr($step, 0, (int) strpos($step, "\n}\n"));

	pg_assert_true(strpos($steps, 'upgrade_2026_11_0_order_own_tax_number();') < strpos($steps, 'upgrade_2026_11_0_order_tax_number_fill();'), 'after its columns');
	pg_assert_true(strpos($step, "\$place() === 'done'") < strpos($step, 'pg_order_tax_fill_range('), 'done is read first');
	pg_assert_contains('install_pause(', $step, 'in portions');
	pg_assert_contains("\$keep('done') && (\$place() === 'done')", $step, 'the end is read back');
	pg_assert_false(strpos($step, 'install_add_column'), 'no schema');
}
