<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a form fee that went back: the record's screen, the Paid field of
 * the form views and the submissions API go by how the fee order ended
 * (pg_form_payment_ended_sql()), not by forms.paid_at alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

// The body of a function in a source file, from its line to the next one.
function form_fee_ended_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, "\nfunction " . $function . '(');

	pg_assert_true($start !== false, $function . ' is in ' . $file);

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function form_fee_ended_test_present($paid_at, $ended)
{
	return api_form_submission_present(array(
		'id' => 5, 'page_id' => 14, 'reference_code' => 'K4M9QZ', 'complete' => 1, 'contact_id' => 0, 'quiz_score' => 0,
		'submitted_timestamp' => 1700000000, 'last_modified_timestamp' => 1700000000,
		'order_id' => 9, 'paid_at' => $paid_at, 'order_number' => '1009', 'fee_ended' => $ended,
	), array());
}

function test_form_fee_ended_api_paid_is_false_once_the_fee_went_back()
{
	$refunded = form_fee_ended_test_present(1700000000, 'refunded');
	pg_assert_same(false, $refunded['paid'], 'refunded in full');
	pg_assert_same('refunded', $refunded['fee_ended']);

	$cancelled = form_fee_ended_test_present(1700000000, 'cancelled');
	pg_assert_same(false, $cancelled['paid'], 'cancelled, the money still to go back');
	pg_assert_same('cancelled', $cancelled['fee_ended']);

	$never_paid = form_fee_ended_test_present(0, 'cancelled');
	pg_assert_same(false, $never_paid['paid']);
	pg_assert_same('cancelled', $never_paid['fee_ended'], 'told from a fee still waited for');
}

function test_form_fee_ended_api_a_fee_that_stands_has_no_end()
{
	$paid = form_fee_ended_test_present(1700000000, '');
	pg_assert_same(true, $paid['paid']);
	pg_assert_same(null, $paid['fee_ended']);

	$unpaid = form_fee_ended_test_present(0, '');
	pg_assert_same(false, $unpaid['paid']);
	pg_assert_same(null, $unpaid['fee_ended']);

	$taken_back = form_fee_ended_test_present(1700000000, 'taken_back');
	pg_assert_same(false, $taken_back['paid'], 'waits for its payment again');
	pg_assert_same(null, $taken_back['fee_ended'], 'as a fee not yet paid');

	$schema = api_form_submission_schema();
	pg_assert_same('string?', $schema['fee_ended'], 'declared');
}

function test_form_fee_ended_api_reads_the_order_in_its_select()
{
	pg_assert_contains("pg_form_payment_ended_sql('forms') . \" AS fee_ended", form_fee_ended_test_body('/includes/api/resources/forms.php', 'api_form_submission_select'));
}

function test_form_fee_ended_record_reads_the_order()
{
	pg_assert_contains("pg_form_payment_ended_sql('forms') . \" AS fee_ended", form_fee_ended_test_body('/includes/fn/form_payments.php', 'pg_form_payment_record'));
}

function test_form_fee_ended_paid_field_of_the_form_views()
{
	$body = form_fee_ended_test_body('/includes/fn/forms.php', 'get_standard_fields_for_view');

	pg_assert_contains("'CASE WHEN (forms.paid_at > 0) AND (' . pg_form_payment_ended_sql('forms') . ' = \\'\\') THEN \"Paid\" ELSE \"\" END'", $body);
}

function test_form_fee_ended_screen_says_what_the_list_says()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains("pg_submitted_form_list_payment_badge(\$form_payment)", $source, 'one badge for the list and the screen');
	pg_assert_contains("(\$form_payment['state'] !== 'unpaid') || !pg_order_awaiting_payment(\$payment_order)", $source, 'no payment is recorded for a fee that ended');
}
