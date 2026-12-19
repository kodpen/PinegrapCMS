<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for QuickBooks Online's answers and names: an answer of 200 that
 * carries a Fault is a refusal, names never carry a colon, tab or line
 * break, and an item whose name is taken (an inactive item) is made again
 * under a second name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');

function test_quickbooks_hunt_fault_in_a_200()
{
	$fault = array('Fault' => array('Error' => array(array('Message' => 'Error processing query', 'code' => '4002')), 'type' => 'ValidationFault'));

	$answer = quickbooks_call_answer(array('ok' => true, 'status' => 200, 'data' => $fault, 'error' => ''));
	pg_assert_false($answer['ok'], 'a 200 with a Fault is refused');
	pg_assert_same(400, $answer['status'], 'it counts as a refusal of the request');
	pg_assert_same('HTTP 400: Error processing query (4002)', $answer['error'], 'QuickBooks\' words');

	$found = array('QueryResponse' => array('Customer' => array(array('Id' => '7'))));
	$answer = quickbooks_call_answer(array('ok' => true, 'status' => 200, 'data' => $found, 'error' => '', 'headers' => array('x' => '1')));
	pg_assert_true($answer['ok'], 'an answer without a Fault');
	pg_assert_same(200, $answer['status'], 'its status');
	pg_assert_same($found, $answer['data'], 'its data');
	pg_assert_same(array('x' => '1'), $answer['headers'], 'its headers');

	$answer = quickbooks_call_answer(array('ok' => false, 'status' => 503, 'data' => null, 'error' => 'down'));
	pg_assert_false($answer['ok'], 'a refusal stays one');
	pg_assert_same(503, $answer['status'], 'with its status');

	pg_assert_false(quickbooks_answer_fault(array('Fault' => array('Error' => array()))), 'an empty Fault says nothing');
	pg_assert_true(quickbooks_answer_fault(array('fault' => array('error' => array(array('code' => '3200'))))), 'lower-case fault');
}

function test_quickbooks_hunt_names_without_colons()
{
	$customer = pg_accounting_sync_quickbooks_customer(array('company' => "Acme: Istanbul\nBranch", 'first_name' => "Ana\t", 'last_name' => 'Lee:Kim', 'email' => ''));

	pg_assert_same('Acme - Istanbul Branch', $customer['DisplayName'], 'a colon and a line break in the display name');
	pg_assert_same('Acme - Istanbul Branch', $customer['CompanyName'], 'and in the company name');
	pg_assert_same('Ana', $customer['GivenName'], 'a tab in the given name');
	pg_assert_same('Lee - Kim', $customer['FamilyName'], 'a colon in the family name');

	pg_assert_same('pg-9', pg_accounting_sync_quickbooks_item_name("Red\tShoes", 9), 'a tab in the SKU');
	pg_assert_same('pg-9', pg_accounting_sync_quickbooks_item_name("Red\nShoes", 9), 'a line break in the SKU');
}

function test_quickbooks_hunt_item_name_again()
{
	pg_assert_same('SKU-1 (pg-9)', pg_accounting_sync_quickbooks_item_name_again('SKU-1', 9), 'a product\'s second name');
	pg_assert_same('pg-charges (pg)', pg_accounting_sync_quickbooks_item_name_again('pg-charges', 0), 'the charges item\'s');

	$long = pg_accounting_sync_quickbooks_item_name_again(str_repeat('a', 100), 12345);
	pg_assert_same(100, mb_strlen($long), 'it fits 100 characters');
	pg_assert_same(' (pg-12345)', mb_substr($long, -11), 'with its suffix kept');
}
