<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a card of a file or a design says and what its Apply writes
 * (includes/workspace/changes.php, ai_file_kinds.php, ai_design_kinds.php,
 * ai_design_part_kinds.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_file_kinds.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// A text file whose words could not be read is not written over: the card
// could only show it as empty.
function test_ws_file_card_unread_text_is_kept()
{
	$made = ws_ai_wf_file_bytes(null, 'New words', 'utf-8');

	pg_assert_same(false, $made['ok'], 'a file too large or unreadable');
	pg_assert_true($made['error'] !== '', 'and the reason is said');
	pg_assert_same('New words', ws_ai_wf_file_bytes('', 'New words', 'utf-8')['bytes'], 'an empty file is filled');
	pg_assert_same("New words\n", ws_ai_wf_file_bytes("Old\n", 'New words', 'utf-8')['bytes'], 'the last line keeps its end');
	pg_assert_same('', ws_ai_wf_file_bytes('Old', '', 'utf-8')['bytes'], 'a file is emptied when that is asked');

	foreach (array('ws_change_check', 'ws_change_write_file') as $door) {
		pg_assert_contains('ws_ai_wf_file_bytes(', pg_test_function_source($door), $door . '() asks');
	}
}

// A text file changed from a card opens in the program it came from as it
// did before, and a write that does not finish leaves the old file.
function test_ws_file_card_keeps_the_encoding()
{
	pg_assert_same("a;\xFE\n", ws_ai_wf_file_bytes("b\n", "a;\u{015F}", 'windows-1254')['bytes'], 'a Turkish CSV stays in its code page');
	pg_assert_same("\xEF\xBB\xBFa", ws_ai_wf_file_bytes('b', 'a', 'utf-8-bom')['bytes'], 'a byte order mark stays');
	pg_assert_same("\xFF\xFEa\x00\n\x00", ws_ai_wf_file_bytes("b\n", 'a', 'utf-16le')['bytes'], 'UTF-16 stays UTF-16');

	$lacks = ws_ai_wf_file_bytes('b', "\u{4E2D}", 'windows-1254');
	pg_assert_same(false, $lacks['ok'], 'a letter the encoding lacks');
	pg_assert_contains(lang('Some of the characters you wrote cannot be saved in this file\'s encoding. Remove them and save again.'), $lacks['error']);
	pg_assert_same(false, ws_ai_wf_file_bytes('b', str_repeat('a', 300 * 1024), 'utf-16le')['ok'], 'the bytes written are measured');

	$write = pg_test_function_source('ws_change_write_file');
	pg_assert_contains('pg_file_write_whole($path, $made[\'bytes\'])', $write, 'written whole or not at all');
	pg_assert_same(false, strpos($write, 'file_put_contents('), 'never in place');
}

// A change replaces the whole text of a region or an ad, so a reader given
// only its start is told so.
function test_ws_design_card_cut_text_is_told()
{
	$whole = ws_ai_dp_cut_line(array('name' => 'footer', 'content' => 'short', 'width' => 4), 200);
	pg_assert_same(array('name' => 'footer', 'content' => 'short', 'width' => 4), $whole, 'nothing cut, nothing said');

	$cut = ws_ai_dp_cut_line(array('name' => 'footer', 'content' => str_repeat("\u{015F}", 9000)), 8000);
	pg_assert_same(8000, mb_strlen($cut['content']), 'the start is given');
	pg_assert_same(array('content' => 'the first 8000 of 9000 characters'), $cut['shortened'], 'and how much of it that is');
	pg_assert_contains('replaces the whole text', $cut['note']);

	pg_assert_contains('ws_ai_dp_cut_line(', pg_test_function_source('ws_ai_dp_rows'), 'each row goes through it');
}

// A text too long for its place is refused: cut in silence, a file or a
// region would end in the middle of a sentence or a tag.
function test_ws_file_card_long_text_is_not_cut()
{
	$types = ws_change_types();
	$fields = array(
		array('file', 'content'),
		array('channel_file', 'content'),
		array('message_file', 'content'),
		array('ad', 'content'),
		array('ad', 'caption'),
		array('common_region', 'content'),
	);

	foreach ($fields as $place) {
		$field = $types[$place[0]]['fields'][$place[1]] ?? null;

		if ($field === null) {
			$field = (ws_ai_dp_kinds() + ws_ai_wf_kinds())[$place[0]]['fields'][$place[1]];
		}

		$name = $place[0] . '.' . $place[1];
		$long = str_repeat('a', $field[1] + 1);

		pg_assert_true(ws_change_value($field, $long) === null, $name . ' is not cut');
		pg_assert_contains((string) $field[1], ws_change_value_refusal($field, $long, 'Content'), $name . ' says its limit');
		pg_assert_same($field[1], strlen((string) ws_change_value($field, substr($long, 1))), $name . ' takes the most it may');
	}
}

// A folder and a shared component are named on the card, not numbered.
function test_ws_file_card_names_the_folder()
{
	$answers = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function pg_row_own_name($name, $id) { return $name; }
function db_value($sql) {
	$rows = array("folder_id = '7'" => 'Fotoğraflar', "FROM shared_components WHERE id = '5'" => 'Yaz duyurusu');
	foreach ($rows as $part => $value) { if (strpos($sql, $part) !== false) { return $value; } }
	return null;
}
// The two functions alone: the files they stand in need the whole site.
foreach (array('change_page.php' => array('ws_page_reach_show', 'ws_page_reach_access_text'), 'ai_design_part_kinds.php' => array('ws_ai_dp_show')) as $file => $names) {
	$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/workspace/' . $file));
	foreach ($names as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		eval(substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start));
	}
}
function ws_page_reach_folder_access($id) { return array('type' => 'public'); }
echo json_encode(array(
	'page' => ws_page_reach_show('page', 'folder_id', 7),
	'file' => ws_page_reach_show('file', 'folder_id', 7),
	'gone' => ws_page_reach_show('file', 'folder_id', 8),
	'other' => ws_page_reach_show('file', 'description', 'x'),
	'component' => ws_ai_dp_show('auto_dialog', 'component_id', 5),
	'no component' => ws_ai_dp_show('auto_dialog', 'component_id', 0),
	'component gone' => ws_ai_dp_show('auto_dialog', 'component_id', 6),
	'width' => ws_ai_dp_show('auto_dialog', 'width', 5),
));
PHP
	);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(
		'page' => 'Fotoğraflar · Anyone may open it',
		'file' => 'Fotoğraflar · Anyone may open it',
		'gone' => '#8',
		'other' => null,
		'component' => 'Yaz duyurusu',
		'no component' => 'None',
		'component gone' => '#6',
		'width' => null,
	), $answers);
}
