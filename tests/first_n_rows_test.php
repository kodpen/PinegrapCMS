<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads that stopped at the first N rows and said nothing: a sum
 * over a cut list, a job that never came back for the rest, a choice whose
 * list was cut. Each runs over an in-memory database holding more than N rows
 * (tests/helpers/first_n_rows_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function first_n_rows_test_run($key)
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/first_n_rows_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$run = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		pg_assert_true(is_array($run), 'the reads ran: ' . substr($output, 0, 600));
	}

	return $run[$key];
}

function test_first_n_rows_the_forecast_adds_every_repeating_invoice()
{
	pg_assert_same(array(500, 520, 500, 520, 530), first_n_rows_test_run('repeats'), 'the list draws 500; all of them, those due by a day and both counts are whole');

	$source = pg_test_function_source('erp_cash_forecast_items');
	pg_assert_contains('erp_invoice_recurrences(true, 0, $last)', $source, 'the forecast reads every repeat due by its last day');
}

function test_first_n_rows_the_repeats_screen_says_how_many_of_how_many()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoice_recurrences.php');
	pg_assert_contains('$recurrences_count > count($recurrences)', $source, 'a cut list says so');
	pg_assert_contains("array(pg_format_number(\$recurrences_count, 0))", $source, 'the toolbar gives the whole count');
}

function test_first_n_rows_open_invoices_of_the_receipts_currency()
{
	pg_assert_same(array(200, 221, 240, 200, 450), first_n_rows_test_run('open'), 'older invoices in another currency, and returned ones, take no place in the list');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_receipt.php');
	pg_assert_contains("201, \$is_collection ? 'sales' : 'purchase', erp_fx_money_currency(\$receipt))", $source, 'the receipt asks for its own currency, and one more to know of the rest');
	pg_assert_contains('$more_invoices ?', $source, 'a cut list says so');
}

function test_first_n_rows_a_task_email_reaches_the_whole_team()
{
	pg_assert_same(array(50, 80), first_n_rows_test_run('people'), 'named people stay at 50; the team is taken whole');

	$source = pg_test_function_source('ws_scheduled_task_digest');
	pg_assert_same(2, substr_count($source, '), true)'), 'nobody named: every member of the channel, or everybody with a task');
	pg_assert_false(strpos($source, 'LIMIT 500') !== false, 'the people are not cut');
	pg_assert_contains('$count > count($tasks)', pg_test_function_source('ws_scheduled_digest_html'), 'a mail that lists 200 of more tasks says so');
}

function test_first_n_rows_quote_followups_are_settled_past_other_tasks()
{
	pg_assert_same(array(205, 210), first_n_rows_test_run('settled'), 'every follow-up of the job is closed, the tasks written by hand stay');
}

function test_first_n_rows_a_deleted_agents_requests_are_all_cancelled()
{
	pg_assert_same(array(1119, 2), first_n_rows_test_run('requests'), 'every open request is cancelled; one that refuses and another agent\'s stay');
}

function test_first_n_rows_the_digest_offers_every_channel()
{
	pg_assert_same(230, first_n_rows_test_run('channels'), 'every open channel the writer may be asked in');
}

function test_first_n_rows_a_flow_offers_every_form_the_person_may_edit()
{
	pg_assert_same(30, first_n_rows_test_run('forms'), 'forms of others that come first by name take no place in the list');
}

function test_first_n_rows_a_survey_keeps_what_it_stores()
{
	$survey = first_n_rows_test_run('survey');
	pg_assert_same(array(1101), $survey['fields'], 'the fields of forms only, however many others there are');
	pg_assert_same(array(1101, 1102, 1103), $survey['users'], 'staff, a user with the Workspace and one with edit rights; no site member');
	pg_assert_same(array(7, 1101, 1102, 1103), $survey['kept'], 'a stored person is kept in the list, a disabled one is not');
	pg_assert_same(520, $survey['events'], 'every event that takes reservations');
	pg_assert_contains("\$fs_survey['fallback_user_id'], \$fs_survey['escalation_user_id']", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_feedback_survey.php'), 'the edit screen names the stored people');
}

function test_first_n_rows_hours_that_do_not_wait_yet_hide_none_that_do()
{
	pg_assert_same(array(500, 511, 530, 1040), first_n_rows_test_run('hours'), 'the 500 oldest that wait, and how many wait in all');

	require_once PG_FUNCTIONS_DIR . '/includes/fn/volunteer_hours_view.php';
	$source = pg_test_function_source('pg_volunteer_hours_queue_html');
	pg_assert_contains('$count > count($queue)', $source, 'a cut list says so');
}

function test_first_n_rows_failed_recipients_are_listed_first()
{
	pg_assert_same(array(200, 10, true, false), first_n_rows_test_run('recipients'), '200 lines, every failed one among them, and a word on the rest; none on a short list');
}

function test_first_n_rows_a_support_request_carries_the_whole_chat()
{
	$source = pg_test_function_source('pg_chat_request_make');
	pg_assert_contains('ORDER BY chat_messages.id"', $source, 'the messages in order');
	pg_assert_false(strpos($source, 'LIMIT 500') !== false, 'the newest ones are not left behind');
}

function test_first_n_rows_the_checkout_offers_every_saved_address()
{
	pg_assert_contains('ORDER BY ship_to_name ASC"', pg_test_function_source('_eo_render_saved_address_select'), 'a customer\'s own address book is not cut');
}
