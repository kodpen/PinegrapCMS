<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task's files and cover (includes/fn/ws_task_files.php): which
 * file is a picture, the cover a card shows from the stored choice, and
 * what a "Use as cover" press stores.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php');

function ws_task_files_test_file($id, $picture = true, $known = true)
{
	return array('id' => $id, 'url' => '/f/' . $id . ($picture ? '.jpg' : '.pdf'), 'picture' => $picture, 'known' => $known);
}

function test_ws_task_file_is_picture_by_its_name()
{
	pg_assert_true(ws_task_file_is_picture('Photo.JPG'), 'upper-case jpg');
	pg_assert_true(ws_task_file_is_picture('a.b.webp'), 'webp');
	pg_assert_false(ws_task_file_is_picture('logo.svg'), 'a vector is handed out as bytes');
	pg_assert_false(ws_task_file_is_picture('offer.pdf'), 'pdf');
	pg_assert_false(ws_task_file_is_picture('jpg'), 'no extension');
}

function test_ws_task_cover_choice_takes_the_chosen_picture()
{
	$files = array(ws_task_files_test_file(4), ws_task_files_test_file(9));
	$cover = ws_task_cover_choice(9, $files, '/product.jpg');

	pg_assert_same(9, $cover['file_id'], 'the chosen one');
	pg_assert_true($cover['chosen'], 'marked as chosen');
}

function test_ws_task_cover_choice_falls_back_to_the_first_picture()
{
	$files = array(ws_task_files_test_file(3, false), ws_task_files_test_file(4, true, false), ws_task_files_test_file(7));

	pg_assert_same(7, ws_task_cover_choice(0, $files)['file_id'], 'first picture the reader may open');
	pg_assert_same(7, ws_task_cover_choice(12, $files)['file_id'], 'a chosen file no longer tagged');
	pg_assert_same(7, ws_task_cover_choice(3, $files)['file_id'], 'a chosen file that is no picture');
	pg_assert_false(ws_task_cover_choice(12, $files)['chosen'], 'not chosen');
}

function test_ws_task_cover_choice_takes_a_product_picture_last()
{
	$cover = ws_task_cover_choice(0, array(ws_task_files_test_file(3, false)), '/product.jpg');

	pg_assert_same(0, $cover['file_id'], 'no file');
	pg_assert_same('/product.jpg', $cover['url'], 'the product picture');
	pg_assert_same(null, ws_task_cover_choice(0, array(), ''), 'nothing to show');
}

function test_ws_task_cover_choice_shows_none_when_taken_off()
{
	pg_assert_same(null, ws_task_cover_choice(-1, array(ws_task_files_test_file(4)), '/product.jpg'), '-1 is no cover');
}

function test_ws_task_cover_pressed_toggles_the_cover_shown()
{
	pg_assert_same(9, ws_task_cover_pressed(9, 4), 'another picture');
	pg_assert_same(-1, ws_task_cover_pressed(4, 4), 'the cover shown is taken off');
	pg_assert_same(9, ws_task_cover_pressed(9, 0), 'no cover shown');
}

function test_ws_task_files_thumbs_puts_the_copy_in_the_url()
{
	$files = ws_task_files_thumbs(array(
		array('id' => 1, 'url' => '/a.png', 'thumb' => '/a.png?w=320'),
		array('id' => 2, 'url' => '/b.pdf', 'thumb' => ''),
	));

	pg_assert_same('/a.png?w=320', $files[0]['url'], 'a picture');
	pg_assert_same('/b.pdf', $files[1]['url'], 'not a picture');
}

function test_ws_task_files_count_leaves_out_a_deleted_file()
{
	$refs = array(
		5 => array('file' => array(1, 2, 3, 4, 6), 'product' => array()),
		8 => array('file' => array(9), 'product' => array(2)),
		11 => array('file' => array(), 'product' => array(3)),
	);
	$counts = ws_task_files_count_existing($refs, array(1, 2, 3, 6, 7));

	pg_assert_same(4, $counts[5], 'the file deleted for good is not counted');
	pg_assert_false(isset($counts[8]), 'a task whose only file is gone has no clip');
	pg_assert_false(isset($counts[11]), 'a product is no file');
}


function test_ws_task_files_alive_leaves_out_a_binned_file()
{
	$rows = array(
		array('id' => 4, 'size' => 100, 'folder' => 2),
		array('id' => 7, 'size' => 200, 'folder' => 30),
		array('id' => 9, 'size' => 300, 'folder' => 31),
	);

	pg_assert_same(array(4 => 100), ws_task_files_alive($rows, array(30, 31)), 'a file in the bin or in a folder inside it is left out');
	pg_assert_same(array(4 => 100, 7 => 200, 9 => 300), ws_task_files_alive($rows, array()), 'restored, or no bin: every file');
}

function test_ws_task_files_list_and_cover_leave_out_a_binned_cover()
{
	$resolved = array(
		'file:7' => array('label' => 'pgbin_7_landscape-photo[1].jpg', 'url' => '/pgbin_7_landscape-photo[1].jpg', 'known' => true),
		'file:9' => array('label' => 'shelf[1].png', 'url' => '/shelf[1].png', 'known' => true),
	);
	$rows = array(
		array('id' => 7, 'size' => 500, 'folder' => 30),
		array('id' => 9, 'size' => 600, 'folder' => 2),
	);
	$files = ws_task_files_list(array(7, 9), $resolved, ws_task_files_alive($rows, array(30)), array());

	pg_assert_same(array(9), array_column($files, 'id'), 'the binned file is no file of the task');

	$cover = ws_task_cover_choice(7, $files);

	pg_assert_same(9, $cover['file_id'], 'the binned cover falls back to the first remaining picture');
	pg_assert_false($cover['chosen'], 'not the chosen one');

	$restored = ws_task_files_list(array(7, 9), $resolved, ws_task_files_alive($rows, array()), array());

	pg_assert_same(7, ws_task_cover_choice(7, $restored)['file_id'], 'restored, it is the cover again');
}

function test_ws_task_files_list_names_a_file_as_it_was_sent()
{
	$resolved = array(
		'file:9' => array('label' => 'shelf[1].png', 'url' => '/shelf[1].png', 'known' => true),
		'file:5' => array('label' => 'offer.pdf', 'url' => '/offer.pdf', 'known' => true),
		'file:6' => array('label' => 'File', 'url' => '', 'known' => false),
	);
	$sent = ws_task_file_sent_names(array(
		array('file_id' => 9, 'file_name' => 'shelf.png'),
		array('file_id' => 9, 'file_name' => 'shelf again.png'),
		array('file_id' => 6, 'file_name' => 'secret.pdf'),
	));
	$files = ws_task_files_list(array(9, 5, 6), $resolved, array(9 => 1, 5 => 2, 6 => 3), $sent);

	pg_assert_same('shelf.png', $files[0]['name'], 'the name the file was first sent with');
	pg_assert_same('/shelf[1].png', $files[0]['url'], 'the address stays the stored name');
	pg_assert_true($files[0]['picture'], 'still a picture');
	pg_assert_same('offer.pdf', $files[1]['name'], 'never sent: the stored name');
	pg_assert_same('File', $files[2]['name'], 'a file the reader may not open keeps its plain label');
}

function test_ws_task_files_kept_line_names_the_tasks_that_keep_the_file()
{
	pg_assert_same('', ws_task_files_kept_line(array(), 0), 'no task tags the file');
	pg_assert_same('The task T-12 keeps this file.', ws_task_files_kept_line(array('T-12'), 0), 'one task');
	pg_assert_same('The tasks T-12, T-40 keep this file.', ws_task_files_kept_line(array('T-12', 'T-40', 'T-12'), 0), 'two tasks, each once');
	pg_assert_same('A task keeps this file.', ws_task_files_kept_line(array(), 2), 'only tasks the deleter may not see: unnamed');
	pg_assert_same('The task T-12 keeps this file.', ws_task_files_kept_line(array('T-12'), 1), 'a task the deleter may not see is not named');
}

// Several files tagged at once, each on a line of its own; one tagged
// already is not tagged twice.
function test_ws_task_files_tagged_many()
{
	pg_assert_same("Hi\n<#file:3>\n<#file:4>", ws_task_files_tagged("Hi\n", array(3, '4', 0, 3)), 'every new file on its own line, once');
	pg_assert_same('<#file:3>', ws_task_files_tagged('', array(3)), 'an empty description starts with the tag');
	pg_assert_same("A <#file:3>\n<#file:5>", ws_task_files_tagged('A <#file:3>', array(3, 5)), 'a file tagged already stays where it is');
	pg_assert_same('Hi', ws_task_files_tagged('Hi', array()), 'nothing to add');
}

// A description with no room left for a file's tag: refused before the file
// is posted, since a tag cut at the 8000th character adds nothing.
function test_ws_task_files_room()
{
	pg_assert_true(ws_task_files_fit(str_repeat('ş', 7900), 1), 'room for one more');
	pg_assert_true(ws_task_files_fit(str_repeat('a', 7981), 1), 'the last tag that fits');
	pg_assert_false(ws_task_files_fit(str_repeat('a', 7982), 1), 'one character too many');
	pg_assert_false(ws_task_files_fit(str_repeat('a', 7980), 2), 'the files of a drop sent before it are counted');
	pg_assert_true(ws_task_files_fit('', 1), 'an empty description');
}

// Both doors a task's file comes through ask first, and the save refuses a
// tag that would be cut.
function test_ws_task_files_room_is_asked_before_the_file_is_kept()
{
	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$attach = substr($actions, (int) strpos($actions, "case 'ws_attach':"), 1200);
	$library = substr($actions, (int) strpos($actions, "case 'ws_library_attach':"), 1200);
	$save = substr($actions, (int) strpos($actions, "case 'ws_task_save':"), 1800);

	pg_assert_true(strpos($attach, 'ws_task_file_send_refusal($viewer, $request)') !== false, 'an upload');
	pg_assert_true(strpos($library, 'ws_task_file_send_refusal($viewer, $request)') !== false, 'a pick from the file manager');
	pg_assert_true(strpos($save, "mb_strlen(\$fields['description']) > 8000") !== false, 'the save');
	pg_assert_same(1, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js'), "apiUpload('ws_attach', { task_id: task.id"), 'the task page names the task');
	pg_assert_same(1, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_cover.js'), "apiUpload('ws_attach', { task_id: taskId"), 'the card names it');
	pg_assert_same(1, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_cover.js'), "api('ws_library_attach', { task_id: task.id"), 'the file manager\'s pick names it');
}

// A file whose tag was taken out of the description leaves the task's
// records, unless a note tags it; records of another kind stay.
function test_ws_task_refs_without_files()
{
	$refs = array('<#file:1>', '<#file:12>', '<#order:1>');

	pg_assert_same(array('<#file:12>', '<#order:1>'), ws_task_refs_without_files($refs, array(1), array()), 'the file goes');
	pg_assert_same($refs, ws_task_refs_without_files($refs, array(1), array('see <#file:1>')), 'a note tags it: it stays');
	pg_assert_same(array('<#file:12>', '<#order:1>'), ws_task_refs_without_files($refs, array('1'), array('see <#file:12>')), 'another file\'s note does not hold it');
	pg_assert_same($refs, ws_task_refs_without_files($refs, array(), array()), 'nothing taken out');
}

// A canvas is tagged while its picture is blank and drawn a moment later
// over the same name: the address has to change with it, and only then.
function test_ws_task_files_picture_address_changes_when_it_is_drawn()
{
	$resolved = array(
		'file:9' => array('label' => 'canvas.png', 'url' => '/canvas.png', 'known' => true),
		'file:5' => array('label' => 'offer.pdf', 'url' => '/offer.pdf', 'known' => true),
		'file:6' => array('label' => 'File', 'url' => '', 'known' => false),
	);
	$list = function ($timestamp) use ($resolved) {
		$rows = array(
			array('id' => 9, 'size' => 1, 'folder' => 2, 'timestamp' => $timestamp),
			array('id' => 5, 'size' => 2, 'folder' => 2, 'timestamp' => $timestamp),
			array('id' => 6, 'size' => 3, 'folder' => 2, 'timestamp' => $timestamp),
		);

		return ws_task_files_list(array(9, 5, 6), $resolved, ws_task_files_alive($rows, array()), array(), ws_task_files_stamps($rows));
	};
	$blank = $list(1700000000);
	$drawn = $list(1700000007);

	pg_assert_same('/canvas.png?v=1700000000', $blank[0]['url'], 'the change time is in the address');
	pg_assert_same('/canvas.png?v=1700000000&w=320', $blank[0]['thumb'], 'and in the 320 px copy\'s');
	pg_assert_same('/canvas.png?v=1700000007', $drawn[0]['url'], 'drawn: another address');
	pg_assert_same('/canvas.png?v=1700000007&w=320', $drawn[0]['thumb'], 'drawn: another copy');
	pg_assert_same('/canvas.png?v=1700000007', ws_task_cover_choice(0, $drawn)['url'], 'the cover follows');
	pg_assert_same($drawn, $list(1700000007), 'untouched: the same address');
	pg_assert_same('/offer.pdf', $drawn[1]['url'], 'a file that is no picture stays bare');
	pg_assert_same('', $drawn[2]['url'], 'a file the reader may not open has no address');
	pg_assert_same('/canvas.png', $list(0)[0]['url'], 'no change time: bare');
}

// An open board reads its tasks again when their updated_at moves, so every
// way a canvas's picture is drawn moves it.
function test_ws_task_files_drawn_is_told_by_every_drawing()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');

	foreach (array('pg_picture_drawing_claim', 'ws_canvas_picture_take', 'ws_canvas_draw_now') as $function) {
		pg_assert_contains('ws_task_files_drawn(', pg_test_function_source($function), $function);
	}
}

// ws_channel_board_stamp() reads the newest updated_at: a task tagged and its
// canvas drawn within one second would leave an open Board on the blank one.
function test_ws_task_files_drawn_moves_a_task_changed_in_the_same_second()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php');

	pg_assert_contains('SET t.updated_at = GREATEST(?, t.updated_at + 1)', $source);
}
