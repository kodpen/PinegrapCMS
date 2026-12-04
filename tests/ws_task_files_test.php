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

