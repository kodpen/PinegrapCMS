<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Create Product and Edit Product: the rows of "Variants to Create" fold by
 * the width of their card and not of the window, the box a switch opens
 * leaves its arrow room under the label, the head draws no deleted picture
 * and the Pictures card says which pictures are not public.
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/image_engine.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

// The pattern of a class that asks the window's width: lg:d-none, sm:col-6.
function product_screen_window_class_pattern()
{
	return '/(?<![\w-])(?:sm|md|lg|xl|2xl|xxl):[a-z]/';
}

function test_variant_rows_carry_no_window_class()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	foreach (array('cellLabel' => 'cellName', 'advancedRow' => null, 'variantRow' => 'currentDefaults') as $function => $next) {
		$from = strpos($script, 'function ' . $function . '(');
		$to = strpos($script, ($next === null) ? "\$(document).on('input'" : 'function ' . $next . '(', (int) $from);

		pg_assert_true(($from !== false) && ($to !== false), $function . '() is found');
		pg_assert_same(0, preg_match(product_screen_window_class_pattern(), substr($script, $from, $to - $from), $match), $function . '() asks the window: ' . ($match[0] ?? ''));
	}
}

function test_variant_table_folds_by_its_card()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$from = (int) strpos($source, 'id="pg_pb_matrix_wrapper"');
	$table = substr($source, $from, (int) strpos($source, '<tbody id="pg_pb_matrix">', $from) - $from);

	pg_assert_true(strlen($table) > 500, 'the table is found');
	pg_assert_same(0, preg_match(product_screen_window_class_pattern(), $table), 'its markup asks no window width');

	$styles = pg_pb_render_styles();

	pg_assert_same(1, preg_match('/#pg_pb_matrix_wrapper\s*\{[^}]*container:\s*pgpbvariants\s*\/\s*inline-size/', $styles), 'its wrapper is a query container');
	pg_assert_contains('@container pgpbvariants (min-width:', $styles, 'the styles ask the wrapper');

	$fallback = strpos($styles, '@supports not (container-type: inline-size)');

	pg_assert_true($fallback !== false, 'a browser without container queries has the window');
	pg_assert_same(1, preg_match_all('/@media[^{]*\{\s*\.pg-pb-vtable/', $styles, $match, PREG_OFFSET_CAPTURE), 'one rule of the table asks the window');
	pg_assert_true($match[0][0][1] > $fallback, 'and it is the one for those browsers');
}

// The shared rule of the add and edit screens (backend.src.css, pinned by
// look_field_widths_test.php) gives the columns their floors by the width of
// their row from 768 px up: the screen carries its class, and its own styles
// add the one step phones need, for the halves of a narrow row.
function test_field_spans_take_the_shared_rule()
{
	$styles = pg_pb_render_styles();

	pg_assert_same(1, preg_match("/'extra classes'\s*=>\s*'[^']*\bpg-measure-edit\b/", pg_test_function_source('pg_pb_render_product_screen')), 'Create and Edit Product carry the class of the shared rule');
	pg_assert_same(1, preg_match('/@media \(max-width: 767\.98px\) \{\s*\.order-1 \.card-body \.row > \.col-6\[class\*=":col-3"\] \{ min-width: min\(100%, \(19\.5rem - 100%\) \* 999\); \}\s*\}/', $styles), 'two halves of a narrow row stand one under the other on a phone');
	pg_assert_same(1, preg_match_all('/:col-\d+"\]/', $styles), 'no other rule of the screen sizes a column of the form');
	pg_assert_true(strpos($styles, '.pg-field-span-') === false, 'nor a field alone in its row');

	$row = pg_test_function_source('pg_content_row');

	pg_assert_same(2, preg_match_all('/class="[^"]*:col-3"/', $row), 'the amount and the unit of "Content" stand on such columns');
}

function test_switch_box_leaves_its_arrow_room()
{
	pg_assert_same(1, preg_match('/\.collapse\.popover\.bs-popover-bottom\s*\{\s*margin-top:/', pg_pb_render_styles()), 'the arrow stands under the label, not on it');
}

function test_head_draws_a_picture_that_is_there()
{
	$read = array('own' => array('lamp.jpg' => true), 'tiles' => array('tile.png' => true));

	pg_assert_same('Lamp.jpg', pg_product_picture_shown(' Lamp.jpg ', $read), 'a file that is there, whatever the case');
	pg_assert_same('tile.png', pg_product_picture_shown('tile.png', $read), 'a placeholder tile is a file that is there');
	pg_assert_same('', pg_product_picture_shown('gone.jpg', $read), 'a deleted file is not drawn');
	pg_assert_same('https://images.example.com/a.jpg', pg_product_picture_shown('https://images.example.com/a.jpg', $read), 'an address on another site is drawn');
	pg_assert_same('', pg_product_picture_shown('', $read), 'no name, no picture');

	$source = pg_test_function_source('pg_pb_render_head');

	pg_assert_contains('pg_product_picture_shown(', $source, 'the head asks it');
}

function test_pictures_that_are_not_public()
{
	$here = array('lamp.jpg' => true, 'dealer.jpg' => true);
	$open = array('lamp.jpg' => true);

	pg_assert_same(array('dealer.jpg' => true), pg_product_pictures_closed(array('Lamp.jpg', 'Dealer.jpg', 'gone.jpg', 'https://images.example.com/a.jpg', ''), $here, $open), 'the file that is there and not open to all: a deleted one and an address are not told');
	pg_assert_same(array(), pg_product_pictures_closed(array(), $here, $open));
}

function test_picture_tile_says_it_is_not_public()
{
	$facts = pg_pb_picture_facts('dealer.jpg', array('id' => '12', 'name' => 'dealer.jpg', 'type' => 'jpg', 'folder' => '7'));
	$open = pg_pb_render_picture_tile('dealer.jpg', false, '/', $facts);
	$closed = pg_pb_render_picture_tile('dealer.jpg', false, '/', $facts + array('closed' => true));

	pg_assert_true(strpos($open, 'data-pg-closed') === false && strpos($open, 'bi-lock') === false, 'a public picture has no mark');
	pg_assert_contains('data-pg-closed="1"', $closed);
	pg_assert_contains('bi-lock', $closed, 'the lock names the picture the hint is about');
	pg_assert_true(strpos($closed, 'pg-pic-mark-bad') === false && strpos($closed, 'pg-pic-mark-warn') === false, 'it is no warning');
}

function test_hint_of_the_pictures_card()
{
	$product = pg_pb_render_pictures_closed_hint(true, true);
	$group = pg_pb_render_pictures_closed_hint(true, false);

	pg_assert_contains(h(lang('Visitors who are not signed in and the product feeds do not get the pictures marked "Not public".')), $product);
	pg_assert_contains(h(lang('Visitors who are not signed in do not get the pictures marked "Not public".')), $group, 'the feeds send no picture of a product group');
	pg_assert_true(strpos($product, ' hidden') === false, 'it is shown when a picture is not public');
	pg_assert_contains(' hidden', pg_pb_render_pictures_closed_hint(false, true), 'and waits hidden otherwise');
	pg_assert_true(strpos($product, 'alert') === false && strpos($product, 'warning') === false, 'it is a plain line');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	pg_assert_contains("\$('#pg_pb_pics_closed')", $script, 'it goes with the last tile it is about');
}
