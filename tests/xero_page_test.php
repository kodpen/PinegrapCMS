<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of includes/fn/xero_page.php: whether a posted
 * form of "Connection details" was drawn for the organisation kept now.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/xero_page.php');

function test_xero_page_form_tenant()
{
	$state = xero_state_parse(array('tenant_id' => '70784a63-d24b-46a9-a4db-0e70a274b056', 'tenant_name' => 'Demo Company (NZ)'));

	pg_assert_true(pg_xero_page_form_tenant_matches(array('xero_tenant_form' => '70784a63-d24b-46a9-a4db-0e70a274b056'), $state), 'drawn for the organisation kept');
	pg_assert_true(pg_xero_page_form_tenant_matches(array('xero_tenant_form' => '70784A63-D24B-46A9-A4DB-0E70A274B056'), $state), 'case of the id ignored');
	pg_assert_false(pg_xero_page_form_tenant_matches(array('xero_tenant_form' => 'a3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e11'), $state), 'drawn for another organisation');
	pg_assert_false(pg_xero_page_form_tenant_matches(array(), $state), 'a form that names no organisation');
	pg_assert_false(pg_xero_page_form_tenant_matches(array('xero_tenant_form' => array('70784a63-d24b-46a9-a4db-0e70a274b056')), $state), 'not a string');
	pg_assert_false(pg_xero_page_form_tenant_matches(array('xero_tenant_form' => ''), xero_state_parse(null)), 'no organisation kept');
}

function test_xero_page_books_elsewhere()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/quickbooks.php');

	$none = xero_state_parse(array('tenants' => array('70784a63-d24b-46a9-a4db-0e70a274b056' => 'Demo Company (NZ)', 'a3a3b7d4-5d0f-4a8c-8d62-1c0a3f0b2e11' => 'Second')));
	$chosen = xero_state_parse(array('tenant_id' => '70784a63-d24b-46a9-a4db-0e70a274b056', 'tenant_name' => 'Demo Company (NZ)'));
	$books = quickbooks_state_parse(array('realm_id' => '9130354875', 'company_name' => 'Sandbox Company'));

	pg_assert_true(pg_xero_page_books_elsewhere($none, $books), 'QuickBooks keeps the books while no organisation is chosen');
	pg_assert_false(pg_xero_page_books_elsewhere($none, quickbooks_state_parse(null)), 'no QuickBooks company');
	pg_assert_false(pg_xero_page_books_elsewhere($none, null), 'QuickBooks not stored');
	pg_assert_false(pg_xero_page_books_elsewhere($chosen, $books), 'Xero already keeps the books');
}
