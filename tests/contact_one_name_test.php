<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one name of a contact on the panel, pg_contact_heading_name()
 * (includes/fn/contacts.php): the full name, else the company, else the
 * e-mail address; and that the screens, searches and notices that name a
 * contact ask it instead of putting the name together themselves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');

// The contacts every copy is asked about.
function contact_one_name_test_contacts()
{
	$empty = array('id' => 12, 'first_name' => null, 'last_name' => '', 'company' => null, 'email_address' => '');

	return array(
		'company' => array('company' => ' Kodpen ', 'email_address' => 'a@example.com') + $empty,
		'email'   => array('email_address' => 'a@example.com') + $empty,
		'phone'   => array('mobile_phone' => '05320000000') + $empty,
		'nothing' => $empty,
		'markup'  => array('first_name' => ' Ada <b> ', 'last_name' => ' Lovelace ', 'company' => 'X') + $empty,
	);
}

function contact_one_name_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The name itself, unescaped, each half without the spaces around it.
function test_contact_one_name_rule()
{
	pg_assert_same(
		array('company' => 'Kodpen', 'email' => 'a@example.com', 'phone' => '', 'nothing' => '', 'markup' => 'Ada <b> Lovelace'),
		array_map('pg_contact_heading_name', contact_one_name_test_contacts()));
}

// The order screen's link: the same name, else the number, escaped.
function test_contact_one_name_order_view()
{
	$names = array_map(function ($contact) {
		return pg_order_view_contact_text($contact['id'], $contact['first_name'], $contact['last_name'], $contact['company'], $contact['email_address']);
	}, contact_one_name_test_contacts());

	pg_assert_same(array('company' => 'Kodpen', 'email' => 'a@example.com', 'phone' => '#12', 'nothing' => '#12', 'markup' => 'Ada &lt;b&gt; Lovelace'), $names);
}

// The Workspace's tag: the same name as its label, and the phone number of a
// contact known by nothing else, as the contact list's card on a phone.
function test_contact_one_name_workspace_tag()
{
	foreach (contact_one_name_test_contacts() as $kind => $contact) {
		pg_assert_same(($kind === 'phone') ? '05320000000' : pg_contact_heading_name($contact), ws_contact_ref_text($contact)['label'], $kind);
	}
}

// Every place that names a contact for the panel asks the one function.
function test_contact_one_name_callers()
{
	$callers = array(
		'includes/erp/accounts.php'                 => 1,
		'includes/workspace/refs.php'               => 2,
		'includes/workspace/schedule.php'           => 1,
		'includes/workspace/api_day.php'            => 1,
		'includes/workspace/flow_counts.php'        => 1,
		'includes/workspace/flow_runs.php'          => 1,
		'includes/workspace/flow_no_order.php'      => 1,
		'includes/explorer/handle_shared.php'       => 1,
		'includes/explorer/handle_file_usage.php'   => 1,
		'includes/fn/user_list.php'                 => 1,
		'includes/fn/order_view.php'                => 1,
		'includes/fn/cart_quotes.php'               => 1,
		'includes/fn/local_order.php'               => 1,
		'includes/fn/referral_report.php'           => 1,
		'includes/fn/lead_tell.php'                 => 1,
		'includes/api/resources/cart_quotes.php'    => 1,
		'includes/import/write_contact.php'         => 1,
		'includes/dashboard/widgets/widget_7.php'   => 1,
		'includes/panel/search.php'                 => 1,
		'includes/local_sale.php'                   => 1,
		'add_order.php'                             => 1,
		'add_cart_quote.php'                        => 1,
		'view_cart_quotes.php'                      => 1,
		'view_orders_for_contact.php'               => 1,
		'edit_contact.php'                          => 1,
		'privacy_export.php'                        => 1,
		'privacy_erase.php'                         => 1,
	);

	foreach ($callers as $file => $least) {
		pg_assert_true(preg_match_all('/^(?!\s*(?:\*|\/\/)).*pg_contact_heading_name\(/m', contact_one_name_test_source($file)) >= $least, $file . ' asks pg_contact_heading_name()');
	}

	foreach (array('ws_event_contact_label', 'ws_flow_contact_name', 'pg_explorer_contact_name') as $copy) {
		pg_assert_false(function_exists($copy), $copy . '() is gone');
	}
}

// A reader with the store's right only is not told an address the screen did
// not show before: these rows are read without it.
function test_contact_one_name_no_address_for_the_store()
{
	pg_assert_contains('"SELECT first_name, last_name, company, business_country FROM contacts WHERE id = ', contact_one_name_test_source('view_cart_quotes.php'), 'the cart quote list\'s heading');
	pg_assert_same(0, substr_count(contact_one_name_test_source('includes/api/resources/cart_quotes.php'), 'email_address'), 'the API\'s cart quote');
}
