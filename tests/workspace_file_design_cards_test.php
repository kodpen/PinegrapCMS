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

/**
 * What the card of an earlier version or of a page's times says beside its
 * fields, by a stand-in page and revision.
 *
 * @param array $row    the card
 * @param bool  $draft  the page is a draft
 * @param array $stored the page's own times
 * @return string|null the note; null when PHP cannot be started here
 */
function _ws_file_design_card_note($row, $draft = false, $stored = array())
{
	$setup = '$row = ' . var_export($row, true) . '; $draft = ' . var_export($draft, true) . '; $stored = ' . var_export($stored + array('publish_at' => 0, 'unpublish_at' => 0), true) . ';';
	$answers = pg_test_php_run($setup . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
function lang($text) {
	if (!is_array($text)) { return $text; }
	foreach (array_values((array) $text['vars']) as $at => $value) { $text['string'] = str_replace('{var:' . ($at + 1) . '}', $value, $text['string']); }
	return str_replace('{var}', (string) ((array) $text['vars'])[0], $text['string']);
}
function db_value($sql) { return 3; }
// The table's own column names; any other one is a query that failed.
function db_item($sql) {
	return (strpos($sql, 'SELECT page_folder, publish_at, unpublish_at FROM page WHERE') === 0) ? array('page_folder' => 3) + $GLOBALS['stored'] : false;
}
function pg_page_is_draft($folder) { return $GLOBALS['draft']; }
function pg_page_revision_get($page, $no) { return ($no === 4) ? array('gone' => array('Yaz afişi', 'kapak.jpg')) : (($no === 5) ? array('gone' => array()) : null); }
require_once $pg_dir . '/includes/fn/page_schedule.php';
$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/workspace/ai_design_kinds.php'));
foreach (array('ws_ai_dk_card', 'ws_ai_dk_times', 'ws_ai_dk_titles', 'ws_ai_dk_times_note') as $name) {
	$start = strpos($source, 'function ' . $name . '(');
	if ($start !== false) { eval(substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start)); }
}
echo json_encode(array('note' => ws_ai_dk_card($row)['note']));
PHP
	);

	return ($answers === null) ? null : (string) $answers['note'];
}

// An earlier version whose shared component or picture was deleted since
// comes back without it, and the card names what is missing.
function test_ws_design_card_restore_names_what_is_gone()
{
	$card = function ($revision, $status = 'pending') {
		return array('record_id' => 9, 'record_type' => 'page_restore', 'status' => $status, 'fields' => json_encode(array(array('name' => 'revision', 'from' => 6, 'to' => $revision))));
	};
	$note = _ws_file_design_card_note($card(4));

	if ($note === null) {
		return;
	}

	$history = 'What the page shows today stays in its History as a revision, so it can be put back.';
	pg_assert_same($history . ' Deleted since, so they do not come back: Yaz afişi, kapak.jpg.', $note);
	pg_assert_same($history, _ws_file_design_card_note($card(5)), 'nothing is missing');
	pg_assert_same($history, _ws_file_design_card_note($card(4, 'applied')), 'already put back');
}

// A time that has passed acts as the button is pressed, and the card says so.
function test_ws_design_card_passed_time_acts_at_once()
{
	$card = function ($times, $status = 'pending') {
		$fields = array();
		foreach ($times as $name => $to) {
			$fields[] = array('name' => $name, 'from' => '', 'to' => $to);
		}
		return array('record_id' => 9, 'record_type' => 'page_times', 'status' => $status, 'fields' => json_encode($fields));
	};
	$on = 'The publish time has passed: the page goes on the site as soon as this is applied.';
	$off = 'The time to come off the site has passed: the page comes off it as soon as this is applied.';
	$passed = _ws_file_design_card_note($card(array('publish_at' => '2020-01-01 09:00')), true);

	if ($passed === null) {
		return;
	}

	pg_assert_same($on, $passed);
	pg_assert_same($off, _ws_file_design_card_note($card(array('unpublish_at' => '2020-01-01 09:00'))));
	pg_assert_same('', _ws_file_design_card_note($card(array('publish_at' => '2020-01-01 09:00'))), 'on the site already');
	pg_assert_same('', _ws_file_design_card_note($card(array('unpublish_at' => '2020-01-01 09:00')), true), 'a draft already');
	pg_assert_same('', _ws_file_design_card_note($card(array('publish_at' => '2020-01-01 09:00'), 'applied'), true), 'done');
	pg_assert_same('The page is on the site now: it goes off it until its publish time.', _ws_file_design_card_note($card(array('publish_at' => '2099-01-01 09:00'))), 'a time to come');
	pg_assert_same('', _ws_file_design_card_note($card(array('publish_at' => '2099-01-01 09:00')), true), 'a draft that waits');
	pg_assert_same($on, _ws_file_design_card_note($card(array('publish_at' => '2020-01-01 09:00')), true, array('unpublish_at' => 4070908800)), 'its time to come off is ahead');
	pg_assert_same($off, _ws_file_design_card_note($card(array('publish_at' => '')), false, array('unpublish_at' => 1577869200)), 'the time the page holds counts');
}

// A picture moved from a card takes its languages' pictures along, as one
// moved in the File Manager does.
function test_ws_file_card_move_takes_the_languages_along()
{
	$source = pg_test_function_source('ws_change_write_file');
	$update = strpos($source, 'db("UPDATE files SET " . implode(');
	$follow = strpos($source, 'pg_picture_tr_follow(array($id))');

	pg_assert_true($update !== false, 'the row is written');
	pg_assert_true(($follow !== false) && ($follow > $update), 'the languages\' pictures follow once the row lies in its new folder');
	pg_assert_true(strpos($source, "/includes/fn/picture_translation.php'") !== false, 'the functions are read');
}
