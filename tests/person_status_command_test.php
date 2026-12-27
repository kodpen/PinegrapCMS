<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for /mystatus (/durumum): its entry, the words it reads in both
 * languages (kind, end word, a time, the note, clear), a time read in the
 * person's zone as the next time the clock reads it, the request handed to
 * the Status dialog's save, the answers and the gate
 * (includes/workspace/person_status_command.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/command_registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

function person_status_command_test_body($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/person_status_command.php');
	$start = strpos($source, 'function ' . $name . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// The entry: both names, the plan group, a live line, runs anywhere.
function test_person_status_command_entry()
{
	$entry = ws_command_registry()['mystatus'];

	pg_assert_same(array('durumum', 'mystatus'), $entry['names']);
	pg_assert_same('plan', $entry['group']);
	pg_assert_same('any', $entry['where']);
	pg_assert_same('ws_command_run_mystatus', $entry['runner']);
	pg_assert_same('ws_command_live_mystatus', $entry['live']);
	pg_assert_same('ws_command_gate_mystatus', $entry['gate']);
	pg_assert_same('run', $entry['api'], 'a dry run over the API never sets it');
	pg_assert_same('mystatus', ws_command_table()['durumum']);
	pg_assert_same('status', ws_command_table()['durum'], '/durum stays the task status command');
}

function test_person_status_command_reads_a_kind_an_end_and_a_note()
{
	$read = ws_person_status_command_read('busy 1h Writing the report');
	pg_assert_same('set', $read['action']);
	pg_assert_same('busy', $read['kind']);
	pg_assert_same('1h', $read['end']);
	pg_assert_same('Writing the report', $read['note']);

	$read = ws_person_status_command_read('Dışarıda bugün Müşteride');
	pg_assert_same(array('out', 'today', 'Müşteride'), array($read['kind'], $read['end'], $read['note']), 'Turkish words, capitals');

	$read = ws_person_status_command_read('uyuyor');
	pg_assert_same(array('set', 'sleeping', '', ''), array($read['action'], $read['kind'], $read['end'], $read['note']), 'no end: the kind\'s default');

	$read = ws_person_status_command_read('izinde sabah');
	pg_assert_same(array('leave', 'morning'), array($read['kind'], $read['end']));

	$read = ws_person_status_command_read('meşgul Toplantı notlarını yazıyorum');
	pg_assert_same(array('busy', '', 'Toplantı notlarını yazıyorum'), array($read['kind'], $read['end'], $read['note']), 'a note with no end word');
}

function test_person_status_command_reads_a_time()
{
	$read = ws_person_status_command_read('out 18:00 At the dentist');
	pg_assert_same(array('out', 'at', '18:00', 'At the dentist'), array($read['kind'], $read['end'], $read['clock'], $read['note']));

	$read = ws_person_status_command_read("dışarıda 9.30'a kadar Bankadayım");
	pg_assert_same(array('at', '09:30', 'Bankadayım'), array($read['end'], $read['clock'], $read['note']), 'a Turkish time with its suffix and kadar');

	// A phone's keyboard types the typographic apostrophe.
	$read = ws_person_status_command_read('dışarıda 18:00’e kadar Dişçideyim');
	pg_assert_same(array('at', '18:00', 'Dişçideyim'), array($read['end'], $read['clock'], $read['note']), 'a time with a typographic apostrophe');

	$read = ws_person_status_command_read('busy until 14:00');
	pg_assert_same(array('at', '14:00', ''), array($read['end'], $read['clock'], $read['note']), 'until before the time');

	$read = ws_person_status_command_read('busy 25:00');
	pg_assert_same(array('', '25:00'), array($read['end'], $read['note']), 'no time: kept in the note');
}

function test_person_status_command_reads_clear_show_and_unknown()
{
	pg_assert_same('show', ws_person_status_command_read('')['action']);
	pg_assert_same('show', ws_person_status_command_read('   ')['action']);
	pg_assert_same('clear', ws_person_status_command_read('clear')['action']);
	pg_assert_same('clear', ws_person_status_command_read('Temizle')['action']);
	pg_assert_same('clear', ws_person_status_command_read('sil')['action']);
	pg_assert_same('unknown', ws_person_status_command_read('lunch 1h')['action']);
}

// A typed time is the next time the person's clock reads it.
function test_person_status_command_time_in_the_person_zone()
{
	$zone = 'Europe/Istanbul';
	$now = (new DateTime('2026-11-28 10:00', new DateTimeZone($zone)))->getTimestamp();

	pg_assert_same((new DateTime('2026-11-28 18:00', new DateTimeZone($zone)))->getTimestamp(), ws_person_status_command_clock_until('18:00', $now, $zone), 'later today');
	pg_assert_same((new DateTime('2026-11-29 09:00', new DateTimeZone($zone)))->getTimestamp(), ws_person_status_command_clock_until('09:00', $now, $zone), 'gone by: tomorrow');
	pg_assert_same(0, ws_person_status_command_clock_until('nope', $now, $zone));
}

// The request is the Status dialog's: the save checks it the same way.
function test_person_status_command_request_goes_through_the_rule()
{
	$zone = 'Europe/Istanbul';
	$now = (new DateTime('2026-11-28 10:00', new DateTimeZone($zone)))->getTimestamp();
	$viewer = array('id' => 5, 'member' => true);

	$request = ws_person_status_command_request(ws_person_status_command_read('out 18:00 At the dentist'), $now, $zone);
	pg_assert_same('at', $request['end']);
	$check = pg_person_status_save_check($viewer, $request, $now, $zone);
	pg_assert_true($check['ok']);
	pg_assert_same(array('out', 'At the dentist'), array($check['value']['kind'], $check['value']['note']));
	pg_assert_same((new DateTime('2026-11-28 18:00', new DateTimeZone($zone)))->getTimestamp(), $check['value']['until']);

	$check = pg_person_status_save_check($viewer, ws_person_status_command_request(ws_person_status_command_read('busy'), $now, $zone), $now, $zone);
	pg_assert_same($now + 3600, $check['value']['until'], 'Busy takes its hour');

	$check = pg_person_status_save_check($viewer, ws_person_status_command_request(ws_person_status_command_read('clear'), $now, $zone), $now, $zone);
	pg_assert_true($check['ok'] && ($check['value'] === null), 'clear clears');

	$check = pg_person_status_save_check($viewer, ws_person_status_command_request(ws_person_status_command_read('busy ' . str_repeat('a', 81)), $now, $zone), $now, $zone);
	pg_assert_same('note', $check['field'], 'a note over the limit is refused');
}

function test_person_status_command_answers()
{
	$present = array('kind' => 'out', 'label' => 'Out of office', 'note' => 'At the dentist', 'until' => 1, 'until_words' => 'until 18:00 today', 'at' => 1);

	pg_assert_same('Out of office · until 18:00 today · “At the dentist”', ws_person_status_command_line($present));
	pg_assert_same('Busy', ws_person_status_command_line(array('label' => 'Busy', 'until_words' => '', 'note' => '')));

	pg_assert_contains('Now set: Out of office', ws_person_status_command_html($present, 'set'));
	pg_assert_contains('You have no status set.', ws_person_status_command_html(null, ''));
	pg_assert_contains('Your status is cleared.', ws_person_status_command_html(null, 'clear'));
	pg_assert_contains('&lt;b&gt;', ws_person_status_command_html(array('label' => 'Busy', 'until_words' => '', 'note' => '<b>'), ''), 'the note is escaped');
}

// Only a team member is offered it; the save is the dialog's, whose rule
// writes only the person's own; every answer is the writer's alone.
function test_person_status_command_gate_and_save()
{
	pg_assert_true(ws_command_gate_mystatus(null), 'listed without a person');
	pg_assert_false(ws_command_gate_mystatus(array('id' => 5, 'member' => false)), 'not for a non-member');

	$run = person_status_command_test_body('ws_command_run_mystatus');
	pg_assert_contains('ws_person_status_save($viewer,', $run);
	pg_assert_false(strpos($run, 'user_id') !== false, 'never names another person');
	pg_assert_contains("'type'          => 'ephemeral'", $run);
	pg_assert_contains("'person_status_set' => true", $run);
}
