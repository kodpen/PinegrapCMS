<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Submitted Form saved from a screen opened earlier: a field nobody
 * touched keeps what a colleague stored meanwhile, a changed one is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');

function pg_test_opened_earlier_field($type, $extra = array())
{
	return $extra + array('id' => '7', 'type' => $type, 'wysiwyg' => '0', 'multiple' => '0');
}

// Whether the save keeps the stored answer: posted, as opened, stored now.
function pg_test_opened_earlier_keeps($field, $posted, $opened, $stored)
{
	return pg_submitted_form_keeps_stored($field, $posted, pg_submitted_form_was_value($opened), $stored);
}

function test_submitted_form_opened_earlier_keeps_the_date()
{
	$date = pg_test_opened_earlier_field('date');
	$shown = function ($iso) {
		return prepare_form_data_for_output($iso, 'date', false);
	};

	pg_assert_true(pg_test_opened_earlier_keeps($date, $shown('2026-12-20'), $shown('2026-12-20'), $shown('2027-01-20')), 'moved by a colleague, untouched here');
	pg_assert_true(!pg_test_opened_earlier_keeps($date, $shown('2027-02-03'), $shown('2026-12-20'), $shown('2027-01-20')), 'changed by both: the last save is written');
	pg_assert_true(!pg_test_opened_earlier_keeps($date, '', $shown('2026-12-20'), $shown('2027-01-20')), 'emptied here');
	pg_assert_true(!pg_test_opened_earlier_keeps($date, $shown('2027-02-03'), $shown('2026-12-20'), $shown('2026-12-20')), 'changed here alone');
	pg_assert_true(pg_test_opened_earlier_keeps($date, '', '', $shown('2027-01-20')), 'given a date meanwhile');
	pg_assert_true(pg_test_opened_earlier_keeps($date, '2026-12-20', $shown('2026-12-20'), $shown('2027-01-20')), 'the same day written another way');
	pg_assert_true(!pg_test_opened_earlier_keeps($date, 'soon', $shown('2026-12-20'), $shown('2027-01-20')), 'no date: refused by its check, not kept');
}

function test_submitted_form_opened_earlier_keeps_the_choice()
{
	$status = pg_test_opened_earlier_field('pick list');
	$live = 'Live on the site';

	pg_assert_true(pg_test_opened_earlier_keeps($status, $live, $live, 'Waiting for review'), 'moved by a colleague, untouched here');
	pg_assert_true(!pg_test_opened_earlier_keeps($status, 'Draft', $live, 'Waiting for review'), 'changed by both');
	pg_assert_true(!pg_test_opened_earlier_keeps($status, '', $live, 'Waiting for review'), 'emptied here');

	$radio = pg_test_opened_earlier_field('radio button');
	pg_assert_true(pg_test_opened_earlier_keeps($radio, null, '', 'Yes'), 'a radio group without a choice posts nothing');

	$boxes = pg_test_opened_earlier_field('check box', array('multiple' => '1'));
	pg_assert_true(pg_test_opened_earlier_keeps($boxes, array('A', 'B'), array('B', 'A'), array('A', 'B', 'C')), 'the order of the boxes does not count');
	pg_assert_true(pg_test_opened_earlier_keeps($boxes, '', '', array('A')), 'ticked by a colleague');
	pg_assert_true(!pg_test_opened_earlier_keeps($boxes, '', array('A', 'B'), array('A')), 'every box unticked here');
	pg_assert_true(!pg_test_opened_earlier_keeps($boxes, array('A'), array('A', 'B'), array('A', 'B', 'C')), 'one box unticked here');
}

function test_submitted_form_opened_earlier_keeps_the_texts()
{
	$text = pg_test_opened_earlier_field('text area');

	pg_assert_true(pg_test_opened_earlier_keeps($text, "One\r\ntwo", "One\ntwo\n", 'Three'), 'line breaks and outer space as a browser posts them');
	pg_assert_true(!pg_test_opened_earlier_keeps($text, '', 'One', 'Two'), 'emptied here');
	pg_assert_true(!pg_test_opened_earlier_keeps(pg_test_opened_earlier_field('text box'), '0', '', '5'), '0 is an answer, not an empty box');

	$rich = pg_test_opened_earlier_field('text area', array('wysiwyg' => '1'));
	pg_assert_true(pg_test_opened_earlier_keeps($rich, "<p>One<br />\r\ntwo</p>\r\n", "<p>One<br />\ntwo</p>\n", '<p>Three</p>'), 'as the editor posts it untouched');
	pg_assert_true(!pg_test_opened_earlier_keeps($rich, '<p>Mine</p>', '<p>One</p>', '<p>Three</p>'));
}

function test_submitted_form_opened_earlier_without_the_field_saves_as_before()
{
	$status = pg_test_opened_earlier_field('pick list');

	foreach (array(null, '', 'Live', array('Live'), '{"a":"Live"}') as $was) {
		pg_assert_true(!pg_submitted_form_keeps_stored($status, 'Live', $was, 'Draft'), 'not a value the screen wrote: ' . json_encode($was));
	}
}

// A staff field the submission has no row for is drawn with its default.
function test_submitted_form_opened_earlier_default_answer()
{
	$options = array(
		array('value' => 'New', 'default_selected' => '0'),
		array('value' => 'Open', 'default_selected' => '1'),
	);

	pg_assert_same(array('Open'), pg_submitted_form_default_answer(pg_test_opened_earlier_field('pick list'), $options));
	pg_assert_same(array('New'), pg_submitted_form_default_answer(pg_test_opened_earlier_field('pick list'), array($options[0])), 'the browser chooses the first');
	pg_assert_same(array(), pg_submitted_form_default_answer(pg_test_opened_earlier_field('check box'), array($options[0])));
	pg_assert_same(array('New', 'Open'), pg_submitted_form_default_answer(pg_test_opened_earlier_field('check box', array('default_value' => 'New')), $options));
	pg_assert_same(array('New'), pg_submitted_form_default_answer(pg_test_opened_earlier_field('radio button', array('default_value' => 'New')), $options), 'one radio button');
	pg_assert_same(array('x'), pg_submitted_form_default_answer(pg_test_opened_earlier_field('text box', array('default_value' => 'x')), array()));
}

function test_submitted_form_opened_earlier_keeps_the_rows()
{
	$row = function ($code, $name) {
		return array('code' => $code, 'values' => array('12' => $name, '13' => array('A')));
	};
	$opened = array($row('R1', 'One'));
	$added = array($row('R1', 'One'), $row('R2', 'Two'));

	pg_assert_true(pg_coll_rows_keeps_stored($opened, $opened, $added), 'a row added by a colleague is not deleted');
	pg_assert_true(pg_coll_rows_keeps_stored($added, $added, $opened), 'a removed one does not come back');
	pg_assert_true(!pg_coll_rows_keeps_stored(array($row('R1', 'Mine')), $opened, $added), 'changed here: written');
	pg_assert_true(!pg_coll_rows_keeps_stored(array(), $opened, $added), 'emptied here');
	pg_assert_true(!pg_coll_rows_keeps_stored($opened, $opened, $opened), 'nothing changed meanwhile');
	pg_assert_true(!pg_coll_rows_keeps_stored($opened, null, $added), 'a form without the "_was" field');
}

function test_submitted_form_opened_earlier_is_wired_into_the_screen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('pg_submitted_form_was_fields($liveform,', $source, 'the form posts what it opened with');

	$assign = strpos($source, "'_was', pg_submitted_form_was_value(");
	pg_assert_true(($assign !== false) && ($assign < strpos($source, 'pg_record_revision_load($liveform')), 'read before a revision is loaded over the values');

	$keep = strpos($source, 'pg_submitted_form_keep_stored(');
	pg_assert_true(($keep !== false) && ($keep < strpos($source, '$liveform->validate_required_field(')), 'kept before the checks');
	pg_assert_true(strpos($source, 'pg_coll_rows_screen_keep(') < strpos($source, 'pg_coll_rows_screen_check('), 'the rows too');
	pg_assert_contains("array('id' => 'form_editor_username', 'type' => 'text box')", $source, 'and the form editor');
	pg_assert_contains('pg_submitted_form_was_editor_script()', $source, 'the rich text editors');
}
