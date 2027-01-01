<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the papers and channels of an order name the tax number the
 * order goes by (pg_order_tax()), not the one its contact card holds today:
 * the printed order, the orders export, Paraşüt, the API's order, the
 * webhook payloads and the VAT check of a renewal.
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
require_once(__DIR__ . '/order_export_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_vat.php');

// The orders each reader is asked about, as a query joined to the contacts
// gives them, and what the order goes by.
function order_tax_readers_test_cases()
{
	return array(
		'its own, and a card changed since' => array(
			array('contact_id' => '7', 'tax_number' => '3130557669', 'tax_office' => 'Kadıköy', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş'),
			array('tax_number' => '3130557669', 'tax_office' => 'Kadıköy')),
		'its own without an office, and a card changed since' => array(
			array('contact_id' => '7', 'tax_number' => '3130557669', 'tax_office' => '', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş'),
			array('tax_number' => '3130557669', 'tax_office' => '')),
		'none of its own' => array(
			array('contact_id' => '7', 'tax_number' => '', 'tax_office' => '', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş'),
			array('tax_number' => '1234567808', 'tax_office' => 'Beşiktaş')),
		'another person' => array(
			array('contact_id' => '7', 'tax_number' => '', 'tax_office' => '', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş', 'contact_first_name' => 'John', 'contact_last_name' => 'Smith', 'billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'billing_company' => ''),
			array('tax_number' => '', 'tax_office' => '')),
		'another person, with a company' => array(
			array('contact_id' => '7', 'tax_number' => '', 'tax_office' => '', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş', 'contact_first_name' => 'John', 'contact_last_name' => 'Smith', 'billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'billing_company' => 'ACME'),
			array('tax_number' => '1234567808', 'tax_office' => 'Beşiktaş')),
		'the same person in other case' => array(
			array('contact_id' => '7', 'tax_number' => '', 'tax_office' => '', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş', 'contact_first_name' => 'John', 'contact_last_name' => 'Smith', 'billing_first_name' => ' JOHN', 'billing_last_name' => 'smith ', 'billing_company' => ''),
			array('tax_number' => '1234567808', 'tax_office' => 'Beşiktaş')),
		'a marketplace order whose buyer has a card without a number' => array(
			array('type' => 'marketplace', 'contact_id' => '8', 'tax_number' => '10000000146', 'tax_office' => '', 'contact_tax_number' => '', 'contact_tax_office' => ''),
			array('tax_number' => '10000000146', 'tax_office' => '')),
		'a guest without a card' => array(
			array('contact_id' => '0', 'tax_number' => '3130557669', 'tax_office' => 'Kadıköy', 'contact_tax_number' => null, 'contact_tax_office' => null),
			array('tax_number' => '3130557669', 'tax_office' => 'Kadıköy')),
		'a guest without a number' => array(
			array('contact_id' => '0', 'tax_number' => '', 'tax_office' => '', 'contact_tax_number' => null, 'contact_tax_office' => null),
			array('tax_number' => '', 'tax_office' => '')),
		'before the columns' => array(
			array('contact_id' => '7', 'contact_tax_number' => '1234567808', 'contact_tax_office' => 'Beşiktaş'),
			array('tax_number' => '1234567808', 'tax_office' => 'Beşiktaş')),
	);
}

function test_order_tax_readers_one_query_answers_many_orders()
{
	foreach (order_tax_readers_test_cases() as $name => $case) {
		pg_assert_same($case[1], pg_order_tax_joined($case[0]), $name);
	}

	pg_assert_same('orders.tax_number, orders.tax_office, orders.billing_first_name, orders.billing_last_name, orders.billing_company, contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name, contacts.tax_number AS contact_tax_number, contacts.tax_office AS contact_tax_office', pg_order_tax_columns_sql(true));
	pg_assert_same('orders.billing_first_name, orders.billing_last_name, orders.billing_company, contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name, contacts.tax_number AS contact_tax_number, contacts.tax_office AS contact_tax_office', pg_order_tax_columns_sql(false), 'before the columns');
}

function test_order_tax_readers_the_api_order()
{
	$row = array_fill_keys(array('id', 'order_number', 'status', 'order_date', 'billing_first_name', 'billing_last_name', 'billing_email_address', 'billing_company',
		'billing_phone_number', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code', 'billing_country',
		'payment_method', 'transaction_id', 'special_offer_code'), '') + array('tax_lines' => array());

	foreach (order_tax_readers_test_cases() as $name => $case) {
		$order = api_order_present($case[0] + $row);
		pg_assert_same($case[1], array('tax_number' => $order['tax_number'], 'tax_office' => $order['tax_office']), $name);
	}

	pg_assert_contains('orders.tax_number, orders.tax_office, orders.billing_first_name', api_order_select(array('tax_number')));
	pg_assert_false(strpos(api_order_select(array()), 'orders.tax_number') !== false, 'an update that has yet to add the columns');
	pg_assert_same(array('string', 'string'), array(api_order_schema()['tax_number'], api_order_schema()['tax_office']));
}

// The two columns stand last of an order's row, only in a file with a
// number, and no query is asked for a row.
function test_order_tax_readers_the_orders_export()
{
	$cases = array_values(order_tax_readers_test_cases());
	$orders = order_export_test_rows('orders');
	$expected = array();
	$GLOBALS['order_export_test_tax'] = array();

	foreach ($orders as $key => $order) {
		$case = $cases[$key % count($cases)];
		$GLOBALS['order_export_test_tax'][$order['id']] = $case[0];
		$expected[$order['id']] = array_values($case[1]);
	}

	try {
		foreach (array(500, 3) as $portion) {
			// A cell may hold line breaks.
			$file = fopen('php://memory', 'w+b');
			fwrite($file, order_export_test_unzip(order_export_test_run($portion, 'multiple')[0])['orders.csv']);
			$queries = $GLOBALS['order_export_test_queries'];
			rewind($file);
			$rows = array();

			while (is_array($row = fgetcsv($file, 0, ',', '"', '\\'))) {
				$rows[] = $row;
			}

			fclose($file);
			$headings = array_shift($rows);
			$seen = 0;

			pg_assert_same(array('tax_number', 'tax_office'), array_slice($headings, -2), 'no other column moves');

			foreach ($rows as $row) {
				pg_assert_same($expected[$row[0]], array_slice($row, -2), 'order ' . $row[0]);
				$seen++;
			}

			pg_assert_same(count($expected), $seen, 'every order was read');

			if ($portion === 500) {
				$asked = preg_grep('/contact_tax_number/', $queries);
				pg_assert_same(2, count($asked), 'one query for the headings, one for the orders');
			}

			pg_assert_same(1, substr_count(order_export_test_run($portion, 'single')[0], ',"tax_number","tax_office"' . "\n"), 'the single file');
		}
	} finally {
		unset($GLOBALS['order_export_test_tax']);
	}
}

// _parasut_order_identity() with the field set to the tax number, over cards
// held here.
function order_tax_readers_test_identity(array $order, array $card)
{
	if (!function_exists('PgOrderTaxReaders\\_parasut_order_identity')) {
		$code = '';

		foreach (array('_parasut_order_identity', 'pg_order_tax', 'pg_order_tax_own', 'pg_order_tax_ready', 'pg_order_tax_row', 'pg_order_tax_card', 'pg_order_tax_of') as $function) {
			$code .= pg_test_function_source($function) . "\n";
		}

		eval('namespace PgOrderTaxReaders;
			const PARASUT_TC_IN_FIELD = "tax_number";
			function defined($name) { return true; }
			function db_item($sql) { return (strpos($sql, "FROM contacts") !== false) ? $GLOBALS["order_tax_readers_card"] : null; }
			function db_value($sql) { return ""; }
			function pg_schema_has() { return true; }
			function _parasut_order_invoice_load() {}
			function erp_account_country($country) { return $country; }
			' . $code);
	}

	$GLOBALS['order_tax_readers_card'] = $card;

	return \PgOrderTaxReaders\_parasut_order_identity($order);
}

function test_order_tax_readers_parasut()
{
	$card = array('tax_number' => '123 456 78 08', 'tax_office' => 'Beşiktaş');
	$order = array('id' => '4', 'contact_id' => '7', 'billing_country' => 'TR', 'tax_number' => '3130557669', 'tax_office' => 'Kadıköy');

	pg_assert_same('3130557669', order_tax_readers_test_identity($order, $card), 'the order\'s own');
	pg_assert_same('1234567808', order_tax_readers_test_identity(array('tax_number' => '', 'tax_office' => '') + $order, $card), 'the card\'s');
	pg_assert_same('3130557669', order_tax_readers_test_identity(array('contact_id' => '0') + $order, $card), 'an order without a contact');
	pg_assert_same('', order_tax_readers_test_identity(array('tax_number' => '', 'tax_office' => '', 'billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'billing_company' => '') + $order, $card + array('first_name' => 'John', 'last_name' => 'Smith')), 'another person');
	pg_assert_same('', order_tax_readers_test_identity(array('contact_id' => '0', 'tax_number' => '', 'tax_office' => '') + $order, $card));

	$sheets = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_orders.php');
	pg_assert_contains("\$identification_number = pg_order_tax_joined(\$row)['tax_number'];", $sheets, 'the contacts sheet');
}

// No reader of an order asks the card alone.
function test_order_tax_readers_none_asks_the_card()
{
	foreach (array('print_order.php', 'edit_orders.php', 'includes/fn/parasut.php', 'includes/fn/order_export.php', 'includes/api/resources/orders.php') as $file) {
		$code = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_false(strpos($code, "\$row['contact_tax_number']") !== false, $file);
		pg_assert_same(0, preg_match('/SELECT tax_number FROM contacts/', $code), $file);
	}
}

function test_order_tax_readers_the_webhooks_and_an_erasure()
{
	$payloads = api_webhook_event_payloads();

	foreach (array('order.created', 'marketplace.order.imported') as $event) {
		foreach (array('tax_number', 'tax_office') as $field) {
			pg_assert_same('string', $payloads[$event]['fields'][$field][0] ?? null, $event);
			pg_assert_same('', pg_privacy_webhook_fields($event)[$field] ?? null, $event . ': an erasure empties it in the queue');
		}

		pg_assert_true(pg_privacy_webhook_names_person($event, array('id' => 12), array('order_ids' => array(12))), $event . ': the person\'s order');
		pg_assert_false(pg_privacy_webhook_names_person($event, array('id' => 13), array('order_ids' => array(12))), $event . ': another one');
	}

	pg_assert_false(array_key_exists('tax_number', pg_privacy_webhook_fields('order.cancelled')));
}

// The order's own number before the card's, and the card's still asked: a
// customer gives a new id there.
function test_order_tax_readers_the_renewals_vat_check()
{
	$state = array('status' => 'valid', 'id' => 'FR40303265045');
	$ended = array('status' => 'ended') + $state;
	$ask = function ($state, $order, $card) {
		return pg_subscription_vat_candidates($state, array($order, $card), 'FR');
	};

	pg_assert_same(array('FR40303265045'), $ask($state, 'FR40303265045', 'FR 40 303265045'), 'one id, asked once');
	pg_assert_same(array('FR40303265045', 'FR83404833048'), $ask($state, 'FR40303265045', 'FR83404833048'), 'the card names another company');
	pg_assert_same(array('FR83404833048', 'FR40303265045'), $ask($ended, 'FR40303265045', 'FR83404833048'), 'a new id on the card is asked first once the old one ended');
	pg_assert_same(array('FR83404833048', 'FR40303265045'), $ask($ended, 'FR83404833048', ''), 'staff corrected the order\'s');
	pg_assert_same(array('FR83404833048', 'FR61954506077', 'FR40303265045'), $ask($ended, 'FR83404833048', 'FR61954506077'), 'the order\'s before the card\'s');
	pg_assert_same(array('FR40303265045'), $ask($ended, '', 'DE129273398'), 'another state\'s is not asked');
	pg_assert_contains('AS order_tax_number', pg_subscription_vat_rows_sql());
}

// A renewal sold under another id than the first order names that one alone.
function test_order_tax_readers_a_renewal_names_one_company()
{
	$order = array('tax_exempt' => '1', 'vat_id' => 'FR40303265045', 'billing_country' => 'FR', 'tax_number' => '40303265045', 'tax_office' => 'Paris');
	$state = array('status' => 'valid', 'id' => 'FR40303265045', 'confirmed_at' => 5, 'request_id' => '');
	$renewal = function ($order, $state, $reason) {
		$written = pg_subscription_tax_order($order, $state, $reason);

		return array($written['vat_id'], $written['tax_number'] ?? null, $written['tax_office'] ?? null);
	};

	pg_assert_same(array('FR40303265045', '40303265045', 'Paris'), $renewal($order, $state, 'reverse_charge'), 'the first order\'s id: as it was typed');
	pg_assert_same(array('FR83404833048', 'FR83404833048', ''), $renewal($order, array('id' => 'FR83404833048') + $state, 'reverse_charge'));
	pg_assert_same(array('FR83404833048', 'FR 83 404833048', 'Lyon'), $renewal(array('tax_number' => 'FR 83 404833048', 'tax_office' => 'Lyon') + $order, array('id' => 'FR83404833048') + $state, 'reverse_charge'), 'the order was corrected to it');
	pg_assert_same(array('', '40303265045', 'Paris'), $renewal($order, array('id' => 'FR83404833048', 'status' => 'ended') + $state, ''), 'taxed: the buyer keeps the number');

	unset($order['tax_number'], $order['tax_office']);
	pg_assert_same(array('FR83404833048', null, null), $renewal($order, array('id' => 'FR83404833048') + $state, 'reverse_charge'), 'before the columns');
}
