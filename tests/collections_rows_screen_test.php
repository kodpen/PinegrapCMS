<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a collection's rows field on the panel's record screens
 * (includes/fn/collection_rows.php): a required rows field asks for one row
 * from the rows the record will hold, not from the field's own posted value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_collections_rows_screen_refusal_counts_the_rows_kept()
{
	$row = array(array('code' => '', 'values' => array()));

	pg_assert_same('', pg_coll_rows_screen_refusal($row, array(), true, true, 'Steps'), 'a new row fills a required field');
	pg_assert_same('', pg_coll_rows_screen_refusal(null, array('a1'), true, true, 'Steps'), 'a list not sent keeps the stored rows');
	pg_assert_contains('at least one row', pg_coll_rows_screen_refusal(array(), array('a1'), true, true, 'Steps'), 'every row removed');
	pg_assert_contains('at least one row', pg_coll_rows_screen_refusal(null, array(), true, true, 'Steps'), 'no list and no stored row');
	pg_assert_same('', pg_coll_rows_screen_refusal(array(), array(), true, false, 'Steps'), 'saved for later asks no row');
	pg_assert_same('', pg_coll_rows_screen_refusal(array(), array(), false, true, 'Steps'), 'an optional field may stay empty');
}

// A row's text box or plain text area keeps its field's Maximum length and
// validation pattern, as the record's own field does on the site form and on
// the record screens; a value stored before the rule came stays.
function test_collections_rows_check_row_length_and_pattern()
{
	$fields = array(
		array('id' => 61, 'name' => 'code', 'label' => 'Code', 'type' => 'text box', 'required' => 0, 'wysiwyg' => 0,
			'multiple' => 0, 'collection_kind' => '', 'options' => array(), 'maxlength' => 4, 'validation_regex' => '[A-Z]+', 'validation_message' => ''),
		array('id' => 62, 'name' => 'note', 'label' => 'Note & more', 'type' => 'text area', 'required' => 0, 'wysiwyg' => 0,
			'multiple' => 0, 'collection_kind' => '', 'options' => array(), 'maxlength' => 3, 'validation_regex' => '', 'validation_message' => ''),
	);

	$check = pg_coll_rows_check_row($fields, array(61 => 'ABCDE', 62 => 'long'), true, true);
	pg_assert_same(array(61, 62), array_keys($check['errors']), 'over the maximum length');
	pg_assert_contains('Note & more', $check['errors'][62], 'the label as text');

	$check = pg_coll_rows_check_row($fields, array(61 => 'ab', 62 => ''), true, true);
	pg_assert_same(array(61), array_keys($check['errors']), 'outside the pattern');

	$fields[0]['validation_message'] = 'Capitals only';
	$check = pg_coll_rows_check_row($fields, array(61 => 'ab'), true, true);
	pg_assert_same('Capitals only', $check['errors'][61], 'the designer\'s own message');

	$check = pg_coll_rows_check_row($fields, array(61 => 'ABC', 62 => 'abc'), true, true);
	pg_assert_same(array(), $check['errors']);

	$check = pg_coll_rows_check_row($fields, array(61 => 'old value', 62 => 'kept long'), true, false, array(61 => 'old value', 62 => array('kept long')));
	pg_assert_same(array(), $check['errors'], 'an existing row keeps what was stored before the rule');
	$check = pg_coll_rows_check_row($fields, array(61 => 'new value'), true, false, array(61 => 'old value'));
	pg_assert_same(array(61), array_keys($check['errors']), 'a changed value is checked');
}

function test_collections_rows_check_passes_the_kept_values()
{
	$fields = array(
		array('id' => 61, 'name' => 'code', 'label' => 'Code', 'type' => 'text box', 'required' => 0, 'wysiwyg' => 0,
			'multiple' => 0, 'collection_kind' => '', 'options' => array(), 'maxlength' => 4, 'validation_regex' => '', 'validation_message' => ''),
	);
	$spec = array('ok' => true, 'page_id' => 40, 'fields' => $fields, 'others' => array());
	$posted = array(array('code' => 'a1', 'values' => array('61' => 'stored long')), array('code' => '', 'values' => array('61' => 'too long')));

	$check = pg_coll_rows_check($spec, 'a1', $posted, true, array('a1' => array(61 => 'stored long')));
	pg_assert_same(1, count($check['errors']), 'only the new row is refused');
	pg_assert_same(1, $check['errors'][0]['row']);
}

// A row whose check box group is empty is stored with no value row for it;
// the empty list the editor posts for it is no change, so saving the parent
// does not write the row again (its Last modified stays).
function test_collections_rows_same_values()
{
	pg_assert_true(pg_coll_rows_same_values(array(), array()), 'nothing stored, nothing posted');
	pg_assert_true(pg_coll_rows_same_values(array(''), array()), 'an empty row and an empty list');
	pg_assert_true(pg_coll_rows_same_values(array(), array('')), 'no row and an empty text');
	pg_assert_true(pg_coll_rows_same_values(array('a', 'b'), array('a', 'b')));
	pg_assert_true(!pg_coll_rows_same_values(array('a'), array('a', 'b')), 'a box ticked');
	pg_assert_true(!pg_coll_rows_same_values(array('a'), array()), 'a box cleared');
	pg_assert_true(!pg_coll_rows_same_values(array('b', 'a'), array('a', 'b')), 'the stored order counts');
	pg_assert_true(pg_coll_rows_same_values('x', array('x')), 'one value or a list of one');
}
