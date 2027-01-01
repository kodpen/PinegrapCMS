<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the numbers the external API gives beside the ids of orders,
 * invoices, quotes and receipts (includes/api/record_numbers.php): every id
 * field of an answer has its number, a page takes one read a table, and a key
 * without the permission of the record gets null.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/gift_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/commissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $do with these scopes on the call.
function api_record_numbers_test_as(array $scopes, $do)
{
	$before = api_current_scopes();
	api_current_scopes($scopes);

	try {
		return $do();
	} finally {
		api_current_scopes($before);
	}
}

// The id fields of a declaration that have no number beside them.
function api_record_numbers_test_missing($where, array $fields)
{
	// The two of a recurring invoice are named otherwise; a line of a late fee
	// and the answer of an e-document have their invoice's as number.
	$other = array('source_invoice_id' => 'source_number', 'last_invoice_id' => 'last_number');
	$missing = array();

	foreach ($fields as $name => $type) {
		if (is_array($type)) {
			$missing = array_merge($missing, api_record_numbers_test_missing($where . '.' . $name, $type));
		} elseif (is_string($name) && preg_match('/(^|_)(order|invoice|quote|receipt)_id$/', $name)) {
			$number = $other[$name] ?? substr($name, 0, -3) . '_number';

			if (!isset($fields[$number]) && !(in_array($where, array('ErpLateFee.lines.0', 'ErpInvoiceEdocument'), true) && isset($fields['number']))) {
				$missing[] = $where . '.' . $name;
			}
		}
	}

	return $missing;
}

function test_api_record_numbers_every_id_field_has_its_number()
{
	api_openapi_load_declarations();

	$missing = array();

	foreach (api_openapi_objects() + erp_openapi_objects() + ws_openapi_objects() as $name => $declare) {
		if (function_exists($declare)) {
			$missing = array_merge($missing, api_record_numbers_test_missing($name, (array) call_user_func($declare)));
		}
	}

	// A draft has no number until it is issued.
	pg_assert_same(array('ErpLateFee.draft_invoice_id'), $missing);
}

function test_api_record_numbers_none_and_the_permission()
{
	api_record_numbers_test_as(array('orders:read'), function () {
		pg_assert_same('1729', api_record_number('1729', 'orders:read'));
		pg_assert_same(null, api_record_number('0', 'orders:read'), 'an order not completed');
		pg_assert_same(null, api_record_number(null), 'a cart');
		pg_assert_same(null, api_record_number('INV-1', 'erp:read'), 'the key reads no accounting');
		pg_assert_same('INV-1', api_record_number('INV-1'), 'the route asked already');
	});
}

function test_api_record_numbers_ids_by_table()
{
	pg_assert_same(array(
		'orders'       => array(7 => 7),
		'erp_invoices' => array(3 => 3, 4 => 4),
	), api_record_number_ids(array(
		array('order_id' => '7', 'invoice_id' => '3', 'parent_invoice_id' => '4'),
		array('order_id' => '7', 'invoice_id' => '0', 'parent_invoice_id' => '3'),
		array('order_id' => null),
	), array('order_id', 'invoice_id', 'parent_invoice_id')));
}

// A page of 100 rows: one read of each table, the second one of a table the
// database does not have left out.
function test_api_record_numbers_one_read_a_table()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_API_PANEL', true);
$asked = array();
function pg_schema_has($table, $column = null) { return $table !== 'erp_quotes'; }
function api_rows($sql) {
	$GLOBALS['asked'][] = $sql;
	preg_match_all('/\d+/', substr($sql, strpos($sql, 'IN (')), $ids);
	return array_map(function ($id) { return array('id' => $id, 'number' => ($id === '5') ? null : 'N' . $id); }, $ids[0]);
}
require $pg_dir . '/includes/api/record_numbers.php';
$rows = array();
for ($i = 1; $i <= 100; $i++) { $rows[] = array('id' => $i, 'order_id' => (string) $i, 'quote_id' => '9'); }
$rows[] = array('id' => 101, 'order_id' => '0');
$out = api_rows_numbered($rows, array('order_id', 'quote_id'));
echo json_encode(array(count($asked), strpos($asked[0], 'FROM orders WHERE id IN (1,2,3') !== false, $out[6], $out[4]['order_number'], $out[100]['order_number'], count(api_rows_numbered(array())), count($asked)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1, true, array('id' => 7, 'order_id' => '7', 'quote_id' => '9', 'order_number' => 'N7', 'quote_number' => ''), '', '', 0, 1), $run);
}

function test_api_record_numbers_gift_card_and_its_uses()
{
	$card = array('id' => '4', 'code' => '1234567890123456', 'amount' => '5000', 'balance' => '0', 'order_id' => '1015', 'order_number' => '1729', 'from_name' => '',
		'recipient_email_address' => '', 'message' => '', 'delivery_date' => '', 'expiration_date' => '', 'notes' => '', 'created_timestamp' => '1', 'last_modified_timestamp' => '1');

	$told = api_record_numbers_test_as(array('gift_cards:read', 'orders:read'), function () use ($card) { return api_gift_card_present($card); });
	$untold = api_record_numbers_test_as(array('gift_cards:read'), function () use ($card) { return api_gift_card_present($card); });

	pg_assert_same(array(1015, '1729'), array($told['order_id'], $told['order_number']));
	pg_assert_same(array(1015, null), array($untold['order_id'], $untold['order_number']), 'gift_cards:read alone');
	pg_assert_contains('orders.order_number', pg_test_function_source('api_gift_card_answer'), 'a use has it from its own query');
}

function test_api_record_numbers_answers_and_subscription()
{
	pg_assert_same('1729', api_order_answers_present(1015, 2, 1, 0, array(), '1729')['order_number']);
	pg_assert_same(null, api_order_answers_present(1015, 2, 1, 0, array(), '0')['order_number']);
	pg_assert_contains('o.order_number', api_customer_subscriptions_select_sql());
}

// A return without its order's number read would say the order has none.
function test_api_record_numbers_every_return_is_numbered()
{
	foreach (array(
		'api_returns_list'         => 'api_rows_numbered(',
		'api_returns_get'          => 'api_rows_numbered(',
		'api_returns_update'       => 'api_rows_numbered(',
		'api_orders_returns'       => 'api_rows_numbered(',
		'api_orders_returns_create' => "\$row['order_number'] = \$order['order_number'];",
	) as $function => $does) {
		pg_assert_contains($does, pg_test_function_source($function), $function);
	}

	pg_assert_contains('api_rows_numbered(', pg_test_function_source('ws_record_site_return_read'));
}

// The deposit's state, its payment and what went back are the booking's own.
function test_api_record_numbers_booking()
{
	$row = array('id' => '12', 'service_id' => '3', 'staff_id' => '5', 'user_id' => '0', 'name' => 'Ada', 'email' => '', 'phone' => '', 'notes' => '',
		'start_at' => '1793440800', 'end_at' => '1793442600', 'status' => 'confirmed', 'source' => 'site', 'hold_until' => '0', 'created_at' => '1793000000', 'updated_at' => '1793000100',
		'order_id' => '1015', 'order_number' => '1729', 'paid_at' => '1793440000', 'deposit_back' => array('state' => 'partly', 'back' => 2500));
	$present = function () use ($row) { return api_booking_present($row, array(), array()); };

	$told = api_record_numbers_test_as(array('bookings:read', 'orders:read'), $present);
	$untold = api_record_numbers_test_as(array('bookings:read'), $present);

	pg_assert_same('1729', $told['order_number']);
	pg_assert_same(null, $untold['order_number'], 'bookings:read alone');
	pg_assert_same(1015, $untold['order_id']);
	pg_assert_same(array('partly_refunded', 2500, true), array($untold['deposit_state'], $untold['deposit_refunded'], $untold['paid_at'] !== null), 'the deposit is told');
	unset($told['order_number'], $untold['order_number']);
	pg_assert_same($told, $untold, 'nothing else differs');
}

function test_api_record_numbers_commission_and_its_profile()
{
	$row = array('id' => '12', 'reference_code' => 'K7Q2M9', 'affiliate_code' => 'ayse', 'order_id' => '1015', 'order_number' => '1729', 'exchanged_order_number' => '1688',
		'amount' => '1250', 'status' => 'payable', 'recurring_commission_profile_id' => '0', 'order_item_id' => '9001', 'enabled' => '1', 'start_date' => '2026-03-15',
		'period' => 'monthly', 'number_of_commissions' => '0', 'product_name' => 'Hosting', 'product_short_description' => '', 'affiliate_contact_id' => null, 'affiliate_name' => null,
		'created_username' => null, 'created_timestamp' => '1760000000', 'last_modified_username' => null, 'last_modified_timestamp' => '1760086400');

	foreach (array('api_commission_present' => array('order_number' => '1729', 'exchange_for_order_number' => '1688'), 'api_commission_recurring_profile_present' => array('order_number' => '1729')) as $present => $numbers) {
		$do = function () use ($present, $row) { return $present($row); };
		$told = api_record_numbers_test_as(array('commissions:read', 'orders:read'), $do);
		$untold = api_record_numbers_test_as(array('commissions:read'), $do);

		pg_assert_same($numbers, array_intersect_key($told, $numbers), $present);
		pg_assert_same(array_fill_keys(array_keys($numbers), null), array_intersect_key($untold, $numbers), $present . ' with commissions:read alone');
		pg_assert_same(1015, $untold['order_id']);
		pg_assert_same(array_diff_key($told, $numbers), array_diff_key($untold, $numbers), 'nothing else differs');
	}
}

function test_api_record_numbers_event_reservation()
{
	$row = array('id' => '31', 'order_id' => '1015', 'order_number' => '1729', 'status' => 'complete', 'recurrence_number' => '0', 'quantity' => '1', 'order_date' => '1760000000');
	$present = function () use ($row) { return api_calendar_reservation_present($row, false); };

	$told = api_record_numbers_test_as(array('calendars:read', 'orders:read'), $present);
	$untold = api_record_numbers_test_as(array('calendars:read'), $present);

	pg_assert_same(1729, $told['order_number'], 'a whole number, as declared');
	pg_assert_same(null, $untold['order_number'], 'calendars:read alone');
	pg_assert_same(1015, $untold['order_id']);
	pg_assert_same(null, api_record_numbers_test_as(array('orders:read'), function () use ($row) { return api_calendar_reservation_present(array('order_number' => '0') + $row, false); })['order_number'], 'none');
}
