<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pictures a change sets on a stored record and a stored page
 * (includes/workspace/change_picture.php): the values a file field takes,
 * what a change is laid against, a page's og:image among its other meta
 * tags, and the hooks that join them to the change catalogue, its card and
 * its writers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// A file is named by its number; an address and a file name are refused,
// not read as nothing.
function test_ws_change_picture_takes_an_id()
{
	pg_assert_same(12, ws_cp_id(12), 'a number');
	pg_assert_same(12, ws_cp_id('12'), 'a number as text');
	pg_assert_same(0, ws_cp_id(''), 'nothing takes the file off');
	pg_assert_same(0, ws_cp_id(null), 'null takes the file off');

	foreach (array('cover.jpg', 'https://example.com/a.jpg', '-3', '1.5', "12\n\nx", true, array(1)) as $value) {
		pg_assert_same(null, ws_cp_id($value), var_export($value, true));
	}
}

// Only the upload fields whose file changes are part of the change; one the
// form does not have stays, for the check to refuse it.
function test_ws_change_picture_pair_names_what_changes()
{
	$field = array('record_files', array(20), 'Files', '__files');
	$from = array('cover' => array('id' => 4, 'name' => 'a.jpg'), 'pdf' => array('id' => 0, 'name' => ''));

	$pair = ws_pf_pair($field, $from, array('cover' => array('id' => 9, 'name' => 'b.jpg', 'new' => 1), 'pdf' => array('id' => 0, 'name' => '', 'new' => 1)));
	pg_assert_same(array('cover' => array('id' => 4, 'name' => 'a.jpg')), $pair['from'], 'the old file');
	pg_assert_same(array('cover'), array_keys($pair['to']), 'a field that keeps its file is left out');

	$pair = ws_pf_pair($field, $from, array('cover' => array('id' => 4, 'name' => 'a.jpg', 'new' => 1)));
	pg_assert_true($pair['from'] === $pair['to'], 'the same file is no change');

	$pair = ws_pf_pair($field, $from, array('photo' => array('id' => 0, 'name' => '', 'new' => 1)));
	pg_assert_same(array('photo'), array_keys($pair['to']), 'an unknown field reaches the check');
}

// A record moved when a named field holds another file, not when another
// field does.
function test_ws_change_picture_now_reads_the_named_fields()
{
	$field = array('record_files', array(20), 'Files', '__files');
	$was = array('cover' => array('id' => 4, 'name' => 'a.jpg', 'new' => 1));

	pg_assert_true(ws_pf_now($field, array('cover' => array('id' => 4, 'name' => 'renamed.jpg'), 'pdf' => array('id' => 8, 'name' => 'x.pdf')), $was) === $was, 'the same file, renamed, and another field changed');
	pg_assert_true(ws_pf_now($field, array('cover' => array('id' => 5, 'name' => 'c.jpg')), $was) !== $was, 'another file');
	pg_assert_true(ws_pf_now($field, array(), $was) !== $was, 'the field is gone');
}

// The page's picture is replaced in its place and every other tag stays.
function test_ws_change_picture_keeps_the_other_tags()
{
	$stored = json_encode(array(
		array('name' => 'theme-color', 'content' => '#fff'),
		array('name' => 'og:image', 'content' => 'https://example.com/old.jpg'),
		array('name' => 'og:image:alt', 'content' => 'The old one'),
		array('name' => 'og:type', 'content' => 'article'),
		array('name' => 'og:imagery', 'content' => 'kept'),
	));
	$new = array(array('name' => 'og:image', 'content' => 'https://example.com/new.jpg'));

	pg_assert_same(array('theme-color', 'og:image', 'og:type', 'og:imagery'), array_column(ws_cp_page_tags($stored, $new), 'name'), 'replaced');
	pg_assert_same('https://example.com/new.jpg', ws_cp_page_tags($stored, $new)[1]['content'], 'the new address in the old place');
	pg_assert_same(array('theme-color', 'og:type', 'og:imagery'), array_column(ws_cp_page_tags($stored, array()), 'name'), 'taken off');
	pg_assert_same($new, ws_cp_page_tags('', $new), 'a page without tags');

	// An Undo puts the old rows back as they were.
	$old = ws_cp_page_picture($stored)['tags'];
	pg_assert_same(pg_meta_tags_normalize($stored), ws_cp_page_tags(pg_meta_tags_encode(ws_cp_page_tags($stored, $new)), $old), 'put back');
}

// The same picture is no change; a picture that is not there reaches the
// check.
function test_ws_change_picture_page_pair()
{
	$field = array('page_picture', 0, 'Share picture', '__share_image');
	$tags = array(array('name' => 'og:image', 'content' => 'https://example.com/a.jpg'));

	$pair = ws_pf_pair($field, array('tags' => $tags), array('tags' => $tags, 'file' => 4, 'name' => 'a.jpg'));
	pg_assert_true($pair['from'] === $pair['to'], 'the same picture');

	$pair = ws_pf_pair($field, array('tags' => array_merge($tags, array(array('name' => 'og:image:alt', 'content' => 'A')))), array('tags' => $tags, 'file' => 4, 'name' => 'a.jpg'));
	pg_assert_true($pair['from'] === $pair['to'], 'the same picture keeps the tags that describe it');

	$pair = ws_pf_pair($field, array('tags' => array()), array('tags' => array(), 'file' => 99, 'name' => ''));
	pg_assert_true($pair['from'] !== $pair['to'], 'a missing file is refused, not passed over');

	$pair = ws_pf_pair($field, array('tags' => array()), array('tags' => array(), 'file' => 0, 'name' => ''));
	pg_assert_true($pair['from'] === $pair['to'], 'nothing to take off');
}

// A new record's writers take the files by field id.
function test_ws_change_picture_new_record_files()
{
	$fields = array(array('id' => 3, 'name' => 'cover', 'type' => 'file upload'), array('id' => 4, 'name' => 'title', 'type' => 'text box'), array('id' => 5, 'name' => 'pdf', 'type' => 'file upload'));

	pg_assert_same(array(3 => array('name' => 'a.jpg', 'file_id' => 9)),
		ws_cp_new_files($fields, array('cover' => array('id' => 9, 'name' => 'a.jpg'), 'title' => array('id' => 8, 'name' => 'b.jpg'), 'pdf' => array('id' => 0, 'name' => ''))));
}

// A required upload counts as answered by its file.
function test_ws_change_picture_answers_a_required_upload()
{
	$fields = array(array('id' => 3, 'name' => 'cover', 'label' => 'Cover', 'type' => 'file upload', 'required' => 1));

	pg_assert_true(ws_ai_agenda_form_answers_refusal($fields, array(), true) !== '', 'without the file');
	pg_assert_same('', ws_ai_agenda_form_answers_refusal($fields, array(), true, array('cover' => array('id' => 9))), 'with it');
	pg_assert_true(ws_ai_agenda_form_answers_refusal($fields, array(), true, array('cover' => array('id' => 0))) !== '', 'emptied');
}

// The catalogue's fields; what an assistant reads of them.
function test_ws_change_picture_is_in_the_catalogue()
{
	$types = pg_test_ws_change_types();

	foreach (array('fields', 'update') as $list) {
		pg_assert_same(array('record_files', '__files'), array($types['form'][$list]['files'][0] ?? null, $types['form'][$list]['files'][3] ?? null), 'form ' . $list);
	}

	pg_assert_same(array('page_picture', '__share_image'), array($types['page']['fields']['share_image'][0] ?? null, $types['page']['fields']['share_image'][3] ?? null), 'page');
	pg_assert_contains('Page Design Studio', $types['page']['guide'], 'a picture inside the content');
	pg_assert_same('record_files', ws_assist_rn_kinds($types)['record_new']['fields']['files'][0] ?? null, 'a new record');
	pg_assert_true(in_array('files', ws_change_decision_unsaid('form'), true), 'a decision names no file of a submitted form');
}

// A file is asked of the file window's own rule, and nothing says why one
// is refused.
function test_ws_change_picture_asks_the_file_window()
{
	$source = pg_test_function_source('ws_cp_file_refusal');

	pg_assert_contains('pg_picker_where_for($picker, $viewer)', $source, 'the person\'s folders, the bin, uploads');
	pg_assert_contains("design = '0'", $source, 'no design file');
	pg_assert_contains('pg_files_beyond_folder(', $source, 'no file of a note, a channel or a deleted conversation');
	pg_assert_contains('ws_cp_files_refusal(', pg_test_function_source('ws_change_check'), 'asked when it is proposed and when it is pressed');
	pg_assert_contains('ws_cp_page_refusal(', pg_test_function_source('ws_page_reach_check'), 'a page\'s as well');
	pg_assert_contains('ws_cp_files_refusal(', pg_test_function_source('ws_ai_agenda_form_check'), 'a new submission\'s');
	pg_assert_contains('ws_cp_files_refusal(', pg_test_function_source('ws_assist_rn_check'), 'a new record\'s');
	pg_assert_contains('pg_submitted_form_set_upload(', pg_test_function_source('ws_cp_form_write'), 'written as the screen writes it');
}

// The card carries both files, and draws them.
function test_ws_change_picture_card_row()
{
	$row = ws_cp_row('files', 'cover', array('name' => 'a.jpg', 'url' => '/a.jpg?w=320'), array('name' => 'b.pdf', 'url' => ''));

	pg_assert_same(array('a.jpg', 'b.pdf'), array($row['from'], $row['to']), 'the names, for a reader without pictures');
	pg_assert_same('', $row['pictures']['to']['url'], 'a PDF has no thumbnail');
	pg_assert_same(null, ws_cp_rows(array('status' => 'pending'), array('text', 10, 'Title', 'title'), array('name' => 'title'), 'update'), 'any other field is drawn as before');

	foreach (array('workspace.js' => 'field.pictures', 'pg_assistant_cards.js' => 'row.pictures') as $file => $needle) {
		pg_assert_contains($needle, file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file), $file);
	}
}

// A form record's file stands under the label of its field, as its answers
// do: on a change, a new record of either kind and a deleted one, and in the
// drawer that lays the two sides beside each other.
function test_ws_change_picture_row_goes_by_the_fields_label()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$run = pg_test_php_run(<<<'PHP'
require($pg_dir . '/../tests/helpers/sqlite.php');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
define('PATH', '/');
$pdo = pg_test_sqlite();
foreach (array(
	"CREATE TABLE page (page_id INT, page_folder INT, page_name TEXT)",
	"CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)",
	"CREATE TABLE form_fields (id INT, page_id INT, name TEXT, label TEXT, type TEXT, wysiwyg INT, contact_field TEXT, rss_field TEXT, office_use_only INT, sort_order INT, multiple INT)",
	"CREATE TABLE forms (id INT, page_id INT)",
	"INSERT INTO page VALUES (7, 1, 'blog-form')",
	"INSERT INTO custom_form_pages VALUES (7, 'Blog')",
	"INSERT INTO form_fields VALUES (1, 7, 'cover_image', '<b>Cover &amp; picture</b>:', 'file upload', 0, '', '', 0, 1, 0), (2, 7, 'plan', '', 'file upload', 0, '', '', 0, 2, 0)",
	"INSERT INTO forms VALUES (12, 7)",
) as $sql) { $pdo->exec($sql); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function encode_url_path($path) { return $path; }
function ws_file_thumb_url($url) { return $url; }
function pg_form_page_sql() { return '1 = 1'; }
function pg_row_own_name($name) { return $name; }
function ws_change_name_text($text) { return (string) $text; }
function ws_change_show($type, $name, $value) { return ws_cp_show(array('record_files'), $value); }
require($pg_dir . '/includes/workspace/ai_agenda_kinds.php');
require($pg_dir . '/includes/workspace/change_picture.php');
require($pg_dir . '/includes/workspace/assist_diff.php');
$field = array('record_files', array(20), 'Files', '__files');
$old = array('cover_image' => array('id' => 4, 'name' => 'a.jpg'), 'plan' => array('id' => 5, 'name' => 'a.pdf'), 'lost' => array('id' => 6, 'name' => 'l.pdf'));
$new = array('cover_image' => array('id' => 8, 'name' => 'b.jpg'), 'plan' => array('id' => 9, 'name' => 'b.pdf'), 'lost' => array('id' => 0, 'name' => ''));
$rows = function ($action, $record_id, $item, $more = array(), $row = array()) use ($field) {
	$item = array('name' => 'files') + $item;
	$row += array('status' => 'applied', 'record_id' => $record_id, 'fields' => json_encode(array_merge($more, array($item))));
	return array_column(ws_cp_rows($row, $field, $item, $action), 'label');
};
$out = array(
	'changed' => $rows('update', 12, array('from' => $old, 'to' => $new)),
	'new'     => $rows('create', 0, array('from' => null, 'to' => $new), array(array('name' => 'form_id', 'to' => 7))),
	'job'     => $rows('create', 0, array('from' => null, 'to' => $new), array(array('name' => 'form', 'to' => 7))),
	'deleted' => $rows('delete', 99, array('from' => $old, 'to' => null), array(), array('snapshot' => json_encode(array('page_id' => 7)))),
	'no form' => $rows('update', 99, array('from' => $old, 'to' => $new)),
	'drawer'  => ws_assist_diff_text('form', 'files', $field, $new, 12),
	'unknown' => ws_assist_diff_text('form', 'files', $field, $new, 99),
);
foreach (array('form_id', 'form') as $name) {
	$out['page'][] = ws_cp_form_page(array('record_id' => 0, 'fields' => json_encode(array(array('name' => $name, 'to' => 7)))));
}
$out['page'][] = ws_cp_form_page(array('record_id' => 12, 'fields' => '[]'));
$out['page'][] = ws_cp_form_page(array('record_id' => 0, 'fields' => '[]'));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(7, 7, 7, 0), $run['page'] ?? $run, 'the form of a new record of either kind, of a stored one, of none');

	$labels = array('Cover & picture', 'plan', 'lost');

	foreach (array('changed', 'new', 'job', 'deleted') as $card) {
		pg_assert_same($labels, $run[$card] ?? $run, $card . ': the label, the name where there is none');
	}

	pg_assert_same(array('cover_image', 'plan', 'lost'), $run['no form'] ?? $run, 'a form that is gone has only the names');
	pg_assert_same('Cover & picture: b.jpg · plan: b.pdf · lost: —', $run['drawer'] ?? $run, 'See the difference');
	pg_assert_same('cover_image: b.jpg · plan: b.pdf · lost: —', $run['unknown'] ?? $run, 'the drawer of a record that is gone');
}

// The assistant's cards draw the pictures it made with pictures(); a second
// function of that name would silently take its place.
function test_ws_change_picture_card_functions_have_their_own_names()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	pg_assert_same(1, preg_match_all('/^    function pictures\(/m', $source), 'the pictures the assistant drew');
	pg_assert_same(1, preg_match_all('/^    function fileChange\(/m', $source), 'the old and the new file of a change');
	pg_assert_contains('fileChange(row.pictures)', $source, 'the row is drawn by the second');
}

// What happens to the old file is read on the card: a step of a flow takes
// neither picture, and its box offers neither.
function test_ws_change_picture_no_flow_step_takes_it()
{
	$types = ws_change_types();

	foreach (array('form' => 'files', 'page' => 'share_image') as $type => $name) {
		$fields = ws_change_fields_for($types[$type], 'update');

		pg_assert_true(isset($fields[$name]), $type . ' has it');
		pg_assert_same(array($name), array_keys(array_diff_key($fields, ws_scheduled_change_fields($fields))), $type . ': only that one is left out');
	}

	pg_assert_contains('ws_scheduled_change_fields($allowed)', pg_test_function_source('ws_scheduled_action_input'), 'the check');
	pg_assert_contains("ws_scheduled_change_fields(\$info['fields'], \$info['card']", pg_test_function_source('ws_scheduled_js_config'), 'the box');
}

// A visitor's upload the save deletes for good: a person is asked every
// time. A library file stays on the site, so replacing it can be undone.
function test_ws_change_picture_asks_a_person_where_an_upload_is_deleted()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return;
	}

	$row = function ($from, $status = 'pending', $name = 'files') {
		return array('record_type' => 'form', 'action' => 'update', 'record_id' => 20, 'status' => $status, 'fields' => array(
			array('name' => $name, 'from' => $from, 'to' => array('cover' => array('id' => 9, 'name' => 'b.jpg'))),
		));
	};
	$rows = array(
		'upload'  => $row(array('cover' => array('id' => 4, 'name' => 'a.jpg'))),
		'library' => $row(array('cover' => array('id' => 7, 'name' => 'c.jpg'))),
		'second'  => $row(array('cover' => array('id' => 7, 'name' => 'c.jpg'), 'pdf' => array('id' => 4, 'name' => 'a.jpg'))),
		'empty'   => $row(array('cover' => array('id' => 0, 'name' => ''))),
		'applied' => $row(array('cover' => array('id' => 4, 'name' => 'a.jpg')), 'applied'),
		'notes'   => $row('old', 'pending', 'notes'),
	);
	$lines = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_upload_deleted_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($rows))) . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'it ran: ' . implode("\n", $lines));

	$person = array('tier' => 3, 'at_once' => false, 'leave' => false, 'asked' => true);
	$undone = array('tier' => 2, 'at_once' => true, 'leave' => true);

	pg_assert_same($person, $out['upload'], 'an upload of this record alone');
	pg_assert_same($person, $out['second'], 'one such file among several');
	pg_assert_same($undone + array('asked' => true), $out['library'], 'a library file');
	pg_assert_same($undone + array('asked' => false), $out['empty'], 'a field that held no file');
	pg_assert_same(2, $out['applied']['tier'], 'an applied change keeps its tier');
	pg_assert_same($undone + array('asked' => false), $out['notes'], 'another field reads no file');

	foreach (array('ws_assist_apply_at_once', 'ws_assist_decide_close', 'ws_change_apply') as $name) {
		pg_assert_contains('ws_change_deletes_upload($change)', pg_test_function_source($name), $name . ' asks it too');
	}
}

// A flow's assistant's card does not show these rows, so it tells
// what those say of the press.
function test_workspace_change_picture_told_on_a_jobs_card()
{
	$entry = array('fields' => array(array('name' => 'files', 'to' => 'photo: a.png'), array('name' => 'old_file', 'to' => 'b.jpg is deleted.'), array('name' => 'file_closed', 'to' => 'Visitors do not see it.')));
	pg_assert_same(array('b.jpg is deleted.', 'Visitors do not see it.'), ws_cp_told($entry));
	pg_assert_same(array(), ws_cp_told(null));

	foreach (array('ws_assist_card_change_row', 'ws_assist_diff_data') as $name) {
		pg_assert_contains('ws_cp_told($entry)', pg_test_function_source($name), $name);
	}
}
