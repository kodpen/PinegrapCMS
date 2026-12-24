<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two people change the same field of one record: the one who saves last is
 * told which field, who, and where the replaced text is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_meanwhile.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');

function pg_test_meanwhile_replaces($type, $posted, $opened, $stored)
{
	return pg_submitted_form_replaces_change(array('id' => '7', 'type' => $type), $posted, pg_submitted_form_opened_mark($opened), $stored);
}

function test_submitted_form_meanwhile_same_text_changed_twice()
{
	$opened = "9:00 The road is closed";

	pg_assert_true(pg_test_meanwhile_replaces('text area', $opened . "\r\n9:31 Two cranes", $opened, $opened . "\r\n9:30 Buses"), 'both added a line');
	pg_assert_false(pg_test_meanwhile_replaces('text area', $opened . "\r\n9:31 Two cranes", $opened, $opened), 'nobody else changed it');
	pg_assert_false(pg_test_meanwhile_replaces('text area', $opened . "\r\n9:30 Buses", $opened, $opened . "\n9:30 Buses"), 'both wrote the same');
	pg_assert_false(pg_test_meanwhile_replaces('text area', 'new', "a\nb", "a\r\nb "), 'a colleague\'s save of another field respelled the line breaks');
	pg_assert_true(pg_test_meanwhile_replaces('text area', '', $opened, $opened . ' again'), 'emptied over a change');
	pg_assert_true(pg_test_meanwhile_replaces('text area', 'mine', $opened, ''), 'written over an emptied one');
	pg_assert_true(pg_test_meanwhile_replaces('check box', array('A'), array('A', 'B'), array('B')), 'choices');
	pg_assert_false(pg_test_meanwhile_replaces('check box', array('A'), array('A', 'B'), array('B', 'A')), 'the same choices in another order');
}

function test_submitted_form_meanwhile_rich_text_spelled_by_the_editor()
{
	// The form opened with the stored text; the editor posts its own spelling.
	$stored = '<p>One<br>two</p>';

	pg_assert_false(pg_test_meanwhile_replaces('text area', "<p>One<br />\r\ntwo and three</p>", $stored, $stored), 'the editor\'s spelling is nobody\'s change');
	pg_assert_true(pg_test_meanwhile_replaces('text area', "<p>One<br />\r\ntwo and three</p>", $stored, '<p>Zero</p>'), 'a colleague\'s is');
}

function test_submitted_form_meanwhile_form_without_the_mark()
{
	foreach (array(null, '', array('x')) as $opened) {
		pg_assert_false(pg_submitted_form_replaces_change(array('type' => 'text box'), 'a', $opened, 'b'), 'says nothing');
	}
}

function test_submitted_form_meanwhile_who_and_which_revision()
{
	$row = function ($no, $text, $user, $name) {
		return array('revision_no' => $no, 'values_json' => json_encode(array('7' => array($text), '8' => array('x' . $no))), 'user_id' => $user, 'name' => $name);
	};
	// Newest first: mine; Ece only moved a date after Deniz wrote the line.
	$rows = array($row(5, 'mine', 1, 'Me'), $row(4, 'theirs', 3, 'Ece'), $row(3, 'theirs', 2, 'Deniz'), $row(2, 'opened', 1, 'Me'));

	pg_assert_same(array('revision_no' => 4, 'user_id' => 2, 'name' => 'Deniz'), pg_submitted_form_replaced_revision($rows, 7, array('theirs')), 'who wrote the text, not who saved last');
	pg_assert_same(array('revision_no' => 0, 'user_id' => 0, 'name' => ''), pg_submitted_form_replaced_revision($rows, 7, array('never recorded')), 'no revision holds it');
	pg_assert_same(array('revision_no' => 4, 'user_id' => 0, 'name' => ''), pg_submitted_form_replaced_revision(array_slice($rows, 0, 3), 7, array('theirs')), 'the oldest row read: who wrote it is not known');
}

function test_submitted_form_meanwhile_notice()
{
	$item = pg_submitted_form_replaced_item(array('id' => 7, 'label' => 'Article <b>text</b>', 'name' => 'body', 'wysiwyg' => 1), array('<p>9:30 Buses &amp; trams</p><p>End</p>'));
	pg_assert_same("9:30 Buses & trams\nEnd", $item['text'], 'read as text');

	$found = array('revision_no' => 4, 'user_id' => 2, 'name' => 'Deniz <i>');
	$url = '/site/pinegrap/edit_submitted_form.php?id=12';
	$staff = pg_submitted_form_replaced_notice($item, $found, 1, true, $url);
	pg_assert_contains('Article &lt;b&gt;text&lt;/b&gt;', $staff, 'the field, escaped');
	pg_assert_contains('Deniz &lt;i&gt;', $staff, 'the colleague, escaped');
	pg_assert_contains('href="/site/pinegrap/edit_submitted_form.php?id=12&amp;compare=4#history"', $staff, 'the revision beside the text of now');

	$own = pg_submitted_form_replaced_notice($item, $found, 2, true, $url);
	pg_assert_false(strpos($own, 'Deniz') !== false, 'two windows of one person name nobody');

	$plain = pg_submitted_form_replaced_notice($item, array('revision_no' => 0, 'user_id' => 0, 'name' => ''), 1, true, $url);
	pg_assert_contains('9:30 Buses &amp; trams<br />', $plain, 'no revision: the replaced text itself');
	pg_assert_false(strpos($plain, '#history') !== false, 'and no link to an empty History');

	$visitor = pg_submitted_form_replaced_notice($item, $found, 9, false, $url);
	pg_assert_false(strpos($visitor, 'Deniz') !== false, 'a visitor reads no name');
	pg_assert_false(strpos($visitor, 'Buses') !== false, 'nor the text');
	pg_assert_false(strpos($visitor, 'href') !== false, 'nor a panel address');
}

function test_submitted_form_meanwhile_file()
{
	$item = pg_submitted_form_replaced_item(array('id' => 7, 'label' => 'Cover', 'name' => 'cover'), array(array('file_id' => 31)), 'file', 'crane.jpg');
	$said = pg_submitted_form_replaced_notice($item, array('revision_no' => 4, 'user_id' => 2, 'name' => 'Deniz'), 1, true, '/x');

	pg_assert_contains('crane.jpg', $said, 'the file that went');
	pg_assert_false(strpos($said, '#history') !== false, 'the History cannot show a deleted file');
}

function test_submitted_form_meanwhile_quick_edit()
{
	pg_assert_contains('deniz', pg_submitted_form_quick_replaced_notice('form_editor', 'ayla', 'deniz', 'ece'), 'the editor given meanwhile');
	pg_assert_true(pg_submitted_form_quick_replaced_notice('form_editor', 'ayla', '', 'ece') !== '', 'taken off meanwhile');
	pg_assert_same('', pg_submitted_form_quick_replaced_notice('form_editor', 'ayla', 'Ayla', 'ece'), 'nobody else changed it');
	pg_assert_same('', pg_submitted_form_quick_replaced_notice('form_editor', 'ayla', 'ece', 'ECE'), 'both gave the same');
	pg_assert_same('', pg_submitted_form_quick_replaced_notice('form_editor', null, 'deniz', 'ece'), 'an older page');
	pg_assert_same('', pg_submitted_form_quick_replaced_notice('status', '1', '0', '1'), 'a status has two values: nothing is lost');
}

function test_submitted_form_meanwhile_rows()
{
	$list = function ($texts) {
		return array_map(function ($text) {
			return array('code' => 'c' . $text, 'values' => array('3' => $text));
		}, $texts);
	};

	pg_assert_true(pg_coll_rows_replaces_stored($list(array('a', 'mine')), $list(array('a')), $list(array('a', 'theirs'))), 'both added a row');
	pg_assert_false(pg_coll_rows_replaces_stored($list(array('a')), $list(array('a')), $list(array('a', 'theirs'))), 'untouched here: theirs is kept');
	pg_assert_false(pg_coll_rows_replaces_stored($list(array('a', 'mine')), $list(array('a')), $list(array('a'))), 'changed here alone');
	pg_assert_false(pg_coll_rows_replaces_stored($list(array('a', 'b')), $list(array('a')), $list(array('a', 'b'))), 'the same way');
}

function test_submitted_form_meanwhile_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');

	$fields = array(
		array('id' => '7', 'name' => 'body', 'label' => 'Text', 'type' => 'text area', 'multiple' => '0', 'wysiwyg' => '0'),
		array('id' => '8', 'name' => 'cover', 'label' => '', 'type' => 'file upload', 'multiple' => '0', 'wysiwyg' => '0'),
	);
	$rows = array(array('form_field_id' => '7', 'data' => 'theirs', 'file_id' => '0'), array('form_field_id' => '8', 'data' => '', 'file_id' => '31'));
	$was = function ($text, $file) {
		return array(array('name' => 'body', 'value' => $text), array('name' => 'cover', 'file_id' => $file));
	};
	$names = function ($items) {
		return array_column($items, 'name');
	};

	pg_assert_same(array('body', 'cover'), $names(api_form_replaced_items($fields, $was('opened', 30), array(7 => 'mine'), array(8 => 32), $rows)), 'both changed meanwhile');
	pg_assert_same(array(), api_form_replaced_items($fields, $was('theirs', 31), array(7 => 'mine'), array(8 => 32), $rows), 'as it was read');
	pg_assert_same(array(), api_form_replaced_items($fields, $was('opened', 30), array(7 => 'theirs'), array(8 => 31), $rows), 'the same given by both');
	pg_assert_same(array('body'), $names(api_form_replaced_items($fields, $was('opened', 30), array(7 => 'mine'), array(), $rows)), 'a field not sent is not named');
	pg_assert_same(array(), api_form_replaced_items($fields, array(), array(7 => 'mine'), array(8 => null), $rows), 'nothing was read');

	$item = api_form_replaced_items($fields, $was('opened', 30), array(7 => 'mine'), array(8 => null), $rows);
	pg_assert_same(array('field' => 'body', 'values' => array('theirs'), 'file_id' => null, 'user_id' => 2, 'user' => 'Deniz', 'revision_no' => 4),
		api_form_replaced_present($item[0], array('revision_no' => 4, 'user_id' => 2, 'name' => 'Deniz')), 'who, what, where');
	pg_assert_same(array('field' => 'cover', 'values' => array(), 'file_id' => 31, 'user_id' => null, 'user' => null, 'revision_no' => null),
		api_form_replaced_present($item[1], array('revision_no' => 0, 'user_id' => 0, 'name' => '')), 'a file');
}
