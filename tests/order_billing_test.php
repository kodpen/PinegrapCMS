<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one write of a cart's billing data (includes/fn/order_billing.php), and
 * what the checkout asks before an order is placed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');

// The statement and the values each write sends, in a process of its own.
function _order_billing_writes()
{
	$code = 'define("PG_FUNCTIONS_DIR", 1);'
		. 'function db_q($sql, $params) { global $sent; $sent[] = array($sql, $params); return true; }'
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php', true) . ';'
		. 'pg_order_billing_write("7", array("tax_exempt" => 1, "billing_city" => "O\'Fallon", "status" => "complete", "user_id" => 3));'
		. 'pg_order_billing_write("7 OR 1=1", array());'
		. 'echo json_encode($sent);';

	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)), true);
}

function test_order_billing_writes_the_given_columns_alone()
{
	pg_assert_same(array(
		array("UPDATE orders SET billing_city = ?, tax_exempt = ?, billing_complete = '0' WHERE id = ?", array('O\'Fallon', '1', '7')),
		array("UPDATE orders SET billing_complete = '0' WHERE id = ?", array('7'))
	), _order_billing_writes(), 'no other column of the order, and one order');
}

function test_order_billing_has_one_writer_before_the_order_is_placed()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php');

	pg_assert_contains('pg_order_billing_write($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0, $billing);', $page);
	pg_assert_contains('pg_order_billing_write($order_id, $values);', $api);
	pg_assert_false(preg_match('/billing_first_name\s*=/', $page . $api) === 1);
}

function test_order_billing_asks_what_the_purchase_asks()
{
	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	preg_match_all("/validate_required_field\('(billing_\w+)', (lang\('[^']+'\)|pg_address_required_error\(.+\))\)/", $submit, $asked, PREG_SET_ORDER);
	$page = array();

	foreach ($asked as $match) {
		$page[$match[1]] = $match[2];
	}

	$missing = array_keys(pg_order_billing_missing(array(), array('state' => true, 'zip_code' => true)));
	pg_assert_same(array(), array_merge(array_diff($missing, array_keys($page)), array_diff(array_keys($page), $missing)));

	$short = pg_order_billing_missing(array('billing_city' => ' ', 'billing_country' => 'DE'), array('state' => false, 'zip_code' => false));
	pg_assert_true(isset($short['billing_city']), 'blanks are no answer');
	pg_assert_false(isset($short['billing_country']) || isset($short['billing_state']) || isset($short['billing_zip_code']));
}

function test_order_billing_names_the_city_and_state_box_as_the_country_does()
{
	$needs = array('state' => true, 'zip_code' => true);

	foreach (array('TR', 'US', '') as $country) {
		$missing = pg_order_billing_missing(array('billing_country' => $country), $needs);

		pg_assert_same(pg_address_required_error('city', $country), $missing['billing_city'], $country);
		pg_assert_same(pg_address_required_error('state', $country), $missing['billing_state'], $country);
	}

	$turkey = pg_order_billing_missing(array('billing_country' => 'TR'), $needs);
	$other = pg_order_billing_missing(array('billing_country' => 'US'), $needs);
	pg_assert_true(($turkey['billing_city'] !== $other['billing_city']) && ($turkey['billing_state'] !== $other['billing_state']));
}

// An order sent from the order preview of a site without a billing page.
function test_order_billing_from_the_signed_in_buyers_contact()
{
	$contact = array('salutation' => '', 'first_name' => 'Ada', 'last_name' => ' Kaya ', 'company' => null, 'business_phone' => '5125550100', 'email_address' => 'ada@example.test', 'business_city' => 'Austin');

	pg_assert_same(
		array('billing_first_name' => 'Ada', 'billing_last_name' => 'Kaya', 'billing_phone_number' => '5125550100', 'billing_email_address' => 'ada@example.test'),
		pg_order_billing_from_contact(array('billing_first_name' => null, 'billing_email_address' => ''), $contact),
		'who the buyer is; no address, which would change the tax'
	);
	pg_assert_same(
		array('billing_last_name' => 'Kaya', 'billing_phone_number' => '5125550100'),
		pg_order_billing_from_contact(array('billing_first_name' => 'Eve', 'billing_email_address' => 'eve@example.test'), $contact),
		'what the order holds stays'
	);
	pg_assert_same(array(), pg_order_billing_from_contact(array(), array('email_address' => 'no address')), 'no e-mail address that is none');
	pg_assert_same(array(), pg_order_billing_from_contact(array(), array()), 'an empty contact');
}

function test_order_billing_for_somebody_else_takes_no_title_or_company_of_the_contact()
{
	$contact = array('salutation' => 'Mr.', 'first_name' => 'John', 'last_name' => 'Smith', 'company' => 'ACME', 'business_phone' => '1', 'email_address' => 'john@example.test');
	$typed = function ($first, $last, $more = array()) {
		return $more + array('billing_first_name' => $first, 'billing_last_name' => $last, 'billing_phone_number' => '2', 'billing_email_address' => 'x@example.test');
	};
	$both = array('billing_salutation' => 'Mr.', 'billing_company' => 'ACME');

	pg_assert_same($both, pg_order_billing_from_contact($typed(' john', 'SMITH '), $contact), 'the contact\'s own name');
	pg_assert_same(array(), pg_order_billing_from_contact($typed('Jane', 'Doe'), $contact), 'another person');
	pg_assert_same(array('billing_company' => 'ACME'), pg_order_billing_from_contact($typed('Jane', 'Doe'), array('company' => 'ACME')), 'a contact that names no person');

	pg_assert_same(array('billing_salutation' => '', 'billing_company' => ''), pg_order_billing_from_contact($typed('Jane', 'Doe', $both), $contact, $both), 'taken at a refused purchase, before the name was changed');
	pg_assert_same(array(), pg_order_billing_from_contact($typed('Jane', 'Doe', $both), $contact), 'the order\'s own stay');
}

function test_order_billing_unasked_is_written_on_the_way_out()
{
	$code = 'define("PG_FUNCTIONS_DIR", 1); $sent = array();'
		. 'function validate_email_address($a) { return strpos($a, "@") !== false; }'
		. 'function db_item($sql) { return (strpos($sql, "FROM contacts") !== false) ? array("first_name" => "Ada", "email_address" => "ada@example.test") : array("billing_first_name" => ""); }'
		. 'function db_q($sql, $params) { global $sent; $sent[] = array($sql, $params); return true; }'
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php', true) . ';'
		. 'pg_order_billing_unasked_write(7, 0); pg_order_billing_unasked_write(7, 3);'
		. 'echo json_encode($sent);';

	pg_assert_same(
		array(array('UPDATE orders SET billing_first_name = ?, billing_email_address = ? WHERE id = ?', array('Ada', 'ada@example.test', '7'))),
		json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)), true),
		'a signed-in buyer once, a guest never'
	);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$from = (int) strpos($source, '// A site without a page that takes the billing details asks them on');
	$block = substr($source, $from, (int) strpos($source, '// If billing info is not complete, show error.') - $from);
	$way_out = strpos($block, "if (!pg_payment_is_return_mode(");

	pg_assert_true(($way_out !== false) && (strpos($block, 'pg_order_billing_unasked_write(') > $way_out), 'before the buyer leaves for a payment page');
}

function test_order_billing_block_is_shown_with_something_in_it()
{
	pg_assert_false(pg_order_billing_shown("<br /><br />\n &nbsp; "), 'line breaks alone');
	pg_assert_false(pg_order_billing_shown("\n\n"), 'plain text without a line');
	pg_assert_true(pg_order_billing_shown('<br />ada@example.test<br />'), 'an address');

	foreach (array('get_order_preview.php', 'get_order_receipt.php', 'get_view_order_screen_content.php', 'get_order_receipt_in_plain_text.php') as $file) {
		pg_assert_contains('pg_order_billing_shown($output_billing_information', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
