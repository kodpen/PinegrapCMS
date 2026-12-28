<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A home care firm's two months: what the privacy engine reads and writes
 * of a client who is visited every day and billed from the accounting.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A customer visited by the team, or billed from the accounting without an
// order, is no passive contact.
function test_home_care_visits_and_invoices_are_activity()
{
	$checks = array();

	foreach (pg_privacy_rule_activity_checks(array('contact_ids' => array(7), 'account_ids' => array(3))) as $check) {
		$checks[$check[0] . '.' . $check[1]] = $check;
	}

	pg_assert_same('`contact_id` IN (7)', $checks['ws_events.ends_at'][2] ?? '', 'a visit of the Work Calendar');
	pg_assert_same('contact_id', $checks['ws_events.ends_at'][3] ?? '', 'read once the calendar names customers');
	pg_assert_same('`account_id` IN (3)', $checks['erp_invoices.created_at'][2] ?? '', 'an invoice typed in the accounting');
	pg_assert_same('`account_id` IN (3)', $checks['erp_quotes.created_at'][2] ?? '', 'a quote');
	pg_assert_contains('pg_schema_has($check[0], $check[3])', pg_test_function_source('_pg_privacy_rule_active'), 'a column not made yet is skipped');
}
