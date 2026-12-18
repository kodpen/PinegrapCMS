<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the All Design Files list's quick edit
 * (includes/fn/design_file_list_edit.php): every one-line value the design
 * file screen changes and the list shows is a field, the value each field
 * opens with, what the screen's check and save get for a change, the
 * screen's name check and the answer's cells.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/design_file_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_file_list_edit.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $design_file_edit_test_name => $design_file_edit_test_value) {
	if (!defined($design_file_edit_test_name)) {
		define($design_file_edit_test_name, $design_file_edit_test_value);
	}
}

function pg_test_design_file_quick_row(array $over = array())
{
	return array_merge(array(
		'id' => '21', 'name' => 'site.css', 'folder' => '3', 'folder_name' => 'Design', 'folder_archived' => '0',
		'description' => "Main\nstyles", 'type' => 'css', 'size' => '2048', 'optimized' => '0', 'theme' => '1',
		'user_username' => 'admin', 'timestamp' => '1700000000', 'design' => '1',
	), $over);
}

function pg_test_design_file_quick_fields()
{
	return pg_design_file_quick_edit_columns(array(3 => 'Design', 4 => "\u{00A0}\u{00A0}Fonts"), array(3 => 'public'));
}

function pg_test_design_file_quick_cells(array $over = array())
{
	return pg_design_file_list_cells(pg_test_design_file_quick_row($over), pg_test_design_file_quick_fields(), false);
}

// Every value the design file screen changes and the list shows is an
// editable column with a cell field (the description over several lines);
// the rest follow the file. A new column fails here until it is one or the other.
function test_design_file_quick_every_screen_value_is_a_field()
{
	$text = array('thumbnail', 'type', 'size', 'optimized', 'last_modified', 'actions');
	$fields = pg_test_design_file_quick_fields();
	$built = pg_test_design_file_quick_cells();

	foreach (pg_design_file_list_columns(true) as $key => $column) {
		pg_assert_true(isset($built['cells'][$key]), $key . ' has a cell');

		if (in_array($key, $text, true)) {
			pg_assert_false(isset($column['editable']), $key . ' is text');
			pg_assert_false(isset($built['cells'][$key]['attributes']['data-pg-edit']), $key . ' cell is text');
			continue;
		}

		pg_assert_true(isset($column['editable']), $key . ' is editable');
		pg_assert_true(isset($fields[$key]), $key . ' has a field');
		pg_assert_same($key, $built['cells'][$key]['attributes']['data-pg-edit'] ?? '', $key . ' cell is a field');
	}

	foreach (pg_design_file_list_columns(false) as $key => $column) {
		pg_assert_false(isset($column['editable']), $key . ' is text without quick edit');
	}
}

function test_design_file_quick_cells()
{
	$built = pg_test_design_file_quick_cells();
	$cells = $built['cells'];

	pg_assert_same('site.css', $cells['name']['attributes']['data-pg-edit-value'], 'the name opens as stored');
	pg_assert_same('3', $cells['folder']['attributes']['data-pg-edit-value'], 'the folder opens as its id');
	pg_assert_contains('<a href="view_folders.php?file=21&amp;window=1"', $cells['name']['html'], 'the name opens the File Manager\'s file window');
	pg_assert_same('css', $cells['type']['html'], 'the type is the extension');
	pg_assert_contains('download="site.css"', $cells['actions']['html'], 'the download names the file');
	pg_assert_false($built['image'], 'a CSS file is no image');

	$bin = pg_test_design_file_quick_cells(array('folder' => '9'));
	pg_assert_false(isset($bin['cells']['folder']['attributes']['data-pg-edit']), 'a folder the picker does not offer stays text');
	pg_assert_same('name', $bin['cells']['name']['attributes']['data-pg-edit'], 'its name still changes');
}

function test_design_file_quick_post_changes_one_value()
{
	$file = pg_test_design_file_quick_row();

	$post = pg_design_file_quick_post($file, 'folder', '4');
	pg_assert_same('4', $post['folder'], 'the changed folder');
	pg_assert_same('site.css', $post['name'], 'the stored name');
	pg_assert_same("Main\nstyles", $post['description'], 'the description is written back unchanged');
	pg_assert_same('1', $post['design'], 'the file stays a design file');
	pg_assert_same('1', $post['theme'], 'the Theme switch as stored');

	pg_assert_same('', pg_design_file_quick_post(pg_test_design_file_quick_row(array('theme' => '0')), 'name', 'x.css')['theme'], 'an unchecked Theme switch posts nothing');
	pg_assert_same('new.css', pg_design_file_quick_post($file, 'name', '  new.css ')['name'], 'the name is trimmed');
	pg_assert_same("Two\nlines", pg_design_file_quick_post($file, 'description', "Two\nlines")['description'], 'the description as typed, its lines kept');
	pg_assert_same('site.css', pg_design_file_quick_post($file, 'description', 'x')['name'], 'a description change keeps the name');
}

function test_design_file_form_refusal()
{
	$free = function ($name, $id) {
		return $name !== 'taken.css';
	};

	pg_assert_contains('enter a name', pg_design_file_form_refusal('', 'site.css', 21, $free), 'a blank name');
	pg_assert_contains('already exists', pg_design_file_form_refusal('taken.css', 'site.css', 21, $free), 'a taken name');
	pg_assert_true(pg_design_file_form_refusal('run.php', 'site.css', 21, $free) !== '', 'a name the server would run');
	pg_assert_same('', pg_design_file_form_refusal('site.css', 'site.css', 21, $free), 'the unchanged name');
	pg_assert_same('', pg_design_file_form_refusal('other.css', 'site.css', 21, $free), 'a free name');
}

// The key that signs the site's mail is a design file of the root folder;
// under another name get_file.php would serve it, so it keeps its name here
// as on every other file screen (pg_file_withheld()).
function test_design_file_form_refusal_keeps_the_signing_key_name()
{
	$free = function ($name, $id) {
		return true;
	};

	pg_assert_contains('Access denied', pg_design_file_form_refusal('dkim.txt', 'dkim.key', 21, $free), 'a new name for the key');
	pg_assert_contains('Access denied', pg_design_file_form_refusal('notes.key', 'DKIM.KEY', 21, $free), 'whatever the stored case');
	pg_assert_same('', pg_design_file_form_refusal('dkim.key', 'dkim.key', 21, $free), 'its own name, so the folder and description still save');
}

// The stored name is not asked for again: a name the router took later
// (robots.txt), or one another file holds in another case on an older
// site, would refuse every Folder or Description change, which the File
// Manager's file window saves.
function test_design_file_form_refusal_keeps_the_stored_name_unchecked()
{
	$taken = function ($name, $id) {
		return false;
	};

	pg_assert_same('', pg_design_file_form_refusal('robots.txt', 'robots.txt', 21, $taken), 'its own name is not refused as taken');
	pg_assert_contains('already exists', pg_design_file_form_refusal('Robots.txt', 'robots.txt', 21, $taken), 'a new name is still checked');
}

function test_design_file_quick_saved_answer()
{
	$built = pg_test_design_file_quick_cells();
	$answer = pg_design_file_quick_saved($built['cells'], 'name');

	pg_assert_true($answer['ok'], 'a success');
	pg_assert_same('site.css', $answer['value'], 'the value the field opens with next');
	pg_assert_false(isset($answer['cells']['name']), 'the edited cell is the answer itself');
	pg_assert_same('3', $answer['cells']['folder']['value'], 'the folder keeps its value');
	pg_assert_true(isset($answer['cells']['type'], $answer['cells']['actions'], $answer['cells']['last_modified']), 'a rename redraws the type, the links and Last Modified');
}

function test_design_file_list_screen_uses_the_shared_code()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_design_files.php');
	$request = strpos($source, 'pg_list_edit_requested()');

	pg_assert_true($request !== false, 'the list answers quick edits');
	pg_assert_true($request < strpos($source, "validate_area_access(\$user, 'designer')"), 'before the access check, so a refusal is JSON');
	pg_assert_contains("(int) \$user['role'] <= 1", $source, 'the design file screen\'s rights');
	pg_assert_contains("'edit' => array('url' => 'view_design_files.php'", $source, 'the table has quick edit');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/design_file_list_edit.php');
	pg_assert_contains('pg_design_file_form_refusal(', $list, 'the screen\'s name check');
	pg_assert_contains('pg_design_file_form_save(', $list, 'the screen\'s save');
}

// A name stored before today's file name rules ("theme__dark.css",
// "_base.css", "my logo.png") is kept when only the folder or the
// description changes: the cleaned name would rename the file on the disk
// and break every link to it, or be refused as taken by another file.
function test_design_file_form_name_keeps_an_unchanged_stored_name()
{
	pg_assert_same('theme__dark.css', pg_design_file_form_name('theme__dark.css', 'theme__dark.css'), 'a double underscore kept');
	pg_assert_same('_base.css', pg_design_file_form_name('_base.css', '_base.css'), 'a leading underscore kept');
	pg_assert_same('my logo.png', pg_design_file_form_name('my logo.png', 'my logo.png'), 'a space kept');
	pg_assert_same('my_logo.png', pg_design_file_form_name('my logo.png', 'old.png'), 'a new name is cleaned');
	pg_assert_same('new.css', pg_design_file_form_name('new.css', 'site.css'), 'a clean new name as typed');

	$free = function ($name, $id) {
		return $name !== 'theme_dark.css';
	};

	pg_assert_same('', pg_design_file_form_refusal('theme__dark.css', 'theme__dark.css', 21, $free), 'the unchanged name is not checked against the cleaned one');
	pg_assert_contains('already exists', pg_design_file_form_refusal('theme dark.css', 'theme__dark.css', 21, $free), 'a new name is checked as it is stored');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/design_file_list_edit.php');
	pg_assert_contains("pg_design_file_form_name(\$post['name'], \$stored_name)", $list, 'the quick edit saves under the kept name');
}

// A cell left with the value it opened with writes nothing: no new Last
// Modified, no Site Log line, no audit row. A description stored with the
// line breaks a form posts (CRLF) is the same text the cell sends back (LF).
function test_design_file_quick_same_value_writes_nothing()
{
	$file = pg_test_design_file_quick_row(array('description' => "Main\r\nstyles"));

	pg_assert_true(pg_design_file_quick_same($file, 'name', ' site.css '), 'the stored name, typed with spaces around it');
	pg_assert_true(pg_design_file_quick_same($file, 'folder', '3'), 'the stored folder');
	pg_assert_true(pg_design_file_quick_same($file, 'description', "Main\nstyles"), 'the stored description, its line breaks as the cell sends them');
	pg_assert_false(pg_design_file_quick_same($file, 'name', 'Site.css'), 'another case is a rename');
	pg_assert_false(pg_design_file_quick_same($file, 'folder', '4'), 'another folder');
	pg_assert_false(pg_design_file_quick_same($file, 'description', 'Main styles'), 'another description');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/design_file_list_edit.php');
	$same = strpos($list, 'pg_design_file_quick_same($file, $field, $value)');
	pg_assert_true(($same !== false) && ($same < strpos($list, 'pg_design_file_form_save((int) $id')), 'checked before the save');
}

// A design file left in the object store (an earlier fetch home failed) is
// fetched again by the save that renames or files it, as every other door
// that changes a file does (pg_file_storage_bring_home()): read only by
// path, it opened empty in the editors and the design export left it out.
function test_design_file_form_save_brings_a_stored_file_home()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/design_file_form.php');
	$home = strpos($form, 'pg_file_storage_bring_home(array($id))');

	pg_assert_true($home !== false, 'the save brings the file home');
	pg_assert_true(($home !== false) && ($home > strpos($form, 'UPDATE files')), 'after the record took the new name');
}
