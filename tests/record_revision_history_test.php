<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the History section of a collection item
 * (edit_submitted_form.php, includes/fn/record_revisions.php): a stored
 * revision read back, the field-by-field comparison with the current
 * values, what a restore brings back per field (a file whose record is gone
 * is not restored), the values handed to the edit form and the text shown
 * for a value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . "/helpers/source_reader.php");

function _record_revision_history_fields()
{
	return array(
		array('id' => '3', 'label' => 'Title', 'type' => 'text box'),
		array('id' => '4', 'label' => 'Tags', 'type' => 'check box'),
		array('id' => '5', 'label' => 'Note', 'type' => 'information'),
		array('id' => '7', 'label' => 'Image', 'type' => 'file upload'),
		array('id' => '8', 'label' => 'Signed', 'type' => 'signature'),
		array('id' => '9', 'label' => 'Body', 'type' => 'text area', 'wysiwyg' => '1'),
	);
}

// A stored row reads back as the values it was written from; anything else
// reads as no values.
function test_record_revision_history_decode()
{
	$values = array('3' => array('Title'), '7' => array(array('file_id' => 55)), '12' => array('b', 'a'));

	pg_assert_same($values, pg_record_revision_decode(pg_record_revision_json($values)));
	pg_assert_same(array(), pg_record_revision_decode('{}'), 'empty');
	pg_assert_same(array(), pg_record_revision_decode('not json'), 'broken');
	pg_assert_same(array(), pg_record_revision_decode('"text"'), 'not an object');
	pg_assert_same(array('3' => array('x')), pg_record_revision_decode('{"3":"x","0":["y"],"a":["z"]}'), 'a lone value becomes a list, bad ids go');
}

// One row per field in form order, information fields left out, changed
// fields marked.
function test_record_revision_history_compare()
{
	$revision = array('3' => array('Old title'), '4' => array('a', 'b'), '7' => array(array('file_id' => 55)));
	$current  = array('3' => array('New title'), '4' => array('a', 'b'), '9' => array('<p>Text</p>'), '7' => array(array('file_id' => 55)));

	$rows = pg_record_revision_compare(_record_revision_history_fields(), $revision, $current);

	pg_assert_same(array('3', '4', '7', '8', '9'), array_map(function ($row) { return $row['field_id']; }, $rows));
	pg_assert_same(array(true, false, false, false, true), array_map(function ($row) { return $row['changed']; }, $rows));
	pg_assert_same(array('Old title'), $rows[0]['revision']);
	pg_assert_same(array('New title'), $rows[0]['current']);
	pg_assert_same(array(), $rows[4]['revision'], 'no value in the revision');
	pg_assert_same('Body', $rows[4]['label']);
	pg_assert_same(array(false, false, false, false, true), array_map(function ($row) { return $row['rich']; }, $rows), 'only a rich-text area is rich');
}

// What a restore does with each field: values come back, a file comes back
// only when its record still exists, a signature is never redrawn.
function test_record_revision_history_restore_plan()
{
	$revision = array('3' => array('Old'), '7' => array(array('file_id' => 55)), '8' => array(array('file_id' => 60)));
	$current  = array('3' => array('New'), '7' => array(array('file_id' => 70)), '8' => array(array('file_id' => 61)));
	$fields   = _record_revision_history_fields();

	pg_assert_same(
		array('3' => 'value', '4' => 'value', '7' => 'file', '8' => 'kept', '9' => 'value'),
		pg_record_revision_restore_plan($fields, $revision, $current, array(55, 70)));

	pg_assert_same('gone', pg_record_revision_restore_plan($fields, $revision, $current, array(70))['7'], 'file deleted since');

	$same = array('7' => array(array('file_id' => 55)), '8' => array(array('file_id' => 60)));
	pg_assert_same('unchanged', pg_record_revision_restore_plan($fields, $same, $same, array(55))['7'], 'same file');
	pg_assert_same('unchanged', pg_record_revision_restore_plan($fields, $same, $same, array())['8'], 'same signature');

	pg_assert_same('kept', pg_record_revision_restore_plan($fields, array(), $current, array(70))['7'], 'no file in the revision: the current one stays');
	pg_assert_same('unchanged', pg_record_revision_restore_plan($fields, array(), array(), array())['7'], 'no file on either side');
}

// The edit form takes one value as text and several as a list; a field the
// revision has no value for is emptied.
function test_record_revision_history_form_value()
{
	pg_assert_same('', pg_record_revision_form_value(array()));
	pg_assert_same('x', pg_record_revision_form_value(array('x')));
	pg_assert_same(array('a', 'b'), pg_record_revision_form_value(array('a', 'b')));
	pg_assert_same('', pg_record_revision_form_value(array(array('file_id' => 5))), 'a file is no form value');
}

// The text shown for a value: tags dropped, several values joined, a file
// by its name, long text cut.
function test_record_revision_history_value_text()
{
	pg_assert_same('', pg_record_revision_value_text(array(), array()));
	pg_assert_same('Hello world', pg_record_revision_value_text(array("<p>Hello</p>\n<p>world</p>"), array(), true));
	pg_assert_same('Tom &amp; Jerry', pg_record_revision_value_text(array('<p>Tom &amp;amp; Jerry</p>'), array(), true), 'rich text: tags dropped, entities read');

	// A plain value is text, not HTML: an address in angle brackets or a
	// comparison stays whole, so two values that differ there do not both
	// read as "Ali".
	pg_assert_same('Ali <ali@example.com>', pg_record_revision_value_text(array('Ali <ali@example.com>'), array()));
	pg_assert_same('3<5 and 6>2', pg_record_revision_value_text(array('3<5 and 6>2'), array()));
	pg_assert_same('Tom &amp; Jerry', pg_record_revision_value_text(array('Tom &amp; Jerry'), array()), 'entities stay as typed');
	pg_assert_same('a b', pg_record_revision_value_text(array("a\n  b"), array()), 'white space folded');
	pg_assert_same('a, b', pg_record_revision_value_text(array('a', 'b'), array()));
	pg_assert_same('photo.jpg', pg_record_revision_value_text(array(array('file_id' => 55)), array(55 => 'photo.jpg')));
	pg_assert_same('#56', pg_record_revision_value_text(array(array('file_id' => 56)), array(55 => 'photo.jpg')), 'file gone');

	$text = pg_record_revision_value_text(array(str_repeat('ç', 400)), array());
	pg_assert_same(301, mb_strlen($text), 'cut at 300 characters and an ellipsis');
}

// The answers a revision holds for fields the form no longer has are counted,
// so the loaded form says they do not come back.
function test_record_revision_history_removed_fields()
{
	$fields = _record_revision_history_fields();
	$values = array('3' => array('Old'), '77' => array('red'), '78' => array(array('file_id' => 9)));

	pg_assert_same(2, pg_record_revision_removed_fields($fields, $values));
	pg_assert_same(0, pg_record_revision_removed_fields($fields, array('3' => array('Old'))));
	pg_assert_same(0, pg_record_revision_removed_fields($fields, array('77' => array())), 'no answer, nothing lost');
}

// History shows fifty revisions at a time; the older ones it keeps are
// reached from the end of the list.
function test_record_revision_history_older_pages()
{
	$rows = array();

	for ($no = 80; $no > 29; $no--) {
		$rows[] = array('revision_no' => (string) $no);
	}

	$page = pg_record_revision_history_page($rows, 0);
	pg_assert_same(50, count($page['rows']));
	pg_assert_same(31, $page['older'], 'the next page is below the last row shown');
	pg_assert_same(false, $page['newest']);

	$last = pg_record_revision_history_page(array(array('revision_no' => '30')), 31);
	pg_assert_same(0, $last['older'], 'nothing older');
	pg_assert_same(true, $last['newest'], 'the way back to the newest');
}

function test_record_revision_excerpts_show_what_differs()
{
	$body = str_repeat('Çok uzun bir haber metni. ', 60);
	list($old, $new) = pg_record_revision_excerpts($body . '9:30 Buses', $body . '9:31 Cranes');

	pg_assert_contains('9:30 Buses', $old, 'a line added at the end');
	pg_assert_contains('9:31 Cranes', $new, 'on both sides');
	pg_assert_true((strpos($old, '…') === 0) && (mb_strlen($old) < 120), 'without the text both have');

	list($old, $new) = pg_record_revision_excerpts($body . 'ş' . $body, $body . 'ş' . 'ğ' . $body);
	pg_assert_true(mb_check_encoding($old . $new, 'UTF-8'), 'whole characters');
	pg_assert_contains('ğ', $new, 'a change in the middle');
	pg_assert_true(mb_substr($new, -1) === '…', 'cut after it');

	list($old, $new) = pg_record_revision_excerpts('ç' . $body, 'ğ' . $body);
	pg_assert_true((mb_substr($old, 0, 1) === 'ç') && (mb_substr($new, 0, 1) === 'ğ'), 'letters that share a byte');

	pg_assert_same(array('a', 'b'), pg_record_revision_excerpts('a', 'b'), 'short texts whole');
	pg_assert_same(1001, mb_strlen(pg_record_revision_excerpts('', $body)[1]), 'an emptied one: no more than a thousand characters');
	pg_assert_same(301, mb_strlen(pg_record_revision_excerpts($body, $body)[0]), 'the same text: its start');
}

// A browser sends a text area's lines apart with CR LF; an answer written by
// a template, an import or the API keeps LF alone. The two are the same text.
function test_record_revision_history_line_ends_are_no_change()
{
	$fields = array(array('id' => 4, 'label' => 'Body', 'type' => 'text area', 'wysiwyg' => 0));
	$rows   = pg_record_revision_compare($fields, array('4' => array("One\nTwo")), array('4' => array("One\r\nTwo")));

	pg_assert_same(false, $rows[0]['changed'], 'the same lines');

	$rows = pg_record_revision_compare($fields, array('4' => array("One\nTwo")), array('4' => array("One\r\n\r\nTwo")));

	pg_assert_same(true, $rows[0]['changed'], 'a line more');

	$lf   = pg_record_revision_json(array('4' => array("One\nTwo"), '7' => array(array('file_id' => 5))));
	$crlf = pg_record_revision_json(array('4' => array("One\r\nTwo"), '7' => array(array('file_id' => 5))));

	pg_assert_same(pg_record_revision_state_hash($lf, 'one'), pg_record_revision_state_hash($crlf, 'one'), 'a save that changes only the line ends');
	pg_assert_true(pg_record_revision_state_hash($lf, 'one') !== pg_record_revision_state_hash($crlf, 'two'), 'the address name counts');

	$after = pg_test_function_source('pg_record_revision_after');
	pg_assert_same(3, substr_count($after, 'pg_record_revision_state_hash('), 'the newest row, the state before and after are told apart by it');
}
