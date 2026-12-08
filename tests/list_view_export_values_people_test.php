<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of All Users, All Contacts (Hot Contacts
 * included) and the customer rhythm list, from made-up records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');

function test_list_view_export_values_users()
{
	$at = list_view_export_rows_time();
	$figures = pg_user_list_export_figures(array('timestamp' => (string) $at, 'last_seen' => (string) ($at + 60)));

	pg_assert_same(array('datetime', $at), $figures['last_modified'], 'the last change');
	pg_assert_same(array('datetime', $at + 60), $figures['last_online'], 'the last time online');

	$figures = pg_user_list_export_figures(array('timestamp' => '0', 'last_seen' => '0'));
	pg_assert_same(null, $figures['last_modified'][1], 'no change known: an empty cell');
	pg_assert_same(false, $figures['last_online'][1], 'never online: "[Never]" stays its word');
}

function test_list_view_export_values_contacts()
{
	$at = list_view_export_rows_time();
	$figures = pg_contact_list_export_figures(array('timestamp' => (string) $at, 'lead_interest' => '72', 'lead_last_visit' => (string) ($at + 60)));

	pg_assert_same(array('number', 72), $figures['score'], 'the interest score, without the Hot pill');
	pg_assert_same(array('datetime', $at), $figures['last_modified'], 'the last change');
	pg_assert_same(array('datetime', $at + 60), $figures['last_visit'], 'the last visit');

	$figures = pg_contact_list_export_figures(array('timestamp' => (string) $at, 'lead_interest' => null));
	pg_assert_same(null, $figures['score'][1], 'not scored: an empty cell, as shown');
	pg_assert_same(null, $figures['last_visit'][1], 'no visit: an empty cell');
}

function test_list_view_export_values_contacts_rows_call_it()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

	pg_assert_same(3, substr_count($source, 'pg_contact_list_export_figures($contact)'), 'the list row, the Hot Contacts row and the function itself');
}

function test_list_view_export_values_customer_rhythm()
{
	$at = list_view_export_rows_time();
	$cells = pg_customer_rhythm_list_row(list_view_export_rows_customer_rhythm_record(), true, $at + 86400)['cells'];

	pg_assert_same(array('type' => 'money', 'value' => 125050), $cells['expected']['export'] ?? null, 'the expected value in minor units');
	pg_assert_same(array('type' => 'number', 'value' => 31), $cells['chance']['export'] ?? null, 'the chance in per cent');
	pg_assert_same(array('type' => 'number', 'value' => 4), $cells['orders']['export'] ?? null, 'the orders');
	pg_assert_same(array('type' => 'date', 'value' => date('Y-m-d', $at)), $cells['last']['export'] ?? null, 'the last order\'s day, without "days ago"');
	pg_assert_same(array('type' => 'number', 'value' => 30), $cells['interval']['export'] ?? null, 'the own interval in days');
	pg_assert_same(array('type' => 'date', 'value' => date('Y-m-d', $at + (30 * 86400))), $cells['next_due']['export'] ?? null, 'the next due day');

	$cells = pg_customer_rhythm_list_row(list_view_export_rows_customer_rhythm_record(array('interval_days' => 0, 'next_due_at' => 0)), true, $at)['cells'];
	pg_assert_false(isset($cells['interval']['export']), 'no interval: the shown dash');
	pg_assert_false(isset($cells['next_due']['export']), 'no due day: the shown dash');
}
