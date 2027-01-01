<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The checkout over the storefront API: the cart's own token opens it and
 * nothing else does, a call writes what it was sent and no more, and the
 * answer lists what is still missing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout_pay.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_confirm.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');

function _storefront_checkout_run()
{
	static $answers = null;

	if ($answers === null) {
		$answers = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_checkout_run.php')), true);
	}

	pg_assert_true(is_array($answers), 'the helper answered');

	return $answers;
}

function _storefront_checkout_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'storefront.checkout.') === 0) {
			$routes[substr($route['id'], 20)] = $route;
		}
	}

	return $routes;
}

function test_storefront_checkout_starts_with_an_email_address()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('422 email', false, array()), $run['no_email'], 'a guest says where the order\'s e-mails go');
	pg_assert_same('404 not_found', $run['get_before'][0]);
	pg_assert_same(array('404 not_found', false), array_slice($run['update_before'], 0, 2));
	pg_assert_same(array('422 email,phone', false, array('')), $run['bad'], 'every wrong field at once, and nothing written');
	pg_assert_same(array('422 country', false, array('')), $run['bad_country']);
	pg_assert_same(array('409 cart_empty', false, array('')), $run['empty'], 'a cart whose lines are all saved for later');
	pg_assert_same(array('taken', true, array('a@example.com', 'Ring twice', 'US', 'TX', 'P1', '0')), $run['created'], 'the note is plain text, the billing step stays open');
	pg_assert_same('taken', $run['get'][0]);
	pg_assert_same(array('own@example.com'), $run['customer'][2], 'the account\'s');
	pg_assert_same(array('work@example.com'), $run['customer_again'][2]);
	pg_assert_same(array('taken', false, array('work@example.com')), $run['customer_kept'], 'one under way keeps what it has');
}

function test_storefront_checkout_rehearsal_writes_nothing()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('rehearsed created', false, array('')), $run['rehearsed']);
	pg_assert_same(array('rehearsed updated', false, array('a@example.com')), $run['rehearsed_again']);
}

function test_storefront_checkout_writes_what_it_is_sent()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('US', 'TX', '78701', 'Austin'), $run['one_field'][2]);
	pg_assert_same(array('US', 'TX', '78701', 'Austin'), $run['same_country'][2]);
	pg_assert_same(array('DE', '', '53111', 'Austin'), $run['new_country'][2], 'the state was the other country\'s');
	pg_assert_same(array('', '', 'DE'), $run['cleared'][2], 'an empty text clears');
	pg_assert_same(array('422 email', false, array('a@example.com')), $run['email_kept'], 'but the e-mail address stays');
	pg_assert_same(array('1', 'EUR'), $run['market'][2], 'an address moves the cart to no other market');
}

// A state the shop does not know would be taxed and shipped as the whole
// country is.
function test_storefront_checkout_takes_a_state_of_the_country()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('422 state', false), array_slice($run['state_unknown'], 0, 2));
	pg_assert_same('TX', $run['state_named'][2][1], 'a name is kept as its code');
	pg_assert_same('CA', $run['state_coded'][2][1]);
	pg_assert_same('Bayern', $run['state_unlisted'][2][1], 'a country whose states the shop does not list');
}

function test_storefront_checkout_exemption_is_for_its_country()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('1', 'DE1'), $run['exempt_city'][2]);
	pg_assert_same(array('0', ''), $run['exempt_moved'][2]);
}

function test_storefront_checkout_is_the_carts_owners_alone()
{
	$refused = _storefront_checkout_run()['refused'];
	$expected = array('no_token' => '401 cart_token_required', 'forged' => '401 cart_token_invalid', 'account' => '401 cart_token_invalid',
		'being_paid' => '409 cart_being_paid', 'held' => '409 cart_busy', 'ordered' => '410 cart_closed');

	foreach ($expected as $case => $answer) {
		foreach (array('create', 'get', 'update') as $call) {
			pg_assert_same(array($answer, false), $refused[$case][$call], $case . ', ' . $call . ': refused before anything is written');
		}
	}
}

function test_storefront_checkout_lists_what_is_missing()
{
	$order = array_fill_keys(pg_order_billing_columns(), 'x');
	$needs = array('state' => true, 'zip_code' => true);
	$offered = array(1 => array('id' => '1'), 2 => array('id' => '2'));
	$recipient = array('id' => 5, 'shipping_method_id' => 3, 'arrival_date_id' => 2, 'arrival_date' => '2027-02-03');
	$fields = function ($order, $recipients, $offered = array(), $filled = true, $today = '2027-02-01') use ($needs) {
		return array_map(function ($row) { return $row['field'] . (($row['recipient_id'] !== null) ? '@' . $row['recipient_id'] : ''); },
			api_storefront_checkout_missing($order, $needs, $recipients, $offered, $filled, $today));
	};

	pg_assert_same(array(), $fields($order, array($recipient), $offered));
	pg_assert_same(array(), $fields($order, array()), 'nothing is shipped');
	pg_assert_same(array('lines'), $fields($order, array(), array(), false));
	pg_assert_same(array('email', 'first_name', 'last_name', 'address_1', 'city', 'country', 'state', 'zip', 'phone'), $fields(array(), array()), 'by the names a call sends');
	pg_assert_same(array('shipping_method_id@5', 'arrival_date_id@6'),
		$fields($order, array(array('shipping_method_id' => null) + $recipient, array('id' => 6, 'arrival_date_id' => null, 'arrival_date' => null) + $recipient), $offered));
	pg_assert_same(array('arrival_date_id@5'), $fields($order, array(array('arrival_date_id' => 9) + $recipient), $offered), 'a date that is no longer offered');
	pg_assert_same(array('arrival_date_id@5'), $fields($order, array($recipient), $offered, true, '2027-02-04'), 'a day that is over');
	pg_assert_same(array(), $fields($order, array(array('arrival_date_id' => null, 'arrival_date' => null) + $recipient)), 'a shop that offers none asks for none');
}

// A site without a page for the billing details asks them on its Order
// Preview: who the buyer is, the address only where something reads it.
function test_storefront_checkout_asks_what_the_order_preview_asks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
	$facts = array('lines' => 1, 'recipients' => 0);
	$needs = array('state' => true, 'zip_code' => true);
	$fields = function ($asked) use ($needs) {
		return array_column(api_storefront_checkout_missing(array('billing_country' => 'US'), $needs, array(), array(), true, '2027-01-01', array(), $asked), 'field');
	};

	pg_assert_same(array('email', 'first_name', 'last_name', 'phone'), $fields(pg_order_preview_billing_columns($facts)));
	pg_assert_same(array('email', 'first_name', 'last_name', 'address_1', 'city', 'state', 'zip', 'phone'), $fields(pg_order_preview_billing_columns(array('tax_unshipped' => true) + $facts)), 'a taxed file');
	pg_assert_same($fields(array()), $fields(pg_order_preview_billing_columns(array('billing_page' => true) + $facts)), 'a page of the site takes them all');

	// The checkout asks the page's own question, and the order takes the address of its one recipient as there.
	pg_assert_contains('pg_order_preview_billing_asked($order_id)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php'));
	pg_assert_contains('pg_order_preview_billing_from_recipient($order_id)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_confirm.php'));
}

function test_storefront_checkout_names_the_empty_forms_of_its_products()
{
	$order = array_fill_keys(pg_order_billing_columns(), 'x');
	$empty = function ($line, $piece, $label) { return array('name' => 'order_item_' . $line . '_quantity_number_' . $piece . '_form_field_7', 'label' => $label); };
	$missing = api_storefront_checkout_missing($order, array('state' => false, 'zip_code' => false), array(), array(), true, '2027-01-01',
		array($empty(12, 1, 'Text'), $empty(12, 2, 'Text'), $empty(12, 1, 'Cup: Name & date'), $empty(13, 1, 'Text')));

	pg_assert_same(array(array('form', 12), array('form', 12), array('form', 13)), array_map(function ($row) { return array($row['field'], $row['line_id']); }, $missing), 'once a line and field');
	pg_assert_contains('Cup: Name & date', $missing[1]['message'], 'plain text');

	foreach (array_merge($missing, api_storefront_checkout_missing(array(), array('state' => true, 'zip_code' => true), array(), array(), false, '2027-01-01')) as $row) {
		pg_assert_same(array_keys(api_storefront_checkout_schema()['missing'][0]), array_keys($row));
	}
}

function test_storefront_checkout_routes_say_what_they_take()
{
	$routes = _storefront_checkout_routes();
	$sent = array_merge(array_column($routes['create']['params'], 'name'), array('shipping_method_id', 'arrival_date_id', 'lines'));

	pg_assert_same(array('create', 'get', 'update', 'documents', 'payment_intent', 'confirm'), array_keys($routes));

	foreach ($routes as $key => $route) {
		pg_assert_same(array(true, false, 'storefront:checkout'), array($route['cart_token'], $route['mcp'], $route['scope']), $key);
		// The card fields' call changes nothing, so it has nothing to rehearse.
		pg_assert_same(($route['method'] === 'POST') && ($key !== 'payment_intent'), !empty($route['dry_run']), $key . ' rehearses a change');
		pg_assert_true(function_exists($route['handler']), $route['handler']);
		pg_assert_same(array('documents' => 'storefront_checkout_pay', 'payment_intent' => 'storefront_pay_fields', 'confirm' => 'storefront_confirm')[$key] ?? 'storefront_checkout', isset($route['file']) ? basename($route['file'], '.php') : api_route_file($route['id']));
		pg_assert_same(array(), array_values(array_intersect(array('user_id', 'customer_id', 'contact_id', 'order_id', 'cart_id', 'vat_id', 'card_number'), array_column($route['params'], 'name'))), $key . ' names no person or cart');
		pg_assert_same($key === 'confirm', in_array('total', array_column($route['params'], 'name'), true), $key . ': an amount is only held against the one of the server');
	}

	foreach (api_storefront_checkout_missing(array(), array('state' => true, 'zip_code' => true), array(), array(), true, '2027-01-01') as $row) {
		pg_assert_true(in_array($row['field'], $sent, true), $row['field'] . ' can be sent');
	}
}

function test_storefront_checkout_tells_the_cart_from_the_charge()
{
	$schema = api_storefront_checkout_schema();

	pg_assert_true(isset($schema['cart_totals']['total']), 'the name a client reads already');
	pg_assert_same('StorefrontCheckoutTotals?', $schema['totals'], 'null while something is missing');
	pg_assert_contains('not what will be charged', _storefront_checkout_routes()['get']['description']);
}

function test_storefront_checkout_arrival_dates_have_the_documented_keys()
{
	$keys = array_keys(api_storefront_checkout_schema()['arrival_dates'][0]);
	$row = array('id' => '2', 'code' => 'S', 'name' => 'Pick', 'description' => '', 'arrival_date' => '0000-00-00', 'custom' => '1', 'custom_maximum_arrival_date' => '2027-03-01');
	$custom = api_storefront_checkout_arrival_date_present($row);
	$fixed = api_storefront_checkout_arrival_date_present(array('custom' => '0', 'arrival_date' => '2027-02-14') + $row);

	pg_assert_same($keys, array_keys($custom));
	pg_assert_same(array(null, true, '2027-03-01'), array($custom['arrival_date'], $custom['custom'], $custom['latest']));
	pg_assert_same(array('2027-02-14', false, null), array($fixed['arrival_date'], $fixed['custom'], $fixed['latest']));
}

// What the website keeps of an account (its e-mail address, its address book)
// is told to that account alone, and typed data starts nothing by itself.
function test_storefront_checkout_tells_a_guest_nothing_of_an_account()
{
	$run = _storefront_checkout_run();
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php');

	pg_assert_same(array('taken', true, array('', '', '')), $run['guest_of_known_email'], 'an address of an account brings none of its data');
	pg_assert_false(preg_match('/address_book|contacts\s+SET|INTO contacts|consent_log|opt_in|email_campaign/i', $source) === 1, 'no address book, contact, consent or mail');
}

function test_storefront_checkout_tax_number_is_checked_before_it_is_written()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('422 tax_number', false, array('', '', '', '0')), $run['tax_form']);
	pg_assert_same(array('1234567890', 'Moda', '', '0'), $run['tax_kept'][2]);
	pg_assert_same(array('1234567891', '', '', '0'), $run['tax_new_number'][2], 'the office was the other number\'s');
	pg_assert_same(array('422 tax_number', false, array('', '', '', '0')), $run['vat_unknown']);
	pg_assert_same(array(array('rehearsed updated', false, array('', '', '', '0')), 0), $run['vat_rehearsed'], 'a rehearsal asks no service');
}

// As submit_order() does before the payment: a number the EU's service gave
// up, or a certificate that ran out, sells nothing without tax.
function test_storefront_checkout_asks_again_what_an_exemption_stands_on()
{
	$taken = _storefront_checkout_run()['tax_taken'];
	$all = array('vat', 'settle', 'open', 'taxed');

	pg_assert_same(array($all, array()), $taken['holds']);
	pg_assert_same(array(array('vat', 'open', 'taxed'), array('warning vat_id V < 1')), $taken['vat'], 'the sentence is plain text already');
	pg_assert_same(array($all, array('warning tax_exempt C')), $taken['certificate']);
	pg_assert_same(array(array('settle', 'open', 'taxed'), array()), $taken['rehearsed'], 'a rehearsal asks no service');
}

// The website keeps for the visit that the box was left empty. A call that
// changes the address asks nobody, so its answer must not be taxed by it: the
// next call would answer without tax.
function test_storefront_checkout_address_turns_no_certificate_off()
{
	$run = _storefront_checkout_run();

	pg_assert_same(null, $run['mark_moved'], 'the customer said nothing');
	pg_assert_same(array('by' => 'hand'), $run['mark_said'], 'what was said stays');
}

function test_storefront_checkout_reverse_charge_stands_on_its_number()
{
	$run = _storefront_checkout_run();

	pg_assert_same(array('FRGOOD', '', 'FRGOOD', '1'), $run['vat_known'][2]);
	pg_assert_same(array('422 tax_number', false, array('FRGOOD', '', 'FRGOOD', '1')), $run['vat_then_unknown'], 'a refused number changes nothing');
	pg_assert_same(array(array('taken', true, array('FRGOOD', '', 'FRGOOD', '1')), 0), $run['vat_not_asked_again'], 'another field asks no service');
	pg_assert_same(array('FRGOOD', '', '', '0'), $run['vat_moved'][2], 'another country has its tax');
	pg_assert_same(array('FRGOOD', '', '', '1'), $run['exempt_said'][2], 'the buyer\'s word, as the shop takes it');
}
