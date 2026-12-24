<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the affiliate part of the external API's Customer object and the
 * affiliate filter of GET /customers (includes/api/resources/customers.php):
 * who applied to the affiliate program and who is in it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/commissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

// The affiliate columns as api_customer_select() reads them.
function api_customer_affiliate_test_row($changes = array())
{
	return array_merge(array(
		'id' => '41', 'email_address' => 'ayse@example.com', 'affiliate_approved' => '1',
		'affiliate_name' => 'Ayşe Kaya', 'affiliate_code' => 'AYSE', 'affiliate_commission_rate' => '12.50',
	), $changes);
}

function api_customer_affiliate_test_body($function)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
	$start = strpos($source, 'function ' . $function . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_api_customer_affiliate_an_approved_one()
{
	$part = api_customer_affiliate_present(api_customer_affiliate_test_row(), true, '8.00');

	pg_assert_same(array('approved' => true, 'affiliate_name' => 'Ayşe Kaya', 'affiliate_code' => 'AYSE', 'commission_rate' => 12.5), $part);
	pg_assert_same(array_keys(api_customer_affiliate_schema()), array_keys($part), 'every field declared, in order');
}

function test_api_customer_affiliate_one_who_applied()
{
	$part = api_customer_affiliate_present(api_customer_affiliate_test_row(array('affiliate_approved' => '0', 'affiliate_commission_rate' => '0.00')), true, '8.00');

	pg_assert_same(false, $part['approved']);
	pg_assert_same('AYSE', $part['affiliate_code'], 'the code the applicant chose');
	pg_assert_same(8.0, $part['commission_rate'], 'none of its own: the program\'s default');

	$part = api_customer_affiliate_present(api_customer_affiliate_test_row(array('affiliate_approved' => '0', 'affiliate_code' => '')), true);

	pg_assert_same(null, $part['affiliate_code'], 'made at the approval');
}

// The contact screen says "Not an affiliate" of the same contact.
function test_api_customer_affiliate_null_for_anybody_else()
{
	$nobody = array('affiliate_approved' => '0', 'affiliate_name' => '', 'affiliate_code' => null, 'affiliate_commission_rate' => '0.00');

	pg_assert_same(null, api_customer_affiliate_present($nobody, true, '8.00'));
	pg_assert_same(null, api_customer_affiliate_present(array(), true, '8.00'), 'columns that were not read');
	pg_assert_true(api_customer_affiliate_present(array('affiliate_commission_rate' => '5.00') + $nobody, true) !== null, 'a rate alone opens the screen\'s part too');
	pg_assert_true(api_customer_affiliate_present(array('affiliate_approved' => '1') + $nobody, true) !== null, 'approved without a name');
}

// The contact screen draws no Affiliate Information while the program is off.
function test_api_customer_affiliate_null_while_the_program_is_off()
{
	pg_assert_same(null, api_customer_affiliate_present(api_customer_affiliate_test_row(), false, '8.00'));
}

// One rule for the rate and the same names as the approval's answer.
function test_api_customer_affiliate_says_what_the_approval_says()
{
	foreach (array('12.50', '0.00') as $rate) {
		$row = api_customer_affiliate_test_row(array('affiliate_commission_rate' => $rate));
		$part = api_customer_affiliate_present($row, true, '8.00');
		$approval = api_affiliate_present($row, '8.00');

		foreach ($part as $field => $value) {
			pg_assert_same($approval[$field], $value, $field . ' at ' . $rate);
			pg_assert_same(api_affiliate_schema()[$field], api_customer_affiliate_schema()[$field], $field . ' declared alike');
		}
	}
}

function test_api_customer_affiliate_filter_sql()
{
	pg_assert_same('', api_customer_affiliate_sql(''), 'no filter');
	pg_assert_same("contacts.affiliate_approved = '1'", api_customer_affiliate_sql('approved'));

	$sql = api_customer_affiliate_sql('not_approved');

	pg_assert_contains("contacts.affiliate_approved != '1'", $sql);
	pg_assert_contains("TRIM(COALESCE(contacts.affiliate_name, '')) != ''", $sql);
	pg_assert_contains("TRIM(COALESCE(contacts.affiliate_code, '')) != ''", $sql);
	pg_assert_contains('contacts.affiliate_commission_rate > 0', $sql);
	pg_assert_same('(', $sql[0], 'in brackets, for the conditions beside it');
}

// The filter joins the condition the count and the page share, after the row
// rule, and is refused while the program is off.
function test_api_customer_affiliate_filter_in_the_list()
{
	$body = api_customer_affiliate_test_body('api_customers_list');

	$owner = strpos($body, 'api_customer_owner_filter(');
	$filter = strpos($body, 'api_customer_affiliate_sql(');
	$paged = strpos($body, '$paged_where = $where;');

	pg_assert_true(($owner !== false) && ($filter !== false) && ($owner < $filter) && ($filter < $paged));
	pg_assert_contains("'affiliate_program_off'", $body);

	foreach (array('affiliate_approved', 'affiliate_name', 'affiliate_code', 'affiliate_commission_rate') as $column) {
		pg_assert_contains('contacts.' . $column, api_customer_select(), 'every Customer read selects it');
	}
}

function test_api_customer_affiliate_route_and_documents()
{
	$filter = null;

	foreach (api_schema() as $route) {
		if ($route['id'] === 'customers.list') {
			pg_assert_same('customers:read', $route['scope']);

			foreach ($route['params'] as $param) {
				if ($param['name'] === 'affiliate') {
					$filter = $param;
				}
			}
		}
	}

	pg_assert_true($filter !== null, 'declared, so OpenAPI and the MCP tool have it');
	pg_assert_same('query', $filter['in']);
	pg_assert_same('enum', $filter['type']);
	pg_assert_same(array('approved', 'not_approved'), $filter['values']);
	pg_assert_contains('switched off', $filter['description'], 'a list of those not approved holds more than applicants');

	pg_assert_same('CustomerAffiliate?', api_customer_schema()['affiliate']);
	pg_assert_same('api_customer_affiliate_schema', api_openapi_objects()['CustomerAffiliate']);
}

// The name, the code and the rate are written on the contact screen.
function test_api_customer_affiliate_is_not_written()
{
	foreach (api_customer_writable() as $field => $column) {
		pg_assert_true(strpos($field . ' ' . $column, 'affiliate') === false, $field);
	}

	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('customers.create', 'customers.update'), true)) {
			pg_assert_false((bool) preg_grep('/affiliate|commission/', array_column($route['params'], 'name')), $route['id']);
		}
	}
}
