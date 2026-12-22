<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests how a picture's menu on the Pictures card (pg_pics_menu.js) gives
 * the focus back: Tab moves on from the tile's three dots, a second press on
 * the dots closes the menu, and the two entries that open a new tab leave the
 * focus on the dots.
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

function picture_menu_keys_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_pics_menu.js');
}

function picture_menu_keys_function($js, $name)
{
	$start = strpos($js, '    function ' . $name . '(');
	pg_assert_true($start !== false, $name . '() exists');
	$end = strpos($js, "\n    }\n", $start);
	return substr($js, $start, $end - $start);
}

function test_picture_menu_tab_moves_on_from_the_dots()
{
	$keys = picture_menu_keys_function(picture_menu_keys_source(), 'keys');
	$tab = substr($keys, strpos($keys, "case 'Tab':"), strpos($keys, "case 'ArrowDown':") - strpos($keys, "case 'Tab':"));

	pg_assert_true(strpos($tab, 'close(false);') === false, 'Tab no longer drops the focus with the removed menu at the end of the page');
	pg_assert_true(substr_count($tab, 'close(true);') === 2, 'Tab puts the focus on the dots, and the browser moves it on from there');
	pg_assert_true(substr_count($tab, 'event.preventDefault();') === 1, 'only the variant sheet keeps the focus on its plus');
}

function test_picture_menu_second_press_on_the_opener_closes()
{
	$js = picture_menu_keys_source();

	foreach (array('open', 'sheet') as $name) {
		$body = picture_menu_keys_function($js, $name);
		$toggle = strpos($body, 'current.opener === opts.opener');
		pg_assert_true($toggle !== false, $name . '(): a press on the opener of the open menu is noticed');
		pg_assert_true($toggle < strpos($body, 'close(false);'), $name . '(): it closes the menu before the menu would be drawn again');
	}
}

function test_picture_menu_new_tab_entries_keep_the_focus_on_the_dots()
{
	$open = picture_menu_keys_function(picture_menu_keys_source(), 'open');
	$start = strpos($open, "if (key === 'files' || key === 'edit') {\n                close(");
	pg_assert_true($start !== false, 'Show in File Manager and Edit in Artifact Canvas close the menu');
	$branch = substr($open, $start, 120);

	pg_assert_contains('close(true);', $branch, 'back from the new tab, the keyboard is on the tile\'s dots, not at the top of the page');
}
