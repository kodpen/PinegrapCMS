<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hours of a consultancy on their way from the Workspace's
 * tasks to an ERP invoice (includes/workspace/task_time.php): what an hour
 * comes to on the invoice line, what the channel's card says of an invoice
 * and which days its draft form opens with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/purchase_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

// An hour at 1,500.00 split over three tasks was billed 1,485.00: each third
// of an hour went on its line as 0.33.
function test_hourly_consultant_split_hour_is_billed_as_an_hour()
{
	$sum = 0;

	foreach (array(20, 20, 20) as $minutes) {
		$sum += erp_line_total(150000, ws_task_time_hours($minutes));
	}

	pg_assert_true(abs($sum - 150000) <= 15, 'three times twenty minutes: ' . $sum);
	pg_assert_same(2505, erp_line_total(150000, ws_task_time_hours(1)), 'one minute');
}

// The quantity the line is stored with is the quantity it was priced with.
function test_hourly_consultant_hours_keep_the_stored_places()
{
	foreach (array(1, 7, 20, 50, 100, 1000) as $minutes) {
		pg_assert_same(erp_quantity_round($minutes / 60), ws_task_time_hours($minutes), $minutes . ' minutes');
	}
}

// A cancelled invoice kept its number alone on the card, as one that stands,
// while its hours were counted neither as unbilled nor on a bill.
function test_hourly_consultant_card_says_an_invoice_is_cancelled()
{
	$issued = ws_task_time_invoice_state(array('status' => 'issued', 'full_number' => 'PGF2026000000001'));
	$cancelled = ws_task_time_invoice_state(array('status' => 'cancelled', 'full_number' => 'PGF2026000000001'));

	pg_assert_same('PGF2026000000001', $issued['label']);
	pg_assert_same('', $issued['note']);
	pg_assert_same(lang(array('string' => '{var:1} cancelled', 'vars' => 'PGF2026000000001')), $cancelled['label']);
	pg_assert_true($cancelled['note'] !== '', 'the hours wait for the tie to be undone');
	pg_assert_same($cancelled['note'], ws_task_time_invoice_state(null)['note'], 'a deleted draft');
	pg_assert_same('', ws_task_time_invoice_state(array('status' => 'draft', 'full_number' => ''))['note']);
}

// Undone while the draft stands, the same hours can go on a second draft and
// both can be issued: the question says so for a draft, and only for one.
function test_hourly_consultant_undoing_a_drafts_tie_warns()
{
	$draft = ws_task_time_invoice_state(array('status' => 'draft', 'full_number' => ''));
	$cancelled = ws_task_time_invoice_state(array('status' => 'cancelled', 'full_number' => 'PGF1'));

	pg_assert_true($draft['confirm'] !== $cancelled['confirm']);
	pg_assert_same($cancelled['confirm'], ws_task_time_invoice_state(null)['confirm']);
}

// Hours written after last month was billed, or a timer left running over
// the turn of the month, were before the form's first day and stayed out of
// every draft made with the days it opened with.
function test_hourly_consultant_form_opens_at_the_oldest_unbilled_day()
{
	pg_assert_same('2026-11-28', ws_task_time_form_from('2026-12-01', '2026-11-28'));
	pg_assert_same('2026-12-01', ws_task_time_form_from('2026-12-01', '2026-12-09'));
	pg_assert_same('2026-12-01', ws_task_time_form_from('2026-12-01', null), 'nothing unbilled');
	pg_assert_same('2026-12-01', ws_task_time_form_from('2026-12-01', '0000-00-00'));
}

// Nine in the morning of the 24th in Tokyo is still the 23rd on a site in
// Istanbul: the day a person there is living was refused as one to come.
function test_hourly_consultant_a_person_ahead_of_the_site_writes_their_own_day()
{
	pg_assert_same('2026-12-24', ws_task_time_last_day('2026-12-23', '2026-12-24'));
	pg_assert_same('2026-12-24', ws_task_time_last_day('2026-12-24', '2026-12-23'), 'behind the site');

	$viewer = array('id' => 7, 'role' => 3);
	$entry = array('id' => 1, 'user_id' => 7, 'invoice_id' => 0, 'minutes' => 60, 'started_at' => 0, 'worked_on' => '2026-12-23', 'note' => '', 'billable' => 1);
	$last = ws_task_time_last_day('2026-12-23', '2026-12-24');

	pg_assert_true(ws_task_time_update_check($viewer, $entry, array('worked_on' => '2026-12-24'), $last)['ok']);
	pg_assert_false(ws_task_time_update_check($viewer, $entry, array('worked_on' => '2026-12-25'), $last)['ok']);
}

// The drawer, a row written with no day and the timer take the same day.
function test_hourly_consultant_every_way_of_writing_time_reads_the_same_today()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

	foreach (array('ws_task_time_detail', 'ws_task_time_start', 'ws_task_time_add_check') as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

		pg_assert_true(strpos($body, 'ws_task_reader_today()') !== false, $name);
		pg_assert_true(strpos($body, "date('Y-m-d'") === false, $name . ' and not the site\'s day');
	}
}

// The draft is in the home currency whatever the customer's account is kept
// in: the box for the rate names it.
function test_hourly_consultant_rate_box_names_the_currency()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');

	pg_assert_true(strpos($script, "cell(h.t('tt_rate', data.currency)") !== false);
	pg_assert_true(strpos(ws_task_time_js_strings()['tt_rate'], '{1}') !== false, ws_task_time_js_strings()['tt_rate']);
}

// A line taken off the draft, to be billed next month, left its hours tied
// to the invoice: once that was issued nothing could free them and they were
// billed to nobody.
function test_hourly_consultant_time_whose_line_was_taken_off_is_found()
{
	$minutes = array(5 => 60, 6 => 90, 7 => 30);

	pg_assert_same(array(), ws_task_time_lineless($minutes, array('task5', 'task6', 'task7')));
	pg_assert_same(array(6 => 90), ws_task_time_lineless($minutes, array('task5', '', 'task7')), 'a fixed fee beside them');
	pg_assert_same(array(), ws_task_time_lineless($minutes, array('', '')), 'a draft made before lines named their task');
	pg_assert_same(array(), ws_task_time_lineless($minutes, array('ab12cd34')), 'a purchase order line');
}

// A draft of hours gets one more line by hand and is then read and written
// again over the API, which hands out no marks: every hour is still billed on
// it, so none may be offered for a second invoice.
function test_hourly_consultant_a_draft_written_again_over_the_api_frees_nothing()
{
	$minutes = array(5 => 60, 6 => 90);
	$stored = array('task5', 'task6', '');

	pg_assert_same(array(), ws_task_time_lineless($minutes, $stored), 'the line added by hand');

	$sent_back = array_map('erp_api_invoice_line_order_key', $stored);

	pg_assert_same(array('', '', ''), $sent_back);
	pg_assert_same(array(), ws_task_time_lineless($minutes, $sent_back), 'the lines sent back without marks');
}

// The card offers to release that time alone, on an issued invoice too.
function test_hourly_consultant_card_offers_time_without_a_line()
{
	$issued = array('status' => 'issued', 'full_number' => 'PGF1');
	$whole = ws_task_time_invoice_state($issued);
	$state = ws_task_time_invoice_state($issued, array(6 => 90));

	pg_assert_same($whole['label'], $state['label']);
	pg_assert_contains(ws_task_number(6), $state['note']);
	pg_assert_contains(ws_task_number(6), $state['confirm']);
	pg_assert_true($state['confirm'] !== $whole['confirm']);
	pg_assert_same(ws_task_time_invoice_state(null)['note'], ws_task_time_invoice_state(null, array(6 => 90))['note'], 'a deleted draft frees all of it');
}

// The draft form offers unbilled hours only. Those held by an invoice that
// bills them to nobody are named there with their count, not left out silently.
function test_hourly_consultant_draft_form_names_the_hours_held()
{
	$row = array('entries' => '3', 'minutes' => '60');
	$draft = array('status' => 'draft', 'full_number' => '');
	$issued = array('status' => 'issued', 'full_number' => 'PGF1');
	$lineless = array(6 => array('entries' => 2, 'minutes' => 40), 7 => array('entries' => 1, 'minutes' => 5));

	pg_assert_same(array('entries' => 3, 'minutes' => 60), ws_task_time_held($row, null), 'a deleted draft');
	pg_assert_same(array('entries' => 3, 'minutes' => 60), ws_task_time_held($row, array('status' => 'cancelled') + $issued));
	pg_assert_same(array('entries' => 0, 'minutes' => 0), ws_task_time_held($row, $draft));
	pg_assert_same(array('entries' => 0, 'minutes' => 0), ws_task_time_held($row, $issued));
	pg_assert_same(array('entries' => 3, 'minutes' => 45), ws_task_time_held($row, $issued, $lineless));

	pg_assert_same('', ws_task_time_held_note(0, 0));
	pg_assert_contains('3', ws_task_time_held_note(3, 45));
	pg_assert_contains(ws_task_time_label(45), ws_task_time_held_note(3, 45));
}

// One column names what a line was made from: a purchase order line's key or
// the task whose hours it bills. The mark of a task survives the invoice
// editor's hidden field and is never handed out as an order line's key.
function test_hourly_consultant_line_mark_is_not_a_purchase_order_key()
{
	$key = ws_task_time_line_key(123456789);

	pg_assert_true(strlen($key) <= 16);
	pg_assert_same($key, erp_source_line_key($key), 'the editor sends it back as it was');
	pg_assert_same(123456789, erp_source_line_task($key));
	pg_assert_same('', erp_api_invoice_line_order_key($key));

	foreach (array('', '0', 'ab12cd34', 'task', 'task0', 'task5a', 'xtask5', "task5\n") as $other) {
		pg_assert_same(0, erp_source_line_task($other), $other);
	}

	pg_assert_same('ab12cd34', erp_api_invoice_line_order_key('ab12cd34'));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	pg_assert_same(1, preg_match("/'purchase_order_line' => erp_api_invoice_line_order_key\\(/", $source));
}

// A key an order gives its line is never read as a task.
function test_hourly_consultant_purchase_order_keys_are_no_tasks()
{
	foreach (erp_purchase_order_line_keys(array_fill(0, 200, array())) as $line) {
		pg_assert_same(0, erp_source_line_task($line['source_line']), $line['source_line']);
	}
}

// Time on an issued invoice was refused with "on an invoice draft, undo the
// tie first", and undoing the tie was refused because the invoice is issued.
function test_hourly_consultant_a_refused_change_names_the_way_on()
{
	$viewer = array('id' => 7, 'role' => 2, 'member' => true);
	$entry = array('id' => 1, 'user_id' => 7, 'invoice_id' => 4, 'minutes' => 60, 'started_at' => 0, 'worked_on' => '2026-12-23', 'note' => '', 'billable' => 1);
	$told = array();

	foreach (array('draft', 'issued', 'gone', 'unbilled') as $hold) {
		$told[$hold] = ws_task_time_update_check($viewer, $entry + array('invoice_hold' => $hold), array('minutes' => 30), '2026-12-24')['error'];
		pg_assert_same($told[$hold], ws_task_time_delete_check($viewer, $entry + array('invoice_hold' => $hold))['error'], $hold);
	}

	pg_assert_contains('invoice draft', $told['draft']);
	pg_assert_contains('Undo the tie', $told['draft']);
	pg_assert_contains('has been issued', $told['issued']);
	pg_assert_contains('new entry', $told['issued']);
	pg_assert_true(strpos($told['issued'], 'Undo the tie') === false, 'no tie to undo');
	pg_assert_contains('Undo the tie', $told['gone']);
	pg_assert_true(strpos($told['gone'], 'draft.') === false, 'no draft holds it');
	pg_assert_same($told['gone'], $told['unbilled']);
}

function test_hourly_consultant_what_an_invoice_does_with_its_time()
{
	$row = array('task_id' => 3, 'user_id' => 7);

	pg_assert_same('gone', ws_task_time_hold($row, null), 'a deleted draft');
	pg_assert_same('gone', ws_task_time_hold($row, array('status' => 'cancelled')));
	pg_assert_same('draft', ws_task_time_hold($row, array('status' => 'draft')));
	pg_assert_same('issued', ws_task_time_hold($row, array('status' => 'issued')));
	pg_assert_same('issued', ws_task_time_hold($row, array('status' => 'issued'), array(3 => array('people' => array(8)))), 'another person\'s line was taken off');
	pg_assert_same('unbilled', ws_task_time_hold($row, array('status' => 'issued'), array(3 => array('people' => array(7)))));
}

// The card linked an invoice only while it was a draft: once issued, the
// project's invoices were names nobody could open from there.
function test_hourly_consultant_card_links_an_issued_invoice()
{
	pg_assert_same('edit_erp_invoice_draft.php?id=4', ws_task_time_invoice_page(4, array('status' => 'draft')));
	pg_assert_same('edit_erp_invoice.php?id=4', ws_task_time_invoice_page(4, array('status' => 'issued')));
	pg_assert_same('edit_erp_invoice.php?id=4', ws_task_time_invoice_page(4, array('status' => 'cancelled')), 'the cancelled document is kept');
	pg_assert_same('', ws_task_time_invoice_page(4, null), 'a deleted draft');
}
