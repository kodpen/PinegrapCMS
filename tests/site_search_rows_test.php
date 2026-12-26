<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rows of a record in its site search entry
 * (includes/fn/site_search_rows.php): the entry holds what the record's page
 * shows a visitor of them and nothing else, a changed or deleted row makes
 * its record due, and a page in another language finds a record by a row's
 * translation only where the row is shown.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/search.php');

function _search_rows_node($token, $props = array())
{
	return array('type' => 'semantic', 'props' => $props + array('tag' => 'span', '_bindings' => array('text' => $token)), 'children' => array());
}

/** What tests/helpers/site_search_rows_run.php answers; null without pdo_sqlite. */
function _search_rows_run(array $input)
{
	$input += array('index' => true, 'cfg' => array(), 'row' => array(_search_rows_node('name'), _search_rows_node('amount')), 'draw' => array(), 'do' => array());
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/site_search_rows_run.php'), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], json_encode($input));
	fclose($pipes[0]);
	$out = (string) stream_get_contents($pipes[1]);
	$errors = (string) stream_get_contents($pipes[2]);
	proc_close($process);
	$answer = json_decode($out, true);
	pg_assert_true(is_array($answer), substr($out . $errors, 0, 600));

	return isset($answer['skipped']) ? null : $answer;
}

function _search_rows_row($name, $state = 'live', $note = '')
{
	return array('name' => $name, 'amount' => '20 g', 'state' => $state, 'note' => $note);
}

// 320 recipes: 31 name saffron in a row, one in a row its page hides.
function test_search_rows_find_the_recipes_that_name_saffron()
{
	$records = array();

	for ($i = 1; $i <= 320; $i++) {
		$rows = array(_search_rows_row('flour'), _search_rows_row('salt'));

		if (($i % 10 === 0) && ($i <= 310)) {
			$rows[] = _search_rows_row('saffron threads');
		} elseif ($i === 7) {
			$rows[] = _search_rows_row('saffron threads', 'withdrawn');
		}

		$records['RECIPE' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)] = $rows;
	}

	$answer = _search_rows_run(array('records' => $records));

	if ($answer === null) {
		return;
	}

	$found = array_keys(array_filter($answer['text'], function ($text) {
		return strpos($text, 'saffron') !== false;
	}));
	pg_assert_same(31, count($found));
	pg_assert_false(in_array('RECIPE0007', $found, true), 'the page hides its row');
	pg_assert_contains('flour', $answer['text']['RECIPE0007'], 'and shows its others');
}

// Every row the pages of the list lead to is in the entry, none past the
// list's own limit.
function test_search_rows_take_every_page_of_the_list()
{
	$records = array('RECIPE0001' => array_map('_search_rows_row', array('one', 'two', 'three', 'four', 'five')));
	$answer = _search_rows_run(array('records' => $records, 'cfg' => array('items_per_page' => 2)));

	if ($answer === null) {
		return;
	}

	pg_assert_same('one 20 g two 20 g three 20 g four 20 g five 20 g', $answer['text']['RECIPE0001']);

	$answer = _search_rows_run(array('records' => $records, 'cfg' => array('items_per_page' => 2, 'max_results' => 3)));
	pg_assert_same('one 20 g two 20 g three 20 g', $answer['text']['RECIPE0001'], 'the list shows three');
}

function test_search_rows_leave_out_what_a_visitor_cannot_read()
{
	$records = array('RECIPE0001' => array(_search_rows_row('flour', 'live', 'cheap supplier')), 'RECIPE0002' => array());
	$answer = _search_rows_run(array('records' => $records, 'cfg' => array('viewer_filter' => true)));

	if ($answer === null) {
		return;
	}

	pg_assert_same('', $answer['text']['RECIPE0001'], 'a list of the viewer\'s own rows');

	$row = array(_search_rows_node('name'), _search_rows_node('note'), _search_rows_node('Office note'), _search_rows_node('office-note'));
	$answer = _search_rows_run(array('records' => $records, 'row' => $row));
	pg_assert_same('flour', $answer['text']['RECIPE0001'], 'a field for office use only, by its name and its label');
	pg_assert_same('', $answer['text']['RECIPE0002'], 'the words of an empty list are no text of the record');
	pg_assert_contains('No ingredients', _search_rows_run(array('records' => $records, 'index' => false))['text']['RECIPE0002'], 'the page still says them');
}

// A part shown only when an office field is empty stays hidden: the field is
// not printed, but its condition still reads it.
function test_search_rows_condition_on_an_office_field_holds()
{
	$when = array('tag' => 'span', '_bindings' => array('text' => 'amount', 'show_if' => 'note'), '_bindParams' => array('show_if' => array('op' => 'empty')));
	$input = array('records' => array('RECIPE0001' => array(_search_rows_row('flour', 'live', 'hidden for now'), _search_rows_row('salt'))), 'row' => array(_search_rows_node('name'), _search_rows_node('amount', $when)));
	$answer = _search_rows_run($input);

	if ($answer === null) {
		return;
	}

	pg_assert_same('flour salt 20 g', $answer['text']['RECIPE0001']);
	pg_assert_same($answer, _search_rows_run(array('index' => false) + $input), 'as on the page');
}

// The record of a changed row is due, and so is the one a deleted row stood
// in; a row that stands in no list makes nothing due.
function test_search_rows_changed_and_deleted_make_the_record_due()
{
	$answer = _search_rows_run(array(
		'records' => array('RECIPE0001' => array(_search_rows_row('flour'), _search_rows_row('salt')), 'RECIPE0002' => array(_search_rows_row('nuts')), 'RECIPE0003' => array(_search_rows_row('oil'))),
		'draw'    => array('RECIPE0001'),
		'do'      => array(
			array('sql' => "INSERT INTO search_items (url, timestamp) VALUES ('recipe?r=RECIPE0001', 100), ('recipe?r=RECIPE0002', 200)"),
			array('sql' => "UPDATE forms SET last_modified_timestamp = 150 WHERE reference_code = 'ROW0000002'"),
			array('sql' => "UPDATE forms SET last_modified_timestamp = 170 WHERE reference_code = 'ROW0000001'"),
			array('deleted' => 'ROW0000003'),
			array('deleted' => 'ROW0000003'),
			array('deleted' => 'ROW0000099'),
		),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('RECIPE0001' => 170), $answer['changed'], 'once a record, with its newest row');
	pg_assert_same(array('RECIPE0002'), $answer['due'], 'the deleted row\'s record, once');
	pg_assert_same(array(), $answer['due_again'], 'and only for one run');
}

function test_search_rows_newer_time_counts()
{
	$forms = array(array('reference_code' => 'A', 'last_modified_timestamp' => '100'), array('reference_code' => 'B', 'last_modified_timestamp' => '300'));
	pg_assert_same(array(200, 300), array_column(pg_search_rows_dated($forms, array('A' => 200, 'B' => 200)), 'last_modified_timestamp'));

	$rows = array('recipe?r=A' => 150, 'recipe?r=B' => 400);
	pg_assert_same(array('A' => true), pg_search_index_delta_records($rows, array_column(pg_search_rows_dated($forms, array('A' => 200)), 'last_modified_timestamp', 'reference_code')));
}

function test_search_rows_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
	pg_assert_same(2, substr_count($source, 'pg_search_rows_dated(db_items('), 'records at ?r= and at their address names');
	pg_assert_contains('+ pg_search_rows_due(),', $source);

	$delete = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	$delete = substr($delete, strpos($delete, 'function pg_submitted_form_delete('));
	pg_assert_true(strpos($delete, '"DELETE FROM form_data') < strpos($delete, 'pg_search_rows_deleted('), 'its own lists are gone: rows deleted with it ask for nothing');

	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'site_search_rows.php'), 'loaded where it is needed');
	pg_assert_contains('pg_search_rows_translated($query, $fence, $live)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/translate.php'));
}

// A translation counts only when the text it was made from is in the entry,
// as whole words; the words may stand in several rows.
function test_search_rows_translation_counts_where_its_source_is_shown()
{
	$entry = "Zerde Kisa ozet\nsafran telleri 20 g\npirin\u{00E7} unu";
	$texts = array(
		array('source_text' => 'safran telleri', 'text' => 'saffron threads'),
		array('source_text' => "<p>pirin\u{00E7} unu</p>", 'text' => '<p>rice flour</p>'),
		array('source_text' => 'gizli not', 'text' => 'secret note'),
		array('source_text' => 'tel', 'text' => 'wire'),
	);
	$found = function ($query) use ($entry, $texts) {
		return pg_search_rows_entry_found($entry, $texts, pg_tr_search_words($query));
	};
	pg_assert_true($found('saffron'));
	pg_assert_true($found('saffron flour'));
	pg_assert_false($found('saffron sugar'), 'every word');
	pg_assert_false($found('secret'), 'a row the page hides');
	pg_assert_false($found('wire'), 'a part of a word');
	pg_assert_false(pg_search_rows_entry_holds($entry, ''));
}

// On the page in English: the recipe whose rows hold every word, though more
// than a hundred others hold one of them; not one whose row its page hides,
// nor where the page prints its rows untranslated.
function test_search_rows_found_by_their_translation()
{
	$records = array();

	for ($i = 1; $i <= 130; $i++) {
		$records['RECIPE' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)] = array(_search_rows_row('tuz'));
	}

	$records['RECIPE0129'][] = _search_rows_row('safran telleri');
	$records['RECIPE0130'][] = _search_rows_row('safran telleri', 'withdrawn');
	$input = array(
		'records' => $records,
		'draw'    => array('RECIPE0001', 'RECIPE0129', 'RECIPE0130'),
		'cfg'     => array('translate_records' => 1),
		'words'   => array('tuz' => 'salt', 'safran telleri' => 'saffron threads', 'Recipe RECIPE0129' => 'Rice pudding'),
		'search'  => array('saffron', 'saffron salt', 'pudding saffron', 'saffron pepper'),
	);
	$answer = _search_rows_run($input);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('RECIPE0129'), $answer['found']['saffron']);
	pg_assert_same(array('RECIPE0129'), $answer['found']['saffron salt'], 'words in two rows');
	pg_assert_same(array(), $answer['found']['saffron pepper']);
	pg_assert_same(array(), $answer['found']['pudding saffron'], 'a title its entry does not hold');

	$answer = _search_rows_run(array('cfg' => array('translate_records' => 0)) + $input);
	pg_assert_same(array(), $answer['found']['saffron'], 'the page shows the rows as they are stored');
}
