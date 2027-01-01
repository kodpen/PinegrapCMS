<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's customers in includes/api/resources/customers.php:
 * which contacts an owner reaches - every one from the manager role up, below
 * that the ones filed in the contact groups given to it, as on the contact
 * screens - the group a new customer is filed in, and that every customers
 * route and the contact group member write go through the rule.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/leads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/contact_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// An owner as api_load_owner() builds it.
function api_customers_test_owner($role, $id = 9)
{
	return array(
		'id' => $id, 'username' => 'editor', 'role' => $role,
		'manage_ecommerce' => false, 'manage_contacts' => true, 'manage_forms' => false,
	);
}

// The lines of a function, to read which rule it applies.
function api_customers_test_function_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// The contact screens open every contact from the manager role up, so those
// queries carry no condition.
function test_api_customers_manager_role_up_reaches_every_contact()
{
	foreach (array(0, 1, 2) as $role) {
		pg_assert_same('', api_customer_owner_filter(api_customers_test_owner($role)), 'role ' . $role);
	}
}

// Below that a contact has to be filed in a group given to the account.
function test_api_customers_user_role_reaches_the_contacts_of_its_groups()
{
	pg_assert_same(
		"contacts.id IN (SELECT contacts_contact_groups_xref.contact_id FROM contacts_contact_groups_xref"
		. " INNER JOIN users_contact_groups_xref ON users_contact_groups_xref.contact_group_id = contacts_contact_groups_xref.contact_group_id"
		. " WHERE users_contact_groups_xref.user_id = '119')",
		api_customer_owner_filter(api_customers_test_owner(3, '119')),
		'the account\'s own groups'
	);

	pg_assert_contains("user_id = '0'", api_customer_owner_filter(api_customers_test_owner(3, 'x')), 'an id that is not a number reaches nobody\'s groups');
}

// From the manager role up the group sent is taken, and none is none.
function test_api_customers_create_group_from_the_manager_role_up()
{
	pg_assert_same(0, api_customer_create_group(2, array(), 0), 'none sent');
	pg_assert_same(14, api_customer_create_group(1, array(), '14'), 'the one sent');
	pg_assert_same(0, api_customer_create_group(0, array(), -5), 'nothing that is a group id');
}

// Below that the customer is always filed in one of the account's groups.
function test_api_customers_create_group_for_the_user_role()
{
	pg_assert_same(8, api_customer_create_group(3, array('8', '11'), 8), 'one of its groups');
	pg_assert_same('not_found', api_customer_create_group(3, array('8', '11'), 1), 'a group given to others');
	pg_assert_same(8, api_customer_create_group(3, array('8'), 0), 'none sent, its only group');
	pg_assert_same(8, api_customer_create_group(3, array('8', '8', 0), null), 'a repeated id is one group');
	pg_assert_same('choose', api_customer_create_group(3, array('8', '11'), 0), 'none sent, several groups');
	pg_assert_same('no_group', api_customer_create_group(3, array(), 0), 'no group at all');
	pg_assert_same('not_found', api_customer_create_group(3, array(), 4), 'a group sent with no group of its own');
}

// Every customers route answers only for the contacts its owner may open, and
// the create files what it makes where the owner reaches it.
function test_api_customers_every_route_applies_the_group_rule()
{
	$found = 0;

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'customers.') !== 0) {
			continue;
		}

		$found++;

		pg_assert_true(function_exists($route['handler']), $route['id'] . ': ' . $route['handler'] . '() exists');

		if (!function_exists($route['handler'])) {
			continue;
		}

		$source = api_customers_test_function_source($route['handler']);

		pg_assert_true(
			(strpos($source, 'api_customer_owner_filter(') !== false)
				|| (strpos($source, 'api_customer_reachable_or_fail(') !== false)
				|| (strpos($source, 'api_customer_create_group_or_fail(') !== false)
				|| (strpos($source, 'api_customer_subscription_row_or_fail(') !== false)
				|| (strpos($source, 'api_customer_subscription_to_change_or_fail(') !== false)
				|| (strpos($source, 'api_customer_subscription_move_check(') !== false),
			$route['id'] . ': ' . $route['handler'] . '() applies the group rule'
		);
	}

	pg_assert_same(25, $found, 'list, get, hot, journey, score, wishlist, consents, subscriptions, their five moves, their addresses and the address move, their choices and the change, credit with its issue and void, allow mail, create, update and both deletes');

	pg_assert_contains('api_customer_owner_filter(', api_customers_test_function_source('api_customer_reachable_or_fail'), 'the record loader');
	pg_assert_contains('api_customer_create_group(', api_customers_test_function_source('api_customer_create_group_or_fail'), 'the create\'s group');
	pg_assert_contains('api_customer_subscription_to_change_or_fail(', api_customers_test_function_source('api_customer_subscription_move_check'), 'the subscription moves');
	pg_assert_contains('api_customer_subscription_row_or_fail(', api_customers_test_function_source('api_customer_subscription_to_change_or_fail'), 'the subscription a change names');
	pg_assert_contains('api_customer_reachable_or_fail(', api_customers_test_function_source('api_customer_subscription_row_or_fail'), 'the subscription a move names');
}

// Putting a contact in a group reaches only contacts the owner already reaches,
// or a member write would bring any contact into its groups and so into reach.
function test_api_customers_member_write_cannot_pull_a_contact_into_reach()
{
	pg_assert_contains('pg_contact_owner_sql(', api_customers_test_function_source('pg_contact_group_members_check'), 'the member write');
}

// The suppressed badge as a Customer field: the screens' condition on the
// contact's address, and false on a site before the mail_bounces table.
function test_api_customers_email_suppressed_field()
{
	pg_assert_same('0', api_customer_suppressed_sql(false), 'before the table');
	pg_assert_same(pg_mail_bounce_suppressed_sql('contacts.email_address'), api_customer_suppressed_sql(true), 'the badge\'s condition');
	pg_assert_contains('AS email_suppressed', api_customer_select(), 'every Customer read selects it');

	$row = array(
		'id' => '4', 'member_id' => null, 'first_name' => null, 'last_name' => null, 'email_address' => 'a@example.com',
		'company' => null, 'mobile_phone' => null, 'business_phone' => null, 'home_phone' => null,
		'business_address_1' => null, 'business_city' => null, 'business_state' => null, 'business_zip_code' => null,
		'business_country' => null, 'lead_source' => null,
	);

	pg_assert_same(true, api_customer_present($row + array('email_suppressed' => '1'))['email_suppressed'], 'suppressed');
	pg_assert_same(false, api_customer_present($row + array('email_suppressed' => '0'))['email_suppressed'], 'not suppressed');
	pg_assert_same('boolean', api_customer_schema()['email_suppressed'], 'declared');
}

// What a create or an update stored is read back: opt_in, and whether it is
// off only because nobody was asked.
function test_api_customers_opt_in_fields()
{
	$row = array(
		'id' => '4', 'member_id' => null, 'first_name' => null, 'last_name' => null, 'email_address' => 'a@example.com',
		'company' => null, 'mobile_phone' => null, 'business_phone' => null, 'home_phone' => null,
		'business_address_1' => null, 'business_city' => null, 'business_state' => null, 'business_zip_code' => null,
		'business_country' => null, 'lead_source' => null,
	);

	foreach (array(array('1', '0', true, false), array('0', '0', false, false), array('0', '1', false, true)) as $case) {
		$seen = api_customer_present($row + array('opt_in' => $case[0], 'opt_in_unasked' => $case[1]));

		pg_assert_same($case[2], $seen['opt_in']);
		pg_assert_same($case[3], $seen['opt_in_unasked']);
	}

	pg_assert_same('boolean', api_customer_schema()['opt_in'], 'declared');
	pg_assert_same('boolean', api_customer_schema()['opt_in_unasked'], 'declared');
	pg_assert_contains('contacts.opt_in, contacts.opt_in_unasked,', api_customer_opt_in_select_sql(true));
	pg_assert_contains('contacts.opt_in, 0 AS opt_in_unasked,', api_customer_opt_in_select_sql(false), 'before the upgrade');

	foreach (api_schema() as $route) {
		if ($route['id'] === 'customers.create') {
			$text = array_column($route['params'], 'description', 'name')['opt_in'];
			pg_assert_contains('Left out, the customer is not subscribed', $text);
			pg_assert_contains('true only for a person who agreed', $text);
		}
	}
}

// Allow again lifts only a standing block, through the contact card's call,
// with every check above the rehearsal's stop.
function test_api_customers_allow_mail()
{
	pg_assert_same('', api_customer_allow_mail_refusal(array('email_address' => 'a@example.com', 'email_suppressed' => '1')), 'a suppressed address');
	pg_assert_same('email_not_suppressed', api_customer_allow_mail_refusal(array('email_address' => 'a@example.com', 'email_suppressed' => '0')), 'nothing to lift');
	pg_assert_same('email_not_suppressed', api_customer_allow_mail_refusal(array('email_address' => ' ', 'email_suppressed' => '1')), 'no address');

	$source = api_customers_test_function_source('api_customers_allow_mail');
	$stop = strpos($source, 'api_dry_run_stop(');

	pg_assert_true($stop !== false, 'rehearsable');
	pg_assert_true($stop > strpos($source, 'api_customer_allow_mail_refusal('), 'the refusal runs before the stop');
	pg_assert_true($stop < strpos($source, 'pg_mail_bounce_allow_contact('), 'the screen\'s call after it');

	$found = false;

	foreach (api_schema() as $route) {
		if ($route['id'] === 'customers.allow_mail') {
			$found = true;
			pg_assert_same(array('POST', '/customers/{id}/allow-mail', 'customers:write', true), array($route['method'], $route['path'], $route['scope'], $route['dry_run']), 'the route');
		}
	}

	pg_assert_true($found, 'declared');
}


function test_api_customers_create_answers_the_group_it_filed_in()
{
	$row = array('id' => '7', 'member_id' => '', 'first_name' => 'Ada', 'last_name' => '', 'email_address' => '', 'company' => '',
		'mobile_phone' => '', 'business_phone' => '', 'home_phone' => '',
		'business_address_1' => '', 'business_city' => '', 'business_state' => '', 'business_zip_code' => '', 'business_country' => '', 'lead_source' => '');

	$customer = api_customer_present($row);

	pg_assert_same(4, api_customer_created_present($customer, array('id' => '4', 'name' => 'Buyers', 'email_subscription' => '0'))['contact_group_id'], 'the group sent, or the only one of the owner');
	pg_assert_same(array('contact_group_id' => null), array_diff_key(api_customer_created_present($customer, null), $customer), 'filed nowhere');
	pg_assert_same(array_keys(api_customer_created_schema()), array_keys(api_customer_created_present($customer, null)), 'declared as answered');
	pg_assert_same(false, array_key_exists('contact_group_id', api_customer_schema()), 'a customer may be in several groups: no read names one');

	foreach (api_schema() as $route) {

		if ($route['id'] === 'customers.create') {

			pg_assert_same('CustomerCreated', $route['returns']);

		}

		if (!in_array($route['id'], array('customers.create', 'customers.update'), true)) {

			continue;

		}

		foreach ($route['params'] as $param) {

			if ($param['name'] === 'description') {

				pg_assert_contains('No answer of the API gives it back', $param['description'], $route['id'] . ': the note is written only');

			}

		}

	}

	pg_assert_same(false, array_key_exists('description', api_customer_created_schema()), 'the note may be private to the staff');
}
