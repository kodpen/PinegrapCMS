<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact delete refusal (includes/fn/contacts.php): a contact
 * a user account holds, one an ERP account is linked to, or one whose
 * finished order waits for its invoice, is not deleted, on Edit Contact, the
 * contacts list, Modify Contacts, the external API and a personal data
 * erasure alike.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_contacts.php');

function test_contact_delete_refusal_list()
{
	$users = array(array('contact_id' => '5', 'username' => 'admin'));
	$erp = array(array('contact_id' => '8', 'title' => 'ACME Ltd'), array('contact_id' => '5', 'title' => 'Admin Ledger'));

	$refusals = pg_contact_delete_refusal_list(array(5, 6, 8), $users, $erp);

	pg_assert_same(array(5, 8), array_keys($refusals), 'the held contacts, not the free one');
	pg_assert_same('account', $refusals[5]['reason'], 'a user account wins over an ERP link');
	pg_assert_same('admin', $refusals[5]['holder']);
	pg_assert_same('erp', $refusals[8]['reason']);
	pg_assert_same('ACME Ltd', $refusals[8]['holder']);
	pg_assert_same(array(), pg_contact_delete_refusal_list(array(6), $users, $erp), 'nothing holds it');
	pg_assert_same(array(), pg_contact_delete_refusal_list(array(), $users, $erp), 'no ids');
}

function test_contact_delete_paths_ask_the_refusal()
{
	foreach (array('edit_contact.php', 'edit_contacts.php', 'view_contacts.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$ask = strpos($source, 'pg_contact_delete_refusals(');

		pg_assert_true($ask !== false, $file . ': asks');
		pg_assert_true(preg_match('/DELETE FROM contacts\s+WHERE/', $source, $m, PREG_OFFSET_CAPTURE) === 1, $file . ': deletes');
		pg_assert_true($ask < $m[0][1], $file . ': before the delete');
	}

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
	pg_assert_contains('pg_contact_delete_refusals(array($id))', $api, 'the API asks the same rule');
	pg_assert_contains("'customer_has_account'", $api);
	pg_assert_contains("'customer_has_erp_account'", $api);
}

function test_contact_delete_refusal_list_waiting_orders()
{
	$users = array(array('contact_id' => '5', 'username' => 'admin'));
	$erp = array(array('contact_id' => '8', 'title' => 'ACME Ltd'));
	$orders = array(5 => array('orders' => array('1040'), 'count' => 1), 7 => array('orders' => array('1041', '1042', '1043'), 'count' => 9), 8 => array('orders' => array('1050'), 'count' => 1));

	$refusals = pg_contact_delete_refusal_list(array(5, 6, 7, 8), $users, $erp, $orders);

	pg_assert_same(array(5, 7, 8), array_keys($refusals), 'the free contact is not in it');
	pg_assert_same('account', $refusals[5]['reason'], 'a holder is named before an order');
	pg_assert_same('erp', $refusals[8]['reason']);
	pg_assert_same(array('reason' => 'order', 'holder' => '', 'orders' => array('1041', '1042', '1043'), 'count' => 9), $refusals[7]);
}

// The first few by number, the rest counted.
function test_contact_delete_waiting_order_names()
{
	pg_assert_same('#1042', pg_contact_orders_named_text(array(array('orders' => array('1042'), 'count' => 1))));
	pg_assert_same('#1041, #1042, #1043 and 6 more', pg_contact_orders_named_text(array(array('orders' => array('1041', '1042', '1043'), 'count' => 9))));
	pg_assert_same('#1, #2, #3 and 2 more', pg_contact_orders_named_text(array(array('orders' => array('1', '2'), 'count' => 2), array('orders' => array('3', '4', '5'), 'count' => 3))), 'of several contacts');
}

// Who may see orders reads which one and what frees it; nobody else reads
// its number, which is what a caller gets that says nothing of the right.
function test_contact_delete_waiting_order_sentence()
{
	$one = array('reason' => 'order', 'holder' => '', 'orders' => array('1042'), 'count' => 1);
	$many = array('reason' => 'order', 'holder' => '', 'orders' => array('1042', '1043', '1044'), 'count' => 5);

	$text = pg_contact_delete_refusal_text($one, true);
	pg_assert_contains('#1042', $text);
	pg_assert_contains('invoiced outside Pinegrap', $text, 'what frees it');
	pg_assert_contains('cancel', $text);
	pg_assert_contains('#1042, #1043, #1044 and 2 more', pg_contact_delete_refusal_text($many, true));

	foreach (array($one, $many) as $refusal) {
		pg_assert_false(strpos(pg_contact_delete_refusal_text($refusal), '104') !== false, 'no number without the right');
		pg_assert_contains('invoice', pg_contact_delete_refusal_text($refusal), 'but the reason');
	}

	pg_assert_true(pg_contact_orders_may_name(array('role' => 2, 'manage_ecommerce' => false)), 'a manager');
	pg_assert_true(pg_contact_orders_may_name(array('role' => 3, 'manage_ecommerce' => true)), 'a user with the right');
	pg_assert_false(pg_contact_orders_may_name(array('role' => 3, 'manage_ecommerce' => false)), 'a user without it');
}

function test_contact_delete_refused_notice_waiting_orders()
{
	$account = array('reason' => 'account', 'holder' => 'jane');
	$order = array('reason' => 'order', 'holder' => '', 'orders' => array('1042'), 'count' => 1);

	$notice = pg_contact_delete_refused_notice(array(3 => $account, 4 => $order, 5 => array('orders' => array('1050')) + $order), true);
	pg_assert_contains('1 contact(s) were not deleted because a user account or an ERP account holds them: jane.', $notice);
	pg_assert_contains('2 contact(s) were not deleted because a finished order of theirs has no invoice yet: #1042, #1050.', $notice);

	pg_assert_false(strpos(pg_contact_delete_refused_notice(array(4 => $order)), '1042') !== false, 'no number without the right');
	pg_assert_false(strpos(pg_contact_delete_refused_notice(array(4 => $order), true), 'user account') !== false, 'nothing of a holder nobody has');
	pg_assert_same('', pg_contact_delete_refused_notice(array(), true));
}

// The list's own rule, one grouped query for all the contacts, nothing while
// accounting is off.
function test_contact_orders_to_invoice_reads_the_lists_rule()
{
	$source = pg_test_function_source('pg_contact_orders_to_invoice');

	pg_assert_contains("erp_order_to_invoice_sql('waiting')", $source, 'the rule of Orders without an Invoice');
	pg_assert_same(1, substr_count($source, 'db_items('), 'one query');
	pg_assert_contains('GROUP BY', $source);
	pg_assert_true(strpos($source, 'ERP_ENABLED') < strpos($source, 'bootstrap.php'), 'asked before the module is loaded');

	if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
		pg_assert_same(array(), pg_contact_orders_to_invoice(array(5)), 'accounting is off');
	}
}

// Hundreds of ticked contacts are asked about at once.
function test_modify_contacts_asks_once_for_all()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contacts.php');
	$delete = substr($source, strpos($source, "case 'delete':"), 3500);

	pg_assert_same(1, substr_count($delete, 'pg_contact_delete_refusals('));
	pg_assert_contains('pg_contact_delete_refusals($deletable_ids)', $delete, 'the whole selection');
}

// A merge moves the orders to the contact that stays: nothing to refuse.
function test_contact_merge_moves_the_orders()
{
	pg_assert_same('move', pg_contact_holders()['orders']['merge']);
}

function test_contact_delete_api_waiting_order()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');

	pg_assert_contains("'customer_has_order_to_invoice'", $api);
	pg_assert_contains("api_has_scope(api_current_scopes(), 'orders:read')", $api, 'the order is named to an application that reads orders');
	pg_assert_contains('customer_has_order_to_invoice', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/schema.php'), 'documented');
}

// The erasure stops before anything is written or mailed; one that has begun
// is finished.
function test_privacy_erase_waits_for_the_invoice()
{
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_contains("(\$work->id === '') ? pg_contact_orders_to_invoice(\$scope['contact_ids'], pg_privacy_scope_held_except('orders', \$scope, 'orders.')) : array()", $erase);
	pg_assert_true(strpos($erase, "'link';") < strpos($erase, "'invoice';"), 'after the live link');
	pg_assert_true(strpos($erase, "'invoice';") < strpos($erase, 'pg_privacy_erase_run($scope, false)'), 'before the dry run, so before the apply');

	$send = pg_test_function_source('pg_privacy_request_send');
	pg_assert_true(strpos($send, "return 'invoice';") !== false, 'Send answers its own code');
	pg_assert_true(strpos($send, "return 'invoice';") < strpos($send, 'email('), 'before the e-mail');

	$text = pg_privacy_erase_invoice_text(array(5 => array('orders' => array('1042'), 'count' => 1)));
	pg_assert_contains('#1042', $text);

	pg_assert_contains("'invoice'    => lang(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/privacy_centre_requests.php'));
	pg_assert_contains('pg_privacy_erase_invoice_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/privacy_erase.php'));
	pg_assert_contains("array('request', 'link', 'invoice')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php'), 'no Erase and send while held');
}

function test_privacy_retention_waits_for_the_invoice()
{
	$facts = pg_test_function_source('pg_privacy_rule_facts');

	pg_assert_same('invoice', pg_privacy_rule_skip_reason(array('invoice' => 1, 'active' => 1)));
	pg_assert_true(pg_privacy_rules_labels()['skips']['invoice'] !== '', 'its label');
	pg_assert_true(strpos($facts, "\$facts['invoice']") > strpos($facts, 'if ($active !== null) {'), 'the rule that deletes contacts alone');
}

function test_submitted_form_contact_waiting_order_is_an_order()
{
	pg_assert_same('account', pg_submitted_form_contact_refusal_reason('account'));
	pg_assert_same('erp', pg_submitted_form_contact_refusal_reason('erp'));
	pg_assert_same('order', pg_submitted_form_contact_refusal_reason('order'));
}
