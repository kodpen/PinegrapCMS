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

// An invoice that repeats for an erased customer stops: it would go on
// billing "Deleted customer" every month, from a copy of the lines and the
// note that may name the person.
function test_home_care_erasure_stops_the_repeating_invoice()
{
	$entry = pg_privacy_erase_tables()['erp_invoice_recurrences'] ?? array();

	pg_assert_same(array('account_id' => 'account_ids'), $entry['find'] ?? null, 'found by the person\'s own current account');
	pg_assert_same('anonymise', $entry['action'] ?? '', 'the row stays with the invoices it wrote');
	pg_assert_same(array('status' => 'stopped', 'form_data' => '', 'last_error' => ''), $entry['fields'] ?? null);
	pg_assert_contains("status = 'active'", pg_test_function_source('_pg_privacy_erase_apply_erp_invoice_recurrences'), 'one stopped before keeps its day');
	pg_assert_true(in_array('erp_invoice_recurrences', pg_privacy_rules_never_entries(), true), 'no nightly rule stops a repeat');
}

// The copy a person asks for lists the visits paid them: the erasure counts
// the same rows as "Customer visits".
function test_home_care_export_lists_the_visits()
{
	pg_assert_true(function_exists('pg_privacy_export_visits_sql'), 'the visits have their own statement');

	$sql = pg_privacy_export_visits_sql(array(7, 9));

	pg_assert_contains("'customer_visit' AS record", $sql);
	pg_assert_contains('`contact_id` IN (7, 9)', $sql, 'by the person\'s contacts');
	pg_assert_false(strpos($sql, 'note') !== false, 'the team\'s own note is not read');
	pg_assert_same('', pg_privacy_export_visits_sql(array()), 'nobody, nothing');
	pg_assert_contains('pg_privacy_export_visits_sql($contact_ids, $old)', pg_test_function_source('pg_privacy_export_collect'));
}

// Before "Erase" the office reads what is still ahead: the visits, which lose
// their customer, and the invoice that stops repeating.
function test_home_care_erasure_names_visits_and_repeats_ahead()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');

	$labels = pg_privacy_coming_labels();

	pg_assert_true(isset($labels['visits'], $labels['invoice_repeats']), 'both kinds have a name');

	$visits = pg_privacy_coming_visits(array(array('count' => '58', 'first_at' => '1798381420', 'last_at' => '1803000000', 'first_id' => '7')));

	pg_assert_same(array('visits', 58), array($visits[0]['kind'], $visits[0]['count']), 'two visits a day are one row');
	pg_assert_same('workspace_calendar.php?month=' . date('Y-m', 1798381420) . '&event=7', $visits[0]['url'], 'opens on the first');
	pg_assert_same(array(), pg_privacy_coming_visits(array(array('count' => '0', 'first_at' => null, 'last_at' => null))), 'none ahead, no row');

	$source = pg_test_function_source('pg_privacy_coming');

	pg_assert_contains("kind = 'visit' AND ends_at > '", $source, 'a visit that is over is not to come');
	pg_assert_contains("status = 'active'", $source, 'a stopped repeat is not to come');
}
