<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery address of a subscription as the shop sees and
 * changes it (includes/fn/subscription_address_shop.php): the panel's
 * Subscriptions screen and the Site API's address routes
 * (includes/api/resources/customers.php).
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');

function subscription_address_shop_test_address(array $over = array())
{
	return array_merge(array('ship_to_name' => 'Home', 'salutation' => '', 'first_name' => 'Ada', 'last_name' => 'Kaya', 'company' => '',
		'address_1' => 'Rue Neuve 4', 'address_2' => '', 'city' => 'Lyon', 'state' => '', 'zip_code' => '69001', 'country' => 'FR',
		'phone_number' => '0400', 'address_type' => 'residential'), $over);
}

function subscription_address_shop_test_option(array $over = array())
{
	return array_merge(array('entry_id' => 31, 'current' => false, 'title' => 'Work <1>', 'line' => 'Ada Kaya, Rue Neuve 4', 'code' => '',
		'change' => null, 'address' => subscription_address_shop_test_address()), $over);
}

function subscription_address_shop_test_state(array $options, array $to = array())
{
	return array(
		'to'      => $to + array('source' => 'first_order', 'entry_id' => 0, 'fell_back' => false, 'address' => subscription_address_shop_test_address()),
		'options' => $options,
		'unsent'  => false,
	);
}

function subscription_address_shop_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function subscription_address_shop_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// A list's rows get the address the renewal would use; a row nothing more is
// sent for gets none.
function test_subscription_address_shop_rows_take_the_one_answer()
{
	$row = function ($id, array $over = array()) {
		return array_merge(array('id' => (string) $id, 'user_id' => '17', 'status' => 'active', 'product_id' => '44', 'address_book_id' => null, 'ship_to_id' => '60'), $over);
	};
	$stored = array($row(1), $row(2, array('address_book_id' => '31')), $row(3, array('address_book_id' => '32')), $row(4, array('address_book_id' => '99')),
		$row(5, array('ship_to_id' => '0')), $row(6, array('status' => 'cancelled')), $row(7, array('ship_to_id' => '61')));
	$entries = array(31 => array('id' => '31', 'user' => '17') + subscription_address_shop_test_address(array('address_1' => 'Work 1')),
		32 => array('id' => '32', 'user' => '18') + subscription_address_shop_test_address(array('address_1' => 'Not theirs')));
	$recipients = array(60 => array('id' => '60', 'shipping_method_id' => '3', 'district' => 'Centre') + subscription_address_shop_test_address(),
		61 => array('id' => '61', 'shipping_method_id' => '9') + subscription_address_shop_test_address());
	$found = pg_subscription_rows_addresses_of($stored, $entries, $recipients, array(9 => 2));

	pg_assert_same(array(1, 2, 3, 4), array_keys($found), 'digital, cancelled and collected ones have none');
	pg_assert_same(array('first_order', 'Rue Neuve 4', 'Centre'), array($found[1]['source'], $found[1]['address']['address_1'], $found[1]['address']['district']));
	pg_assert_same(array('chosen', 31, 'Work 1'), array($found[2]['source'], $found[2]['entry_id'], $found[2]['address']['address_1']));
	pg_assert_same(array('first_order', true, 'Rue Neuve 4'), array($found[3]['source'], $found[3]['fell_back'], $found[3]['address']['address_1']), 'another customer\'s entry is never shown');
	pg_assert_true($found[4]['fell_back'], 'a deleted entry');
	pg_assert_same($stored, array_values($stored));
}

function test_subscription_address_shop_fact_and_dialog()
{
	$state = subscription_address_shop_test_state(array(
		subscription_address_shop_test_option(array('entry_id' => 0, 'current' => true, 'title' => 'First')),
		subscription_address_shop_test_option(array('change' => array('amount' => 12000, 'date' => '', 'stays' => false))),
		subscription_address_shop_test_option(array('entry_id' => 32, 'code' => 'not_delivered')),
	));
	$row = array('id' => '7', 'amount' => '11900', 'currency' => 'EUR');

	$fact = pg_subscription_address_shop_fact($state);
	pg_assert_contains('Rue Neuve 4', $fact);
	pg_assert_contains(h(lang('Address of the first order')), $fact);

	$html = pg_subscription_address_shop_dialog($row, $state, '<input name="token">');
	pg_assert_contains('<input name="token">', $html);
	pg_assert_contains('name="action" value="address"', $html);
	pg_assert_contains('name="entry_id" value="0" id="subscription_address_0" aria-describedby="subscription_address_0_help" required checked>', $html);
	pg_assert_contains('value="32" id="subscription_address_32" aria-describedby="subscription_address_32_help" required disabled>', $html);
	pg_assert_contains(h(pg_subscription_address_refusal_text('not_delivered')), $html, 'the reason stands on the card');
	pg_assert_contains(h(lang(array('string' => 'Address number: {var:1}', 'vars' => array(32)))), $html, 'the number the Site API asks for');
	pg_assert_false(strpos($html, h(lang(array('string' => 'Address number: {var:1}', 'vars' => array(0))))) !== false);
	pg_assert_contains('Work &lt;1&gt;', $html);
	pg_assert_contains(pg_money_figure(120, 'EUR'), $html, 'the amount before saving');
	pg_assert_contains(h(lang(array('string' => 'New amount: {var:1}. The customer is told its date at least {var:2} days before it is charged.', 'vars' => array(pg_money_figure(120, 'EUR') . ' EUR', pg_subscription_price_notice_days())))), $html, 'the staff are not spoken to as the customer');
	pg_assert_same(1, substr_count($html, 'type="submit"'));

	$html = pg_subscription_address_shop_dialog($row, subscription_address_shop_test_state(array($state['options'][0])), '');
	pg_assert_false(strpos($html, 'type="submit"') !== false, 'nothing else to choose, nothing to save');
	pg_assert_contains(h(lang('No address is saved in the address book of this customer.')), $html);
}

function test_subscription_address_shop_fact_says_what_is_wrong()
{
	$fell = subscription_address_shop_test_state(array(), array('fell_back' => true));
	pg_assert_contains(h(lang('The address chosen before is no longer in the customer\'s address book, so the subscription goes to the address of its first order again.')), pg_subscription_address_shop_fact($fell));

	$none = subscription_address_shop_test_state(array(), array('source' => 'none', 'address' => null));
	pg_assert_contains(h(lang('No delivery address is known for this subscription.')), pg_subscription_address_shop_fact($none));

	$unsent = array('unsent' => true) + subscription_address_shop_test_state(array(), array('source' => 'chosen', 'entry_id' => 31));
	pg_assert_contains(h(lang('No shipping method carries this product to this address any more. A renewal is still charged, and its order has no shipping method.')), pg_subscription_address_shop_fact($unsent));
	pg_assert_false(strpos(pg_subscription_address_shop_fact(subscription_address_shop_test_state(array())), 'shipping method') !== false);
}

// The panel goes through the one writer, behind the screen's gate and token,
// and the history names who did it.
function test_subscription_address_shop_change_goes_through_the_one_writer()
{
	$source = subscription_address_shop_test_source('pg_subscription_address_shop_change');
	pg_assert_contains('pg_subscription_address_set($id, (int) $entry_id, null, $detail)', $source);

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	$at = strpos($screen, 'pg_subscription_address_shop_change(');
	pg_assert_true($at !== false);
	pg_assert_true(strpos($screen, 'validate_ecommerce_access($user);') < $at);
	pg_assert_true(strpos($screen, 'validate_token_field();') < $at, 'the form token is checked first');
	pg_assert_contains('pg_subscription_operator_detail($user)', substr($screen, $at, 200), 'the staff member stands in the history');

	foreach (array(null, '', 'x', '-1', array('1')) as $value) {
		pg_assert_same(array(false, lang('Please choose a delivery address.')), array_values(pg_subscription_address_shop_change(7, $value, 'd')), 'no choice sent');
	}
}

// The renewal's mails go to the account's address: the screen, the API and
// the assistant's search name that one.
function test_subscription_customer_email_is_the_accounts()
{
	$pdo = new PDO('sqlite::memory:');
	$email = function ($account, $order) use ($pdo) {
		$value = function ($text) use ($pdo) {
			return ($text === null) ? 'NULL' : $pdo->quote($text);
		};

		return $pdo->query('SELECT ' . pg_subscription_customer_email_sql() . ' FROM (SELECT ' . $value($account) . ' AS user_email) AS u, (SELECT ' . $value($order) . ' AS billing_email_address) AS o')->fetchColumn();
	};

	pg_assert_same('new@example.com', $email('new@example.com', 'old@example.com'), 'the current one');
	pg_assert_same('old@example.com', $email('', 'old@example.com'), 'an account without one');
	pg_assert_same('old@example.com', $email(null, 'old@example.com'), 'a deleted account');
	pg_assert_same('', $email(null, null));

	pg_assert_contains(pg_subscription_customer_email_sql() . ' AS customer_email', pg_subscription_operator_select_sql());
	pg_assert_contains(pg_subscription_customer_email_sql() . ' AS customer_email', api_customer_subscriptions_select_sql());
}

// The address is order data: a key without orders:read is told only that
// there is one of its own fields, empty.
function test_api_subscription_address_needs_orders_read()
{
	$row = array('id' => '7', 'product_id' => '44', 'order_id' => '501', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => '4015551600', 'retry_count' => '0', 'card_last4' => '4242', 'created_at' => '1801213200', 'cancelled_at' => '0', 'ended_at' => '0', 'product_name' => 'Box',
		'delivery' => array('source' => 'chosen', 'entry_id' => 31, 'fell_back' => false, 'address' => subscription_address_shop_test_address()));
	$out = api_subscription_present($row, true)['delivery_address'];

	pg_assert_same(array('chosen', 31, false, 'Home'), array($out['source'], $out['address_book_id'], $out['fell_back'], $out['name']));
	pg_assert_same('Rue Neuve 4', $out['address']['line_1']);
	pg_assert_same('0400', $out['recipient']['phone']);
	pg_assert_same(array_keys(api_subscription_address_schema()), array_keys($out));

	pg_assert_same(null, api_subscription_present($row, false)['delivery_address'], 'customers:read alone');
	unset($row['delivery']);
	pg_assert_same(null, api_subscription_present($row, true)['delivery_address'], 'nothing is sent');
	pg_assert_same('SubscriptionAddress?', api_subscription_schema()['delivery_address']);

	// Every reader of the presenter attaches it.
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/subscriptions.php');

	foreach (array('api_customers_subscriptions', 'api_customer_subscription_move', 'api_subscriptions_list', 'api_subscriptions_get') as $name) {
		pg_assert_contains('pg_subscription_rows_addresses(', subscription_address_shop_test_source($name), $name);
	}

	pg_assert_contains('pg_subscription_rows_addresses(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php'), 'the assistant');
}

function test_api_subscription_address_routes()
{
	$read = subscription_address_shop_test_route('customers.subscriptions.addresses');
	pg_assert_same(array('GET', 'customers:addresses'), array($read['method'], $read['scope']));
	pg_assert_contains('Subscriptions screen of the panel', $read['description'], 'where a person without the permission finds the numbers');
	pg_assert_contains('api_customer_subscription_row_or_fail(', subscription_address_shop_test_source('api_customers_subscriptions_addresses'), 'the customers row rule');

	$move = subscription_address_shop_test_route('customers.subscriptions.address');
	pg_assert_same(array('POST', 'customers:write', true), array($move['method'], $move['scope'], !empty($move['dry_run'])));
	$source = subscription_address_shop_test_source('api_customers_subscriptions_address');
	$places = array();

	foreach (array('api_customer_subscription_to_change_or_fail(', 'pg_subscription_address_check(', 'pg_subscription_address_preview(', 'api_dry_run_stop(', 'pg_subscription_address_set(', 'pg_subscription_address_set_change(') as $step) {
		$places[] = strpos($source, $step);
	}

	$sorted = $places;
	sort($sorted);
	pg_assert_false(in_array(false, $places, true));
	pg_assert_same($sorted, $places, 'the row rule, every check, the amount, the rehearsal stop, the write, what was told');
	pg_assert_contains('api_customer_subscription_row_or_fail(', subscription_address_shop_test_source('api_customer_subscription_to_change_or_fail'));
	pg_assert_contains('api_customer_reachable_or_fail(', subscription_address_shop_test_source('api_customer_subscription_row_or_fail'));
}

function test_api_subscription_address_change_fields()
{
	$row = array('id' => '7', 'amount' => '11900', 'currency' => 'EUR');
	$out = api_subscription_address_change_present($row, 31, true, array('amount' => 12000, 'date' => '2027-03-31', 'stays' => false));
	pg_assert_same(array('id' => 7, 'address_book_id' => 31, 'changed' => true, 'amount' => 11900, 'currency' => 'EUR', 'new_amount' => 12000, 'new_amount_date' => '2027-03-31', 'amount_stays' => false), $out);
	pg_assert_same(array_keys(api_subscription_address_change_schema()), array_keys($out));

	$out = api_subscription_address_change_present($row, 0, true, array('amount' => 11900, 'date' => '2027-03-31', 'stays' => true));
	pg_assert_same(array(0, null, null, true), array($out['address_book_id'], $out['new_amount'], $out['new_amount_date'], $out['amount_stays']), 'a told rise taken back');
	pg_assert_same(array(12000, null), array_slice(array_values(api_subscription_address_change_present($row, 31, true, array('amount' => 12000, 'date' => '', 'stays' => false))), 5, 2), 'paused: no date yet');
	pg_assert_same(array(null, null, false), array_slice(array_values(api_subscription_address_change_present($row, 31, false, null)), 5), 'nothing changes');
}

// Only what the picker of the screen shows to choose by.
function test_api_subscription_address_choice_fields()
{
	$out = api_subscription_address_choice_present(array('id' => '31', 'user' => '17', 'company' => 'Kaya Ltd') + subscription_address_shop_test_address(array('phone_number' => '0400 555')));

	pg_assert_same(array('address_book_id' => 31, 'label' => 'Home', 'name' => 'Ada Kaya · Kaya Ltd', 'line_1' => 'Rue Neuve 4', 'line_2' => '', 'city' => 'Lyon', 'state' => '', 'zip' => '69001', 'country' => 'FR'), $out);
	pg_assert_same(array_keys(api_subscription_address_choice_schema()), array_keys($out));
}

// Reading a customer's address book is a permission no key holds until its
// owner ticks it.
function test_api_customer_addresses_has_a_permission_of_its_own()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');

	$groups = api_scope_groups();
	pg_assert_same(array('', 'customers:addresses'), array($groups['customers_addresses']['read'], $groups['customers_addresses']['write']));
	$keys = array_keys($groups);
	pg_assert_same(array_search('customers', $keys, true) + 1, array_search('customers_addresses', $keys, true), 'beside Customers');

	foreach (array('customers:read', 'customers:write', 'orders:write') as $scope) {
		pg_assert_false(in_array('customers:addresses', api_scopes_expand(array($scope)), true), $scope . ' does not bring it');
	}

	pg_assert_false(in_array('customers:addresses', api_assistant_scopes($groups, api_assistant_scopes_left_out()), true), 'an assistant\'s key is made without it');
	pg_assert_false(in_array('customers:addresses', api_plugin_scopes($groups), true), 'the plugin too');
	pg_assert_same('ecommerce', api_scope_module_off('customers:addresses', false, true), 'the shop is off');
	pg_assert_same('', api_scope_module_off('customers:read', false, true));

	$owner = function ($store, $contacts) {
		return api_owner_scopes(array('id' => 7, 'role' => 3, 'manage_ecommerce' => $store, 'manage_contacts' => $contacts, 'manage_forms' => '', 'manage_emails' => '', 'manage_calendars' => '', 'manage_visitors' => ''));
	};
	$shop_on = defined('ECOMMERCE') && (ECOMMERCE === true);
	pg_assert_same($shop_on, in_array('customers:addresses', $owner('yes', 'yes'), true), 'handed on with both rights');
	pg_assert_false(in_array('customers:addresses', $owner('', 'yes'), true), 'not with the contacts right alone');
	pg_assert_false(in_array('customers:addresses', $owner('yes', ''), true), 'nor with the store\'s alone');

	// A key with the scopes of the move and of orders: no tool, and the
	// refusal names the permission it lacks.
	$held = array('customers:read', 'customers:write', 'orders:read');
	$ids = array_column(pg_mcp_routes_for(api_schema(), $held), 'id');
	pg_assert_true(in_array('customers.subscriptions.address', $ids, true), 'the move is a tool');
	pg_assert_false(in_array('customers.subscriptions.addresses', $ids, true), 'the list is not');
	pg_assert_true(in_array('customers.subscriptions.addresses', array_column(pg_mcp_routes_for(api_schema(), array('customers:addresses')), 'id'), true));

	$facts = array('kind' => 'server', 'groups' => $groups, 'off' => array(), 'ceiling' => array(), 'owner' => array_merge($held, array('customers:addresses')), 'screen' => 'Application Access');
	$missing = api_missing_map(api_schema(), $held, $facts)['customers.subscriptions.addresses'];
	pg_assert_same('customers:addresses', $missing['permission']);
	pg_assert_contains('Customer address books', $missing['label']);
	pg_assert_contains("=== 'customers:addresses'", subscription_address_shop_test_source('api_fail_scope'), 'the refusal adds the screen');
}

// One refusal in the same words for every entry that cannot be chosen, so
// trying numbers tells nothing; a subscription nothing is sent for is refused
// before the entry is spoken of.
function test_api_subscription_address_refuses_every_entry_alike()
{
	$answers = array();

	foreach (array('entry', 'incomplete', 'not_delivered') as $code) {
		api_send_capture(true);

		try {
			api_subscription_address_refuse($code);
		} catch (ApiAnswerCaptured $answer) {
			unset($answer->body['error']['request_id']);
			$answers[] = array($answer->status, $answer->body);
		} finally {
			api_send_capture(false);
		}
	}

	pg_assert_same(3, count($answers));
	pg_assert_same(422, $answers[0][0]);
	pg_assert_same($answers[0], $answers[1], 'an incomplete one');
	pg_assert_same($answers[0], $answers[2], 'one it is not delivered to');
	pg_assert_contains('Subscriptions', $answers[0][1]['error']['message'], 'where the numbers are');

	$source = subscription_address_shop_test_source('api_customers_subscriptions_address');
	pg_assert_true(strpos($source, "\$code = 'pickup'") < strpos($source, 'api_subscription_address_refuse($code)'));
}
