<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a law office's quarter: the hours of an invoice given back
 * (includes/workspace/task_time.php), a duration as the panel itself writes
 * it, a name with ß searched with ss (includes/fn/list_paging.php and the
 * Workspace's searches), and "next Monday" in a / command
 * (includes/workspace/commands.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');

// ─── Hours on an invoice that was given back ────────────────────────────

// An issued invoice given back whole kept its hours for good: the card said
// nothing and "Undo the tie" was refused, so they could never be billed.
function test_law_office_hours_of_a_returned_line_are_free()
{
	$minutes = array(5 => 60, 6 => 90);

	pg_assert_same(array(5 => 60, 6 => 90), ws_task_time_lineless($minutes, array('task5', 'task6'), array('task5', 'task6')), 'given back whole');
	pg_assert_same(array(6 => 90), ws_task_time_lineless($minutes, array('task5', 'task6'), array('task6')), 'one line given back');
	pg_assert_same(array(), ws_task_time_lineless($minutes, array('task5', 'task6')), 'nothing given back');
	pg_assert_same(array(), ws_task_time_lineless($minutes, array('', ''), array('', '')), 'lines that name no task say nothing');
	pg_assert_same(array(6 => 90), ws_task_time_lineless($minutes, array('task5'), array()), 'a line taken off, as before');
}

// Half a line given back still bills its other half.
function test_law_office_hours_a_line_is_returned_when_nothing_is_left()
{
	pg_assert_true(ws_task_time_line_returned(array('quantity' => '4.3333', 'returned_qty' => '4.3333')));
	pg_assert_true(!ws_task_time_line_returned(array('quantity' => '10.0000', 'returned_qty' => '4.0000')), 'four of ten hours');
	pg_assert_true(!ws_task_time_line_returned(array('quantity' => '1.0000', 'returned_qty' => '0.0000')));
	pg_assert_true(!ws_task_time_line_returned(array('quantity' => '0.0000', 'returned_qty' => '0.0000')), 'an empty line was never given back');
	pg_assert_true(!ws_task_time_line_returned(array('quantity' => '1.0000')), 'a row without the column');
}

function test_law_office_hours_card_says_the_time_was_given_back()
{
	$issued = array('status' => 'issued', 'full_number' => 'LAW2026000000001');
	$taken_off = ws_task_time_invoice_state($issued, array(6 => 90));
	$returned = ws_task_time_invoice_state($issued, array(6 => 90), array(6));
	$both = ws_task_time_invoice_state($issued, array(5 => 60, 6 => 90), array(6));

	pg_assert_same('LAW2026000000001', $returned['label']);
	pg_assert_contains('T-6', str_replace(ws_task_number(6), 'T-6', $returned['note']));
	pg_assert_true($returned['note'] !== $taken_off['note'], 'its line stands on the invoice');
	pg_assert_true($returned['confirm'] !== $taken_off['confirm'], 'the question does not say it has no line');
	pg_assert_contains($returned['note'], $both['note'], 'both are told');
	pg_assert_contains(ws_task_time_invoice_state($issued, array(5 => 60))['note'], $both['note']);
}

// ─── A duration ─────────────────────────────────────────────────────────

// The German panel writes "1 Std. 30 Min." and refused the same words typed;
// "1h30" is how French and German write an hour and a half.
function test_law_office_hours_durations_as_the_panel_writes_them()
{
	$cases = array(
		"1\xC2\xA0Std.\xC2\xA030\xC2\xA0Min." => 90, '1 Std. 30 Min.' => 90, '0,25 Std.' => 15, '1,5 Std' => 90, '2 Stunden' => 120,
		'1 Stunde 15 Minuten' => 75, '15 Min.' => 15, '1h30' => 90, '2 h 15' => 135, '1 heure 30 minutes' => 90, '2 heures' => 120,
		'1 hora 30 minutos' => 90, '2 horas' => 120, '1 sa 30 dk' => 90, '1s 30d' => 90, '0.25h' => 15, '90' => 90, '1:30' => 90,
	);

	foreach ($cases as $typed => $minutes) {
		pg_assert_same($minutes, ws_task_time_parse((string) $typed), $typed);
	}

	foreach (array('0,25', '1.50', '1h 75', '1.5h30', '3 Tage', '1h.', 'Std.', '1h 30 40', '. 1h') as $typed) {
		pg_assert_same(($typed === '1h.') ? 60 : 0, ws_task_time_parse($typed), $typed);
	}
}

// Every shipped panel language: what the panel writes for a duration is read.
function test_law_office_hours_every_language_reads_its_own_label()
{
	foreach (array('de', 'es', 'fr', 'tr') as $language) {
		$map = pg_test_language_map($language);

		foreach (array('{var:1} min' => 45, '{var:1} h' => 120, '{var:1} h {var:2} min' => 90) as $key => $minutes) {
			$label = str_replace(array('{var:1}', '{var:2}'), ($minutes === 90) ? array('1', '30') : array(($minutes === 120) ? '2' : '45', ''), $map[$key] ?? $key);

			pg_assert_same($minutes, ws_task_time_parse($label), $language . ': ' . $label);
		}
	}
}

// ─── A name with ß ──────────────────────────────────────────────────────

// LIKE compares letter by letter, so the collation's ß = ss does not hold in
// it: a search for "WEISSGERBER" found nothing of "Weißgerber".
function test_law_office_hours_a_sharp_s_and_two_s_are_one_name()
{
	pg_assert_same(array('Weißgerber', 'Weissgerber'), pg_list_search_spellings('Weißgerber'));
	pg_assert_same(array('WEISSGERBER', 'WEIßGERBER'), pg_list_search_spellings('WEISSGERBER'));
	pg_assert_same(array('Öztürk'), pg_list_search_spellings('Öztürk'));
	pg_assert_same(array('ssß', 'ssss', 'ßß'), pg_list_search_spellings('ssß'));

	pg_assert_same("(title LIKE '%weissgerber%' OR title LIKE '%weißgerber%')", ws_text_like_sql('title', 'weissgerber', ''));
	pg_assert_contains("LIKE '%weißgerber%'", pg_list_search_text_sql('title', 'weissgerber', ''));
	pg_assert_same(array('sql' => '(title LIKE ?)', 'params' => array('%muster%')), pg_list_search_where(array('muster'), array('title'), array(), ''), 'a word without them asks nothing more');
}

function test_law_office_hours_a_sharp_s_is_found_in_a_text_read()
{
	pg_assert_true(ws_search_holds('Gegner: Weißgerber & Söhne', 'weissgerber'));
	pg_assert_true(ws_search_holds('WEISSGERBER GmbH', 'Weißgerber'));
	pg_assert_true(!ws_search_holds('Weisgerber', 'weissgerber'), 'one s is another name');
	pg_assert_true(in_array('weißgerber', ws_search_marks('weissgerber'), true), 'marked as it is written there');
}

// ─── Next Monday ────────────────────────────────────────────────────────

// Typed on a Monday "next Monday" was that same day, with "next" left in the
// title (2027-03-15 is a Monday).
function test_law_office_hours_next_monday_is_not_today()
{
	foreach (array('next Monday', 'gelecek pazartesi', 'önümüzdeki pazartesi') as $words) {
		$task = ws_command_parse_task('Klage ' . $words, '2027-03-15');

		pg_assert_same('2027-03-22', $task['due_date'], $words);
		pg_assert_same('Klage', $task['title'], $words);
		pg_assert_same('2027-03-22', ws_command_postpone_due($words, '', '2027-03-15'), 'postponed to ' . $words);
	}

	pg_assert_same('2027-03-19', ws_command_parse_task('Klage next friday', '2027-03-15')['due_date'], 'the coming one');
	pg_assert_same('2027-03-15', ws_command_parse_task('Klage monday', '2027-03-15')['due_date'], 'a weekday alone counts today');
	pg_assert_same('Next steps', ws_command_parse_task('Next steps', '2027-03-15')['title']);
}
