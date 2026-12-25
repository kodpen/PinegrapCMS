<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a collection item's fields corrected in place from the Page
 * Design Studio's Preview (includes/fn/record_edit.php): the control each
 * field is edited with, who may write, when a change waits for approval,
 * the sent changes, the changed-meanwhile plan, the stored value read, the
 * writer's order of writes and the panel actions.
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

// A text, a formatted text, a number, a date and a picture are edited in place; the rest stays on the item's screen.
function test_record_edit_control()
{
	pg_assert_same('text', pg_rec_edit_control(array('type' => 'text box')));
	pg_assert_same('text', pg_rec_edit_control(array('type' => 'email address')));
	pg_assert_same('text', pg_rec_edit_control(array('type' => 'text area', 'wysiwyg' => '0')));
	pg_assert_same('rich', pg_rec_edit_control(array('type' => 'text area', 'wysiwyg' => '1')));
	pg_assert_same('number', pg_rec_edit_control(array('type' => 'text box'), 'number'));
	pg_assert_same('address', pg_rec_edit_control(array('type' => 'text box'), 'slug'), 'a slug makes the address');
	pg_assert_same('date', pg_rec_edit_control(array('type' => 'date')));
	pg_assert_same('picture', pg_rec_edit_control(array('type' => 'file upload'), 'image'));

	pg_assert_same('', pg_rec_edit_control(array('type' => 'file upload')), 'a file that is not a picture');
	pg_assert_same('choice', pg_rec_edit_control(array('type' => 'pick list')));
	pg_assert_same('choice', pg_rec_edit_control(array('type' => 'radio button')));
	pg_assert_same('check', pg_rec_edit_control(array('type' => 'pick list', 'multiple' => '1')), 'a pick list of several values');
	pg_assert_same('check', pg_rec_edit_control(array('type' => 'check box')));
	foreach (array('text box', 'pick list', 'radio button', 'check box') as $type) {
		pg_assert_same('reference', pg_rec_edit_control(array('type' => $type), 'reference'), 'a reference ' . $type);
	}

	pg_assert_same('', pg_rec_edit_control(array('type' => 'text box'), 'rows'));
	pg_assert_same('', pg_rec_edit_control(array('type' => 'pick list'), 'product'));
	pg_assert_same('', pg_rec_edit_control(array('type' => 'pick list'), 'page'));
	pg_assert_same('', pg_rec_edit_control(array('type' => 'date and time')));
	pg_assert_same('', pg_rec_edit_control(array('type' => 'time')));
	pg_assert_same('', pg_rec_edit_control(array('type' => 'signature')));
	pg_assert_same('', pg_rec_edit_control(array('type' => 'information')));
	pg_assert_same('', pg_rec_edit_control(array()));
}

// Whoever the item's edit screen lets save it as the forms' manager.
function test_record_edit_may()
{
	pg_assert_true(pg_rec_edit_may(array('role' => '0'), false), 'administrator');
	pg_assert_true(pg_rec_edit_may(array('role' => '1'), false), 'designer');
	pg_assert_true(pg_rec_edit_may(array('role' => '2'), false), 'manager');
	pg_assert_true(pg_rec_edit_may(array('role' => '3', 'manage_forms' => true), true), 'user with Manage Forms and the folder');
	pg_assert_false(pg_rec_edit_may(array('role' => '3', 'manage_forms' => true), false), 'Manage Forms without the folder');
	pg_assert_false(pg_rec_edit_may(array('role' => '3', 'manage_forms' => false), true), 'the folder without Manage Forms');
	pg_assert_false(pg_rec_edit_may(null, true), 'nobody');
	pg_assert_false(pg_rec_edit_may(array(), true), 'no role');
}

// A content level's change waits while the approval switch is on; it is then not written in place.
function test_record_edit_waits()
{
	pg_assert_false(pg_rec_edit_waits(array('role' => '2'), false), 'switch off');
	pg_assert_true(pg_rec_edit_waits(array('role' => '2'), true), 'manager');
	pg_assert_true(pg_rec_edit_waits(array('role' => '3'), true), 'user');
	pg_assert_false(pg_rec_edit_waits(array('role' => '1'), true), 'designer');
	pg_assert_false(pg_rec_edit_waits(array('role' => '0'), true), 'administrator');
}

// The sent changes: field id => value and base as strings, or why they are refused.
function test_record_edit_changes()
{
	pg_assert_same(array(
		12 => array('value' => 'Blue Mountain', 'base' => 'Blue Mountian'),
		7  => array('value' => '4.5', 'base' => ''),
	), pg_rec_edit_changes(array(
		array('field_id' => '12', 'value' => 'Blue Mountain', 'base' => 'Blue Mountian'),
		array('field_id' => 7, 'value' => 4.5, 'base' => null),
	)));

	pg_assert_true(is_string(pg_rec_edit_changes(array())), 'nothing sent');
	pg_assert_true(is_string(pg_rec_edit_changes('x')), 'not a list');
	pg_assert_true(is_string(pg_rec_edit_changes(array(array('field_id' => 0, 'value' => 'a', 'base' => '')))), 'no field');
	pg_assert_true(is_string(pg_rec_edit_changes(array(array('field_id' => 3, 'value' => 'a')))), 'no base');
	pg_assert_true(is_string(pg_rec_edit_changes(array(array('field_id' => 3, 'value' => array('a'), 'base' => '')))), 'a list value');
	pg_assert_true(is_string(pg_rec_edit_changes(array(array('field_id' => array(3), 'value' => 'a', 'base' => '')))), 'a list id');
	pg_assert_true(is_string(pg_rec_edit_changes(array_fill(0, PG_REC_EDIT_MAX_FIELDS + 1, array('field_id' => 3, 'value' => 'a', 'base' => '')))), 'too many');
}

// Written when the stored value is still the base; left when it is already the new one; a conflict otherwise.
function test_record_edit_plan()
{
	$changes = array(
		1 => array('value' => 'new', 'base' => 'old'),
		2 => array('value' => 'same', 'base' => 'old'),
		3 => array('value' => 'mine', 'base' => 'old'),
		4 => array('value' => 'filled', 'base' => ''),
	);

	$plan = pg_rec_edit_plan($changes, array(1 => 'old', 2 => 'same', 3 => 'theirs'));

	pg_assert_same(array(1 => 'new', 4 => 'filled'), $plan['write'], 'a field with no stored value reads as empty');
	pg_assert_same(array(2), $plan['same']);
	pg_assert_same(array(3 => array('mine' => 'mine', 'theirs' => 'theirs')), $plan['conflicts']);

	// Choosing their value or mine after a conflict sends the stored value as the base.
	$again = pg_rec_edit_plan(array(3 => array('value' => 'mine', 'base' => 'theirs')), array(3 => 'theirs'));
	pg_assert_same(array(3 => 'mine'), $again['write']);
	pg_assert_same(array(), $again['conflicts']);

	// Compared byte for byte: a changed case is a change.
	$case = pg_rec_edit_plan(array(5 => array('value' => 'Coffee', 'base' => 'coffee')), array(5 => 'COFFEE'));
	pg_assert_same(array(5), array_keys($case['conflicts']));
}

// A picture is its file id, anything else the data of its first row.
function test_record_edit_stored()
{
	pg_assert_same('', pg_rec_edit_stored('text', array()));
	pg_assert_same('Blue', pg_rec_edit_stored('text', array(array('data' => 'Blue', 'file_id' => '0'), array('data' => 'Green', 'file_id' => '0'))));
	pg_assert_same('42', pg_rec_edit_stored('picture', array(array('data' => '', 'file_id' => '42'))));
	pg_assert_same('', pg_rec_edit_stored('picture', array(array('data' => '', 'file_id' => '0'))), 'a blank picture row');
	pg_assert_same('', pg_rec_edit_stored('picture', array(array('data' => '', 'file_id' => null))));
	pg_assert_same('https://example.com/cover.jpg', pg_rec_edit_stored('picture', array(array('data' => ' https://example.com/cover.jpg ', 'file_id' => '0'))), 'a picture kept as an address (a template sample, an import) is a picture, as the site draws it');
	pg_assert_same("red\nblue", pg_rec_edit_stored('check', array(array('data' => 'red'), array('data' => ''), array('data' => 'blue')), "\n"), 'check boxes: one row per ticked box, in order');
	pg_assert_same('news, sport', pg_rec_edit_stored('reference', array(array('data' => 'news, sport')), ','), 'a reference text box holds its codes in one row');
}

// A field of several values is one string for the Preview, its rows apart for the writer.
function test_record_edit_separator()
{
	pg_assert_same("\n", pg_rec_edit_separator(array('type' => 'check box'), 'check'));
	pg_assert_same("\n", pg_rec_edit_separator(array('type' => 'pick list', 'multiple' => '1'), 'check'));
	pg_assert_same("\n", pg_rec_edit_separator(array('type' => 'check box'), 'reference'));
	pg_assert_same(',', pg_rec_edit_separator(array('type' => 'text box'), 'reference'));
	pg_assert_same('', pg_rec_edit_separator(array('type' => 'pick list'), 'reference'));
	pg_assert_same('', pg_rec_edit_separator(array('type' => 'radio button'), 'choice'));
	pg_assert_same('', pg_rec_edit_separator(array('type' => 'text box'), 'text'));

	pg_assert_same(array('red', 'blue'), pg_rec_edit_value_rows("red\n\n blue ", "\n"), 'rows: one per value, blanks dropped');
	pg_assert_same(array(), pg_rec_edit_value_rows('', "\n"), 'no box ticked writes no row');
	pg_assert_same('news,sport', pg_rec_edit_value_rows('news,sport', ','), 'a reference text box stays one string');
	pg_assert_same('red', pg_rec_edit_value_rows('red', ''));
}

// A choice keeps to its options, or to a value the record already holds.
function test_record_edit_option_refusal()
{
	$one = array('label' => 'Colour', 'type' => 'pick list', 'separator' => '', 'options' => array('red' => 'Red', 'blue' => 'Blue'), 'value' => 'old');
	$many = array('label' => 'Tags', 'type' => 'check box', 'separator' => "\n", 'options' => array('a' => 'A', '7' => 'Seven'), 'value' => "a\ngone");

	pg_assert_same('', pg_rec_edit_option_refusal($one, 'blue'));
	pg_assert_same('', pg_rec_edit_option_refusal($one, ''), 'none chosen is the required rule\'s');
	pg_assert_same('', pg_rec_edit_option_refusal($one, 'old'), 'a value the list has since lost may stay');
	pg_assert_true(pg_rec_edit_option_refusal($one, 'green') !== '', 'a value outside the options');
	pg_assert_true(pg_rec_edit_option_refusal($one, "red\nblue") !== '', 'one value only');
	pg_assert_same('', pg_rec_edit_option_refusal($many, "a\n7"), 'a numeric option value');
	pg_assert_same('', pg_rec_edit_option_refusal($many, "gone"), 'a stored box the list has lost');
	pg_assert_true(pg_rec_edit_option_refusal($many, "a\nb") !== '', 'a box the field does not have');
}

// The options go out as a list, so codes of digits keep the form's order.
function test_record_edit_options_out()
{
	pg_assert_same(array(array('value' => '20', 'label' => 'B'), array('value' => '10', 'label' => 'A')), pg_rec_edit_options_out(array('20' => 'B', '10' => 'A')));
	pg_assert_same(array(), pg_rec_edit_options_out(null));
}

// The writer takes a field of rows as a list, and a choice's values are checked against its options before it writes.
function test_record_edit_save_writes_rows()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');
	$liveform = substr($source, strpos($source, 'function pg_rec_edit_liveform('));
	$liveform = substr($liveform, 0, strpos($liveform, "\n}\n"));
	pg_assert_true(strpos($liveform, 'pg_rec_edit_value_rows(') !== false, 'the liveform holds a field of rows as a list');

	$check = substr($source, strpos($source, 'function pg_rec_edit_check('));
	$check = substr($check, 0, strpos($check, "\n}\n"));
	pg_assert_true(strpos($check, 'pg_rec_edit_option_refusal(') > strpos($check, 'pg_submitted_form_check_field('), 'options checked after the edit screen\'s checks');
}

// The foot bar names the item by its Title, else by its code.
function test_record_edit_title()
{
	$record = array('reference_code' => 'ABC123');

	pg_assert_same('Blue Mountain Coffee', pg_rec_edit_title($record, array(
		array('rss_field' => '', 'value' => 'Body'),
		array('rss_field' => 'title', 'value' => ' Blue Mountain <b>Coffee</b> '),
	)));
	pg_assert_same('ABC123', pg_rec_edit_title($record, array(array('rss_field' => 'title', 'value' => ' '))));
	pg_assert_same('ABC123', pg_rec_edit_title($record, array()));
}

// Each refusal has its own status code.
function test_record_edit_http_status()
{
	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/panel/record_edit.php');

	pg_assert_same(200, pg_panel_record_edit_http('saved'));
	pg_assert_same(200, pg_panel_record_edit_http('unchanged'));
	pg_assert_same(200, pg_panel_record_edit_http('ok'));
	pg_assert_same(404, pg_panel_record_edit_http('missing'));
	pg_assert_same(403, pg_panel_record_edit_http('denied'));
	pg_assert_same(409, pg_panel_record_edit_http('conflict'));
	pg_assert_same(409, pg_panel_record_edit_http('approval'));
	pg_assert_same(422, pg_panel_record_edit_http('invalid'));
	pg_assert_same(422, pg_panel_record_edit_http('refused'));
}

// The save checks rights, approval and conflicts before it writes, and writes in the edit screen's order.
function test_record_edit_save_order()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

	$save = substr($source, strpos($source, 'function pg_rec_edit_save_locked('));
	$save = substr($save, 0, strpos($save, "\n}\n"));
	$order = array('pg_rec_edit_rights(', "['waits']", 'pg_rec_edit_changes(', 'pg_rec_edit_plan(', "['conflicts']", 'pg_rec_edit_check(', 'pg_rec_edit_write(');
	$last = -1;

	foreach ($order as $call) {
		$at = strpos($save, $call);
		pg_assert_true(($at !== false) && ($at > $last), 'the save calls ' . $call . ' in its place');
		$last = (int) $at;
	}

	$write = substr($source, strpos($source, 'function pg_rec_edit_write('));
	$order = array('pg_record_revision_before(', 'pg_submitted_form_save_value(', 'last_modified_user_id', 'update_submitted_form_address_name(', "pg_record_revision_after(\$id, \$revision_before, 'designer'", 'log_activity(');
	$last = -1;

	foreach ($order as $call) {
		$at = strpos($write, $call);
		pg_assert_true(($at !== false) && ($at > $last), 'the writer calls ' . $call . ' in its place');
		$last = (int) $at;
	}

	pg_assert_false(strpos($source, 'page_tree') !== false || strpos($source, 'pg_designer_save_page') !== false, 'a record save never writes a page');
}

// Both actions reach every role past the session check; the handler admits by the item's rule and checks the token.
function test_record_edit_panel_actions()
{
	$actions = pg_panel_actions();

	foreach (array('record_edit_read' => false, 'record_edit_save' => true, 'record_edit_warnings' => false) as $name => $write) {
		pg_assert_true(isset($actions[$name]), $name . ' is listed');
		pg_assert_same('record_edit.php', $actions[$name]['file']);
		pg_assert_true(!empty($actions[$name]['any_role']) && empty($actions[$name]['exempt']), $name . ' asks for the session only');
		pg_assert_true($actions[$name]['token'], $name . ' checks the token');
		pg_assert_same($write, $actions[$name]['write']);
	}
}

// The read names each field's RSS role, so the Preview finds the bound post title and picture (PGRecordEditSpots).
function test_record_edit_fields_out()
{
	$out = pg_rec_edit_fields_out(array(
		5 => array('id' => '5', 'name' => 'cover', 'label' => 'Cover', 'control' => 'picture', 'required' => '1', 'rss_field' => 'media', 'value' => '12', 'file_name' => 'a.jpg'),
		6 => array('id' => '6', 'name' => 'note', 'label' => 'Note', 'control' => 'text', 'required' => '0', 'rss_field' => null, 'value' => 'x', 'file_name' => ''),
	));

	pg_assert_same(array(
		array('id' => 5, 'name' => 'cover', 'label' => 'Cover', 'control' => 'picture', 'required' => true, 'rss' => 'media', 'value' => '12', 'file_name' => 'a.jpg', 'multiline' => false, 'separator' => '', 'options' => array()),
		array('id' => 6, 'name' => 'note', 'label' => 'Note', 'control' => 'text', 'required' => false, 'rss' => '', 'value' => 'x', 'file_name' => '', 'multiline' => false, 'separator' => '', 'options' => array()),
	), $out);

	$out = pg_rec_edit_fields_out(array(
		7 => array('id' => '7', 'name' => 'tags', 'label' => 'Tags', 'type' => 'check box', 'control' => 'check', 'required' => '0', 'rss_field' => '', 'value' => "a\nb", 'file_name' => '', 'separator' => "\n", 'options' => array('a' => 'A', 'b' => 'B')),
	));
	pg_assert_same("\n", $out[0]['separator']);
	pg_assert_same(array(array('value' => 'a', 'label' => 'A'), array('value' => 'b', 'label' => 'B')), $out[0]['options']);
}

// A plain text area is named as more than one line, so the Preview keeps its line breaks when it is typed in.
function test_record_edit_fields_out_multiline()
{
	$out = pg_rec_edit_fields_out(array(
		7 => array('id' => '7', 'name' => 'about', 'label' => 'About', 'type' => 'text area', 'wysiwyg' => '0', 'control' => 'text', 'required' => '0', 'rss_field' => '', 'value' => "a\nb", 'file_name' => ''),
		8 => array('id' => '8', 'name' => 'name', 'label' => 'Name', 'type' => 'text box', 'wysiwyg' => '0', 'control' => 'text', 'required' => '0', 'rss_field' => '', 'value' => 'a', 'file_name' => ''),
		9 => array('id' => '9', 'name' => 'body', 'label' => 'Body', 'type' => 'text area', 'wysiwyg' => '1', 'control' => 'rich', 'required' => '0', 'rss_field' => '', 'value' => '<p>a</p>', 'file_name' => ''),
	));

	pg_assert_true($out[0]['multiline'], 'a plain text area');
	pg_assert_false($out[1]['multiline'], 'a text box');
	pg_assert_false($out[2]['multiline'], 'a formatted text area keeps its own tags');
}

// A formatted text is read as the site draws it: cleaned as staff text, {path} filled; so no handler or script runs in the Preview.
function test_record_edit_rich_out()
{
	$out = pg_rec_edit_rich_out('<p onclick="x()">Hi <img src="{path}a.jpg" onerror="y()"><a href="{path}b">b</a></p><script>z()</script>', '/site/');

	pg_assert_true(strpos($out, 'onclick') === false && strpos($out, 'onerror') === false, 'no event handler');
	pg_assert_true(strpos($out, '<script') === false && strpos($out, 'z()') === false, 'no script');
	pg_assert_true(strpos($out, 'src="/site/a.jpg"') !== false, 'the picture address filled');
	pg_assert_true(strpos($out, 'href="/site/b"') !== false, 'the link address filled');
	pg_assert_true(strpos($out, '<p>') !== false && strpos($out, 'Hi') !== false, 'the text and its tags stay');
	pg_assert_same('', pg_rec_edit_rich_out('', '/'));
	pg_assert_same(pg_rec_edit_rich_out('<p><b>a</b></p>', '/'), pg_rec_edit_rich_out(pg_rec_edit_rich_out('<p><b>a</b></p>', '/'), '/'), 'read twice reads the same');
}

// A required field emptied and a value over the field's length are refused before anything is written.
function test_record_edit_value_refusal()
{
	$text = array('label' => 'Name', 'control' => 'text', 'required' => '1', 'maxlength' => '5');
	$rich = array('label' => 'Body', 'control' => 'rich', 'required' => '1', 'maxlength' => '5');
	$free = array('label' => 'Note', 'control' => 'text', 'required' => '0', 'maxlength' => '0');

	pg_assert_same('', pg_rec_edit_value_refusal($text, 'Ab'));
	pg_assert_true(pg_rec_edit_value_refusal($text, '  ') !== '', 'a required text emptied');
	pg_assert_true(pg_rec_edit_value_refusal($rich, '<p><br></p>') !== '', 'a required formatted text with tags only');
	pg_assert_same('', pg_rec_edit_value_refusal($rich, '<p><img src="/a.jpg"></p>'), 'a picture alone is content');
	pg_assert_true(pg_rec_edit_value_refusal($text, 'Abcdef') !== '', 'over the field\'s length');
	pg_assert_same('', pg_rec_edit_value_refusal($text, 'Çğışö'), 'the length counts letters, not bytes');
	pg_assert_same('', pg_rec_edit_value_refusal($rich, '<p>Abcdefgh</p>'), 'the operator\'s length is not applied to formatted text');
	pg_assert_same('', pg_rec_edit_value_refusal($free, ''), 'not required, no length');
	pg_assert_true(pg_rec_edit_value_refusal($free, str_repeat('a', PG_REC_EDIT_MAX_LENGTH + 1)) !== '', 'over the ceiling');
	pg_assert_true(pg_rec_edit_value_refusal($rich, str_repeat('a', PG_REC_EDIT_MAX_LENGTH + 1)) !== '', 'formatted text over the ceiling');
	pg_assert_true(pg_rec_edit_value_refusal(array('label' => 'Slug', 'control' => 'address', 'required' => '0', 'maxlength' => '3'), 'abcd') !== '', 'an address keeps its field\'s length');
	pg_assert_true(pg_rec_edit_value_refusal(array('label' => 'Tags', 'control' => 'check', 'required' => '1'), "\n") !== '', 'a required box list with none ticked');
}

// Two saves of one item run one after the other, so a field checked against its base is not written over meanwhile.
function test_record_edit_save_locks_the_item()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');
	$save = substr($source, strpos($source, 'function pg_rec_edit_save('));
	$save = substr($save, 0, strpos($save, "\n}\n"));

	$lock = strpos($save, 'GET_LOCK');
	$inner = strpos($save, 'pg_rec_edit_save_locked(');
	$release = strpos($save, 'RELEASE_LOCK');

	pg_assert_true($lock !== false && $inner !== false && $release !== false && $lock < $inner && $inner < $release, 'the item is locked around the read, check and write');
	pg_assert_true(strpos($save, 'pg_rec_edit_lock_name(') !== false, 'one lock per item');
	pg_assert_same('pg_rec_edit_12', pg_rec_edit_lock_name(12));
}

// A record whose collection is in the Recycle Bin, and a picture in the bin, are not written in place.
function test_record_edit_refuses_the_recycle_bin()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

	foreach (array('function pg_rec_edit_record(', 'function pg_rec_edit_picture_refusal(') as $name) {
		$body = substr($source, strpos($source, $name));
		$body = substr($body, 0, strpos($body, "\n}\n"));
		pg_assert_true(strpos($body, 'pg_folder_binned(') !== false, $name . ' asks whether the folder is in the bin');
	}
}

// The read names the item's form page, so the Preview finds the spots of that form's detail widget (PGRecordEditSpots formId).
function test_record_edit_record_out_names_the_form()
{
	$out = pg_rec_edit_record_out(
		array('id' => '7', 'page_id' => '31', 'reference_code' => 'ABC', 'address_name' => 'blue', 'form_name' => 'Coffees'),
		array(array('rss_field' => 'title', 'value' => 'Blue'))
	);

	pg_assert_same(31, $out['form_page_id']);
	pg_assert_same(7, $out['id']);
	pg_assert_same('Blue', $out['title']);
}

// The canvas row "Open the record" opens each kind's own screen; a kind with no screen or no record opens nothing.
function test_record_edit_open_screen()
{
	pg_assert_same('edit_submitted_form.php?id=7', pg_rec_edit_open_screen('form', 7));
	pg_assert_same('edit_product.php?id=12', pg_rec_edit_open_screen('product', '12'));
	pg_assert_same('edit_calendar_event.php?id=3', pg_rec_edit_open_screen('event', 3));
	pg_assert_same('', pg_rec_edit_open_screen('page', 3), 'no screen for another kind');
	pg_assert_same('', pg_rec_edit_open_screen('product', 0), 'no record');
	pg_assert_same('', pg_rec_edit_open_screen('', 5));
}

// A collection item is edited in place unless the change would wait; a product or an event is only opened; no right, no row.
function test_record_edit_open_out()
{
	pg_assert_same(
		array('status' => 'ok', 'source' => 'form', 'id' => 7, 'screen' => 'edit_submitted_form.php?id=7', 'edit' => true),
		pg_rec_edit_open_out('form', 7, true, false)
	);
	pg_assert_false(pg_rec_edit_open_out('form', 7, true, true)['edit'], 'a change that waits opens the record');
	pg_assert_false(pg_rec_edit_open_out('product', 12, true, false)['edit'], 'a product is opened, never edited in place');
	pg_assert_same('edit_calendar_event.php?id=3', pg_rec_edit_open_out('event', 3, true, false)['screen']);
	pg_assert_same('denied', pg_rec_edit_open_out('product', 12, false, false)['status']);
	pg_assert_same('missing', pg_rec_edit_open_out('product', 0, true, false)['status']);
	pg_assert_same('missing', pg_rec_edit_open_out('page', 4, true, false)['status']);
}

// The canvas row's question is open to the content roles and keeps the page cache.
function test_record_edit_open_sub_action_listed()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($src, "case 'preview_record_open':") !== false, 'the designer action answers it');
	pg_assert_true((bool) preg_match("/\\\$content_ok\\[\\] = 'preview_record_open';/", $src), 'content roles may ask');
	$subs = pg_page_cache_panel_sub_actions();
	pg_assert_true(in_array('preview_record_open', $subs['designer']['clean'], true), 'it leaves the page cache alone');
}

// A picture sent by hand is held to the pickers' rule: no form or volunteer attachment, no design file, no file outside a folder, none in the bin, no team chat attachment.
function test_record_edit_picture_file_ok()
{
	$ok = array('name' => 'a.jpg', 'folder' => '4', 'attachment' => '0', 'design' => '0');

	pg_assert_true(pg_rec_edit_picture_file_ok($ok, false, false), 'a library picture');
	pg_assert_false(pg_rec_edit_picture_file_ok(null, false, false), 'no file');
	pg_assert_false(pg_rec_edit_picture_file_ok(array('name' => 'a.pdf') + $ok, false, false), 'not an image');
	pg_assert_false(pg_rec_edit_picture_file_ok(array('attachment' => '1') + $ok, false, false), 'another record\'s form upload');
	pg_assert_false(pg_rec_edit_picture_file_ok(array('name' => 'volunteer-doc-1.jpg', 'folder' => '0', 'attachment' => '1') + $ok, false, false), 'a volunteer document\'s file');
	pg_assert_false(pg_rec_edit_picture_file_ok(array('folder' => '0') + $ok, false, false), 'a file in no folder');
	pg_assert_false(pg_rec_edit_picture_file_ok(array('design' => '1') + $ok, false, false), 'a design file');
	pg_assert_false(pg_rec_edit_picture_file_ok($ok, true, false), 'in the Recycle Bin');
	pg_assert_false(pg_rec_edit_picture_file_ok($ok, false, true), 'a team chat attachment');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');
	$body = substr($source, strpos($source, 'function pg_rec_edit_picture_refusal('));
	$body = substr($body, 0, strpos($body, "\n}\n"));
	pg_assert_contains('SELECT id, name, folder, attachment, design FROM files', $body);
	pg_assert_contains('pg_files_beyond_folder(', $body);
	pg_assert_contains('pg_rec_edit_picture_file_ok(', $body);
}

// The read says whether the record is complete, so the foot bar shows the "Draft" pill and "Publish" only for one that is not.
function test_record_edit_record_out_says_complete()
{
	$base = array('id' => '7', 'page_id' => '31', 'reference_code' => 'ABC', 'address_name' => 'blue', 'form_name' => 'Coffees');

	pg_assert_same(false, pg_rec_edit_record_out($base + array('complete' => '0'), array())['complete']);
	pg_assert_same(true, pg_rec_edit_record_out($base + array('complete' => '1'), array())['complete']);
	pg_assert_same(false, pg_rec_edit_record_out($base, array())['complete'], 'no column read as not complete');
}

// Publish is a write of every role past the session check; the handler admits by the record's rule and answers 200 once published.
function test_record_edit_publish_action()
{
	$actions = pg_panel_actions();

	pg_assert_true(isset($actions['record_edit_publish']), 'record_edit_publish is listed');
	pg_assert_same('record_edit.php', $actions['record_edit_publish']['file']);
	pg_assert_true(!empty($actions['record_edit_publish']['any_role']) && empty($actions['record_edit_publish']['exempt']), 'it asks for the session only');
	pg_assert_true($actions['record_edit_publish']['token'], 'it checks the token');
	pg_assert_true($actions['record_edit_publish']['write'], 'it is a write');

	if (!defined('PG_PANEL_ACTIONS')) {
		define('PG_PANEL_ACTIONS', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/panel/record_edit.php');
	pg_assert_same(200, pg_panel_record_edit_http('published'));

	// A record written or published in place changes what a visitor sees: the page cache is dirtied.
	foreach (array('record_edit_save', 'record_edit_publish') as $name) {
		pg_assert_true(pg_page_cache_panel_dirties($name, $actions[$name]), $name . ' dirties the page cache');
	}

	pg_assert_false(pg_page_cache_panel_dirties('record_edit_read', $actions['record_edit_read']), 'the read does not');
}

// Publish runs under the item's lock, checks rights and approval first, then completes the record by the list's own rule with the designer as the source.
function test_record_edit_publish_order()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');
	$publish = substr($source, strpos($source, 'function pg_rec_edit_publish('));
	$publish = substr($publish, 0, strpos($publish, "\n}\n"));

	pg_assert_true(strpos($publish, 'GET_LOCK') < strpos($publish, 'pg_rec_edit_publish_locked(') && strpos($publish, 'pg_rec_edit_publish_locked(') < strpos($publish, 'RELEASE_LOCK'), 'publish runs under the item lock');

	$locked = substr($source, strpos($source, 'function pg_rec_edit_publish_locked('));
	$locked = substr($locked, 0, strpos($locked, "\n}\n"));
	$order = array('pg_rec_edit_rights(', "['may']", "['waits']", "['complete']", "pg_submitted_form_complete(\$record, (int) \$user['id'], 'designer')", 'log_activity(', 'pg_tr_records_saved(');
	$last = -1;

	foreach ($order as $call) {
		$at = strpos($locked, $call);
		pg_assert_true(($at !== false) && ($at > $last), 'publish calls ' . $call . ' in its place');
		$last = (int) $at;
	}

	pg_assert_false(strpos($locked, 'UPDATE forms') !== false, 'publish writes the status only through pg_submitted_form_complete()');
}

// The warnings check reads the record with its unsaved values: a sent value
// replaces a field's stored one, a field the record does not edit in place
// is not taken.
function test_record_edit_draft_fields()
{
	$fields = array(
		3 => array('id' => 3, 'rss_field' => 'title', 'control' => 'text', 'value' => 'Old'),
		4 => array('id' => 4, 'rss_field' => 'description', 'control' => 'rich', 'value' => '<p>Old &amp; gone</p>'),
	);

	$draft = pg_rec_edit_draft_fields($fields, array(3 => array('value' => 'New', 'base' => 'Old'), 9 => array('value' => 'x', 'base' => '')));

	pg_assert_same('New', $draft[3]['value']);
	pg_assert_same('<p>Old &amp; gone</p>', $draft[4]['value']);
	pg_assert_same(array(3, 4), array_keys($draft), 'an unknown field is not added');
	pg_assert_same('Old', $fields[3]['value'], 'the stored fields stay');
}

// The text a record gives its head for an RSS role: the first such field, as plain text; null when the form has none.
function test_record_edit_rss_text()
{
	$fields = array(
		array('rss_field' => '', 'control' => 'text', 'value' => 'Body'),
		array('rss_field' => 'description', 'control' => 'rich', 'value' => '<p>Fresh &amp; <b>roasted</b></p> '),
	);

	pg_assert_same('Fresh & roasted', pg_rec_edit_rss_text($fields, 'description'));
	pg_assert_same(null, pg_rec_edit_rss_text($fields, 'title'));
	pg_assert_same('', pg_rec_edit_rss_text(array(array('rss_field' => 'description', 'control' => 'text', 'value' => ' ')), 'description'));
}

// The warnings check writes nothing, so it leaves the page cache alone.
// The address the warnings judge: the address field's unsaved value, else
// the record's address name, else its reference code.
function test_record_edit_warn_address()
{
	$record = array('address_name' => 'long-weekend', 'reference_code' => 'BCX5UM2SME');
	$slug = array('control' => 'address', 'value' => 'five-books');
	$text = array('control' => 'text', 'value' => 'Five books');

	pg_assert_same('five-books', pg_rec_edit_warn_address($record, array(1 => $text, 2 => $slug)));
	pg_assert_same('long-weekend', pg_rec_edit_warn_address($record, array(1 => $text, 2 => array('control' => 'address', 'value' => ' '))), 'an empty address field leaves the address the title made');
	pg_assert_same('BCX5UM2SME', pg_rec_edit_warn_address(array('address_name' => '') + $record, array(2 => array('control' => 'address', 'value' => ''))), 'a record without an address name is reached by its code');
	pg_assert_same('long-weekend', pg_rec_edit_warn_address($record, array(1 => $text)), 'no address field');
}

function test_record_edit_warnings_action()
{
	$actions = pg_panel_actions();

	pg_assert_false(pg_page_cache_panel_dirties('record_edit_warnings', $actions['record_edit_warnings']), 'the check does not dirty the cache');
}
