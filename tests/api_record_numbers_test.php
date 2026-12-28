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
