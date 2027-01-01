<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that an address an erasure has once found shared stays
 * shared for the requests after it (pg_privacy_address_kept(),
 * includes/fn/privacy_people.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

/**
 * What tests/helpers/privacy_address_kept_run.php answers, null without
 * pdo_sqlite.
 */
function _privacy_address_kept_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_address_kept_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

function test_privacy_address_kept_the_next_request_asks()
{
	$got = _privacy_address_kept_run();

	if ($got === null) {
		return;
	}

	pg_assert_same('3', $got['first']['line']['left'], 'the line says how many');
	pg_assert_same(array($got['tokens']['home']), $got['first']['line']['marks'], 'and marks the address');
	pg_assert_same(false, strpos(json_encode($got['first']['line']), '@'), 'never the address');

	foreach (array('asked' => array(), 'by_id' => array(2), 'invented' => array()) as $how => $contacts) {
		pg_assert_same(array('Bora Kaya'), $got[$how]['names'], $how . ': who is left is listed');
		pg_assert_true($got[$how]['choose'], $how . ': asked again');
		pg_assert_same(array(1000, 3), array($got[$how]['at'], $got[$how]['was']), $how . ': the day and how many, the other name among them');
		pg_assert_same(array(), $got[$how]['orders'], $how . ': no record of the address');
		pg_assert_same($contacts, $got[$how]['contacts'], $how . ': no more than what it started from');
	}
}

function test_privacy_address_kept_takes_records_only_with_the_tick()
{
	$got = _privacy_address_kept_run();

	if ($got === null) {
		return;
	}

	foreach (array('not_ticked', 'by_id_not_ticked') as $how) {
		pg_assert_false($got[$how]['choose'], $how);
		pg_assert_same(array(array(13), 2), array($got[$how]['orders'], $got[$how]['left']), $how . ': the one with the name, the others counted');
	}

	pg_assert_same(array(2000, true), array($got['nobody']['at'], $got['nobody']['choose']), 'the newest erasure is named, also with no name left');
	pg_assert_same(array(11, 12), $got['third']['orders'], 'ticked: taken');
	pg_assert_false(isset($got['third']['line']['marks']) || isset($got['third']['line']['left']), 'nothing left, nothing added to the line');
	pg_assert_same(array(2000, true), array($got['after']['at'], $got['after']['choose']), 'the mark stays');
}

function test_privacy_address_kept_other_addresses()
{
	$got = _privacy_address_kept_run();

	if ($got === null) {
		return;
	}

	pg_assert_same(array(null, false, array(14)), array($got['solo']['names'], $got['solo']['choose'], $got['solo']['orders']), 'an address no erasure left records out for asks nothing');
	pg_assert_same($got['tokens']['deniz'], $got['deniz']['line']['person'], 'the first address as before');
	pg_assert_true(in_array($got['tokens']['flat'], $got['deniz']['line']['marks'], true), 'the second is marked');
	pg_assert_same(array(true, 4000), array($got['flat']['choose'], $got['flat']['at']), 'and found by it');
	pg_assert_same(array(1, true), array($got['filiz']['left'], $got['can']['choose']), 'a contact without a name is a record left out');
}

function test_privacy_address_marks()
{
	$key = 'k1';
	$a = pg_privacy_person_token('a@example.com', $key);
	$b = pg_privacy_person_token('b@example.com', $key);
	$emails = array('a@example.com', 'b@example.com');

	pg_assert_same(array(), pg_privacy_address_marks($emails, array(), array(), $key), 'nothing left out');
	pg_assert_same(array($b), pg_privacy_address_marks($emails, array(), array('b@example.com'), $key), 'the address of the records');
	pg_assert_same(array($a), pg_privacy_address_marks($emails, array(), array($a), $key), 'found by its token');
	pg_assert_same(array(), pg_privacy_address_marks($emails, array(), array('905551112233'), $key), 'a number is no address');
	pg_assert_same(array($b), pg_privacy_address_marks($emails, array('a@example.com'), array(''), $key), 'not known which: those not theirs alone');
	pg_assert_same(array($a, $b), pg_privacy_address_marks($emails, array(), array('á@example.com'), $key), 'written another way in the record');
	pg_assert_same(array(), pg_privacy_address_marks($emails, array(), array('a@example.com'), ''), 'no key, no mark');
}

function test_privacy_address_kept_query_and_lines()
{
	$a = str_repeat('a', 64);
	$b = str_repeat('b', 64);

	pg_assert_same('', pg_privacy_address_kept_query(array()), 'no mark, no query');
	pg_assert_same('', pg_privacy_address_kept_query(array("x' OR 1=1")), 'nothing but a mark');
	$query = pg_privacy_address_kept_query(array($a));
	pg_assert_contains("(entity_type = 'person') AND (entity_id = 0) AND (action IN ('erase', 'leave'))", $query, 'by the index on type, id and time');
	pg_assert_contains('ORDER BY created_at DESC', $query);

	$lines = array(
		array('created_at' => '9', 'after_json' => '{"person":"' . $a . '"}'),
		array('created_at' => '8', 'action' => 'leave', 'after_json' => '{"left":"3","marks":["' . $b . '"]}'),
		array('created_at' => '7', 'after_json' => '{"left":"5","marks":["' . $a . '","' . $b . '"]}'),
		array('created_at' => '6', 'after_json' => null),
	);
	pg_assert_same(array('emails' => array('a@x.com'), 'at' => 7, 'by' => 'erase', 'left' => 5), pg_privacy_address_kept_from(array($a => 'a@x.com'), $lines), 'a line of the person without marks says nothing');
	pg_assert_same(array('emails' => array('b@x.com', 'a@x.com'), 'at' => 8, 'by' => 'leave', 'left' => 3), pg_privacy_address_kept_from(array($a => 'a@x.com', $b => 'b@x.com'), $lines), 'the newest is named, every address kept');
	pg_assert_same(array('a@x.com'), pg_privacy_address_kept_from(array($a => 'a@x.com', $b => 'a@x.com'), $lines)['emails'], 'two marks of an address, named once');
	pg_assert_same(null, pg_privacy_address_kept_from(array($a => 'a@x.com'), array()));
}

// The line reaches the trail with its marks: no key name masks them.
function test_privacy_address_kept_line_is_not_masked()
{
	$mark = str_repeat('c', 64);
	$scope = array('tokens' => array($mark), 'user_ids' => array(), 'contact_ids' => array(4));
	$row = pg_audit_row('erase', 'person', 0, array(), pg_privacy_erase_audit_entry($scope, array(), 2, array($mark)));
	$kept = pg_privacy_address_kept_from(array($mark => 'a@x.com'), array($row));

	pg_assert_same(array(array('a@x.com'), 2), array($kept['emails'], $kept['left']));
	pg_assert_false(isset(pg_privacy_erase_audit_entry($scope, array(), 2)['left']), 'no shared address, the line as before');
	pg_assert_same(false, strpos(pg_test_function_source('pg_privacy_export_audit_entry'), 'marks'), 'the export\'s line gains nothing');
}

// Never ticked by itself, and the line beside the tick names the erasure.
function test_privacy_address_kept_fields()
{
	$people = array('people' => array('n1' => array('name' => 'Bora', 'contact_ids' => array(2), 'user_ids' => array())), 'nameless_ids' => array(), 'kept' => array('emails' => array('a@x.com'), 'at' => 1000000000, 'by' => 'erase', 'left' => 2));
	$html = pg_privacy_people_fields($people, null, false);

	pg_assert_contains(h(pg_privacy_address_kept_text($people['kept'])), $html);
	pg_assert_contains('2001', pg_privacy_address_kept_text($people['kept']), 'the day');
	pg_assert_same(false, strpos($html, ' checked'), 'nothing is ticked');
	pg_assert_true(pg_privacy_address_kept_text(array('left' => 1) + $people['kept']) !== pg_privacy_address_kept_text($people['kept']), 'one record');
	pg_assert_same(false, strpos(pg_privacy_people_fields(array('kept' => null) + $people, null, false), '2001'));

	// A contact that stopped carrying the address is no erasure.
	$left = array('by' => 'leave', 'left' => 0) + $people['kept'];
	$html = pg_privacy_people_fields(array('kept' => $left) + $people, null, false);
	pg_assert_contains('2001', pg_privacy_address_kept_text($left), 'the day');
	pg_assert_same(false, stripos(html_entity_decode($html), 'erasure'), 'no erasure is named');
}

// The erasure screen and the inventory say the same of the mark.
function test_privacy_address_kept_is_said()
{
	$note = pg_privacy_inventory()['audit_log']['note'];
	pg_assert_contains("lang('" . $note . "')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/privacy_erase.php'));
	$rows = pg_privacy_centre_rows(array('audit_log' => pg_privacy_inventory()['audit_log']), array(), array(), 'strval');
	pg_assert_contains($note, $rows[0]['purpose']);
}
