<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stored hourly rates (includes/workspace/time_rates.php):
 * which one fills a line and in which currency, who reads them, what the
 * draft form opens with, how a card is kept and what a rate goes with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time_rates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates_cards.php');

function pg_test_time_rate_row($user_id, $account_id, $channel_id, $rate, $currency = 'USD')
{
	return array('user_id' => $user_id, 'erp_account_id' => $account_id, 'channel_id' => $channel_id, 'rate' => $rate, 'currency' => $currency);
}

// The most specific to the least: each is taken once those before it are gone.
function test_time_rates_the_order_they_win_in()
{
	$rows = array(
		'person'         => pg_test_time_rate_row(7, 0, 0, 100),
		'account'        => pg_test_time_rate_row(0, 3, 0, 200),
		'account_person' => pg_test_time_rate_row(7, 3, 0, 300),
		'channel'        => pg_test_time_rate_row(0, 0, 9, 400),
		'channel_person' => pg_test_time_rate_row(7, 0, 9, 500),
	);

	foreach (array('channel_person' => 500, 'channel' => 400, 'account_person' => 300, 'account' => 200, 'person' => 100) as $from => $rate) {
		pg_assert_same(array('rate' => $rate, 'from' => $from), ws_time_rate_pick($rows, 7, 3, 9, 'USD'), $from);
		unset($rows[$from]);
	}

	pg_assert_same(null, ws_time_rate_pick($rows, 7, 3, 9, 'USD'), 'none is no rate, and not 0');
}

function test_time_rates_another_person_customer_or_channel_is_not_taken()
{
	$rows = array(pg_test_time_rate_row(8, 0, 0, 100), pg_test_time_rate_row(0, 4, 0, 200), pg_test_time_rate_row(7, 4, 0, 300), pg_test_time_rate_row(8, 0, 9, 500), pg_test_time_rate_row(0, 0, 10, 400));

	pg_assert_same(null, ws_time_rate_pick($rows, 7, 3, 9, 'USD'));
	pg_assert_same(null, ws_time_rate_pick(array(pg_test_time_rate_row(0, 0, 0, 100)), 7, 0, 0, 'USD'), 'a row for nobody and nothing is no rate');
	pg_assert_same(null, ws_time_rate_pick($rows, 0, 3, 9, 'USD'), 'everyone\'s is never one person\'s');
}

// The most specific one in another currency gives way to a less specific one
// in the bill's; nothing is converted.
function test_time_rates_two_currencies()
{
	$rows = array(pg_test_time_rate_row(7, 0, 9, 500, 'EUR'), pg_test_time_rate_row(0, 3, 0, 200, 'USD'), pg_test_time_rate_row(7, 0, 0, 90, 'EUR'));

	pg_assert_same(array('rate' => 200, 'from' => 'account'), ws_time_rate_pick($rows, 7, 3, 9, 'USD'));
	pg_assert_same(array('rate' => 500, 'from' => 'channel_person'), ws_time_rate_pick($rows, 7, 3, 9, 'EUR'));
	pg_assert_same(array('rate' => 90, 'from' => 'person'), ws_time_rate_pick($rows, 7, 3, 10, 'EUR'));
	pg_assert_same(null, ws_time_rate_pick($rows, 7, 3, 9, 'TRY'));
}

function test_time_rates_zero_is_a_rate()
{
	$rows = array(pg_test_time_rate_row(0, 0, 9, 0), pg_test_time_rate_row(7, 0, 0, 100));

	pg_assert_same(array('rate' => 0, 'from' => 'channel'), ws_time_rate_pick($rows, 7, 3, 9, 'USD'));
	pg_assert_same(0, ws_time_rate_typed('0', 'USD')['rate']);
	pg_assert_same(0, ws_time_rate_typed(' 0,00 ', 'USD')['rate']);
	pg_assert_same(array('ok' => true, 'error' => '', 'rate' => null), ws_time_rate_typed(' ', 'USD'), 'empty is none');
	pg_assert_same(12550, ws_time_rate_typed('125.50', 'USD')['rate']);

	foreach (array('free', '-5', '0.085', 'x0', '99999999999999999999') as $typed) {
		pg_assert_false(ws_time_rate_typed($typed, 'USD')['ok'], $typed);
	}
}

// Everybody's box holds everyone's rate, a person's only their own, so the
// draft keeps a line a task while nobody differs.
function test_time_rates_what_the_form_opens_with()
{
	$rows = array(pg_test_time_rate_row(0, 3, 0, 8000), pg_test_time_rate_row(7, 3, 0, 12000), pg_test_time_rate_row(8, 0, 0, 5000));
	$pick = function ($ids) use ($rows) {
		$out = array();

		foreach ($ids as $id) {
			$out[$id] = ws_time_rate_pick($rows, $id, 3, 9, 'USD');
		}

		return $out;
	};
	$boxes = ws_task_time_rate_boxes(array(7, 8), $pick(array(0, 7, 8)), 'USD');

	pg_assert_same(8000, erp_kurus($boxes[0]['rate'], 'USD'));
	pg_assert_same(12000, erp_kurus($boxes[7]['rate'], 'USD'));
	pg_assert_same(array('rate' => '', 'from' => ''), $boxes[8], 'the customer\'s rate for everyone wins over their own');
	pg_assert_same(ws_time_rate_source('account'), $boxes[0]['from']);
	pg_assert_same(ws_time_rate_source('account_person'), $boxes[7]['from']);
	pg_assert_same(12000, erp_kurus(ws_task_time_rate_boxes(array(7), $pick(array(0, 7)), 'USD')[0]['rate'], 'USD'), 'one person alone has the one box');
	pg_assert_same(array('rate' => '', 'from' => ''), ws_task_time_rate_boxes(array(7, 8), array(0 => null, 7 => null, 8 => null), 'USD')[0], 'none stored: empty, as before');

	$free = ws_task_time_rate_boxes(array(7), array(0 => null, 7 => array('rate' => 0, 'from' => 'person')), 'USD');
	pg_assert_same(0, ws_time_rate_typed($free[0]['rate'], 'USD')['rate'], 'a rate of 0 is filled, not left empty');
}

// Somebody whose time was written after the form was opened.
function test_time_rates_a_person_the_form_did_not_show()
{
	$typed = array('default' => 20000, 'people' => array(7 => 9000));
	$stored = array(7 => array('rate' => 1, 'from' => 'person'), 8 => array('rate' => 5000, 'from' => 'person'), 9 => array('rate' => 300, 'from' => 'channel'), 10 => null);

	pg_assert_same(array('default' => 20000, 'people' => array(7 => 9000, 8 => 5000)), ws_task_time_rates_unshown($typed, array(7), $stored), 'what is typed wins, everyone\'s is the box\'s');
	pg_assert_same($typed, ws_task_time_rates_unshown($typed, array(), $stored), 'a form that named nobody bills what it says');
}

// ERP write access, Manager and above; not the accountant, not a colleague.
function test_time_rates_who_reads_them()
{
	$code = pg_test_function_source('ws_time_rates_may');

	foreach (array(array(0, 0, 0, true), array(1, 0, 0, true), array(2, 0, 0, true), array(3, 0, 0, false), array(3, 1, 0, true), array(3, 1, 1, false)) as $case) {
		$answer = pg_test_time_rates_php($code, 'define("ERP_ENABLED", true); echo json_encode(ws_time_rates_may(array("role" => ' . $case[0] . ', "manage_erp" => ' . $case[1] . ', "manage_erp_readonly" => ' . $case[2] . ')));');
		pg_assert_same(json_encode($case[3]), $answer, 'role ' . $case[0] . ', erp ' . $case[1] . ', read only ' . $case[2]);
	}

	pg_assert_same('false', pg_test_time_rates_php($code, 'define("ERP_ENABLED", false); echo json_encode(ws_time_rates_may(array("role" => 0)));'), 'the ERP is off');
}

function pg_test_time_rates_php($code, $run)
{
	return trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code . "\n" . $run) . ' 2>&1'));
}

// After the base currency moved: shown, named as not used, never filled.
function test_time_rates_kept_in_another_currency_are_shown()
{
	$rows = array(pg_test_time_rate_row(0, 3, 0, 85000, 'TRY'), pg_test_time_rate_row(7, 3, 0, 0, 'TRY'), pg_test_time_rate_row(8, 3, 0, 9000, 'EUR'));
	$line = ws_time_rates_other_line($rows, array(7 => array('name' => 'Ann'), 8 => array('name' => 'Bo')), false);

	foreach (array(lang('Everyone') . ' ' . erp_money_input(85000, 'TRY') . ' TRY', 'Ann ' . erp_money_input(0, 'TRY') . ' TRY', 'Bo ' . erp_money_input(9000, 'EUR') . ' EUR') as $part) {
		pg_assert_contains($part, $line['text']);
	}

	pg_assert_same(array('TRY', 'EUR'), $line['currencies']);
	pg_assert_same(array('text' => '', 'currencies' => array()), ws_time_rates_other_line(array(), array(), false), 'none: no line');
	pg_assert_true(strpos(ws_time_rates_other_line(array($rows[2]), array(8 => array('name' => 'Bo')), true)['text'], 'Bo') === false, 'on their own card nobody is named');
	pg_assert_same(null, ws_time_rate_pick($rows, 7, 3, 9, 'USD'), 'they fill nothing');
	pg_assert_contains("currency <> '", pg_test_function_source('ws_time_rates_other'));
	pg_assert_contains('array((string) $currency, \'\')', pg_test_function_source('ws_time_rates_other_delete'), 'never the base currency\'s');
	pg_assert_contains('ws_time_rates_other(', pg_test_function_source('ws_time_rates_card_html'), 'Edit User and Edit Account');
	pg_assert_contains("'other' => ws_time_rates_other(", pg_test_function_source('ws_time_rates_answer'), 'the channel');
}

// Each door asks before it answers.
function test_time_rates_every_door_asks()
{
	$answer = pg_test_function_source('ws_time_rates_answer');
	$asked = strpos($answer, '!ws_time_rates_may($user)');

	pg_assert_true(($asked !== false) && ($asked < strpos($answer, 'ws_time_rates_save(')) && ($asked < strpos($answer, 'ws_time_rates_boxes(')), 'the panel actions');
	pg_assert_contains('ws_action_channel(', $answer, 'a channel the person does not read stays closed');
	pg_assert_contains('ws_time_rates_may($user)', pg_test_function_source('ws_time_rates_card_may'));
	pg_assert_contains("ws_time_rates_place_sql('user_id', \$person_id)", pg_test_function_source('ws_time_rates_card_may'), 'a rate kept for somebody who left the team is still shown');

	foreach (array('edit_user.php', 'edit_erp_account.php') as $screen) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		$post = strpos($source, 'ws_time_rates_card_post(');
		$before = substr($source, 0, (int) $post);

		pg_assert_true(($post !== false) && (strrpos($before, 'ws_time_rates_card_may($user') > strrpos($before, "=== 'time_rates'")), $screen . ': the form');
		pg_assert_contains('validate_token_field()', $before, $screen);
		pg_assert_same(2, substr_count($source, 'ws_time_rates_card_may($user'), $screen . ': the card and its form');
	}

	// The person's card in a channel is the API's too: the rate is added in
	// the panel's action alone.
	pg_assert_true(strpos(pg_test_function_source('ws_person_card'), 'rate') === false);
	pg_assert_contains('ws_time_rate_card(validate_user()', pg_test_function_source('ws_person_card_action'));
}

// No route, tool or line of a log carries a figure.
function test_time_rates_stay_out_of_the_api_and_the_log()
{
	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/workspace/api*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/api*.php')) as $file) {
		pg_assert_true(preg_match('/ws_time_rate|ws_task_time_invoice_people/', (string) pg_test_read_source($file)) === 0, basename($file));
	}

	$save = pg_test_function_source('ws_time_rates_save');
	pg_assert_contains("lang(array('string' => \$lines[\$place], 'vars' => \$id))", $save);
}

function test_time_rates_go_with_what_they_belong_to()
{
	pg_assert_contains('DELETE FROM ws_time_rates WHERE " . $place', pg_test_function_source('ws_time_rates_forget'));
	pg_assert_contains("ws_time_rates_forget('channel_id', \$thread_id)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php'));
	pg_assert_same("erp_account_id = '3' AND channel_id = '0'", ws_time_rates_place_sql('erp_account_id', '3'));
	pg_assert_same("erp_account_id = '0' AND channel_id = '9'", ws_time_rates_place_sql('channel_id', 9));
	pg_assert_same("erp_account_id = '0' AND channel_id = '0' AND user_id = '7'", ws_time_rates_place_sql('user_id', '7 OR 1=1'), 'their own row, never one for a customer or a channel');
}

// The assistant's look at the screen leaves a figure out.
function test_time_rates_boxes_are_not_read_from_the_screen()
{
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates_cards.php'), '<input data-pg-secret type="text"'));

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');
	pg_assert_same(4, substr_count($script, "setAttribute('data-pg-secret', '')"));
	pg_assert_contains("place.setAttribute('data-pg-secret', '')", $script);
}
