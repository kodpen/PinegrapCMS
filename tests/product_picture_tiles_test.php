<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a tile of the Pictures card (pg_pb_render_picture_tile() in
 * product_builder.php): the cover draws the picture itself, any other tile
 * the 320 px panel thumb, a picture kept as its address is drawn as it is,
 * and the hidden input keeps the stored name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/image_engine.php');

function test_picture_tile_cover_draws_the_picture_itself()
{
	$html = pg_pb_render_picture_tile('lamp.jpg', true, '/');

	pg_assert_true(strpos($html, 'src="/lamp.jpg"') !== false, 'the cover draws the picture itself');
	pg_assert_true(strpos($html, 'data-pg-thumb="/lamp.jpg?w=320&amp;f=webp"') !== false, 'the cover keeps its thumb for a later place');
	pg_assert_true(strpos($html, 'pg-pic-mark-cover') !== false, 'the cover carries its mark');
	pg_assert_true(strpos($html, 'name="selected_images[]" value="lamp.jpg"') !== false, 'the hidden input keeps the stored name');
}

function test_picture_tile_other_places_draw_the_thumb()
{
	$html = pg_pb_render_picture_tile('lamp.jpg', false, '/');

	pg_assert_true(strpos($html, 'src="/lamp.jpg?w=320&amp;f=webp"') !== false, 'a tile past the first draws the panel thumb');
	pg_assert_true(strpos($html, 'data-pg-full="/lamp.jpg"') !== false, 'it keeps the picture for when it becomes the cover');
	pg_assert_true(strpos($html, 'pg-pic-mark-cover') === false, 'no cover mark');
	pg_assert_true(strpos($html, 'pg-pb-move') !== false && strpos($html, 'pg-pic-remove') !== false, 'the grip and Remove are drawn');
}

function test_picture_tile_address_is_drawn_as_it_is()
{
	$url = 'https://images.example.com/photo.jpg';
	$html = pg_pb_render_picture_tile($url, false, '/');

	pg_assert_true(strpos($html, 'src="' . $url . '"') !== false, 'a picture kept as its address is not asked for a thumb');
	pg_assert_true(strpos($html, 'value="' . $url . '"') !== false, 'the address is posted whole');
}

function test_picture_tile_escapes_the_name()
{
	$html = pg_pb_render_picture_tile('a"b<c>.jpg', false, '/');

	pg_assert_true(strpos($html, 'a"b<c>') === false, 'the name is escaped');
}

function test_picture_upload_labels_cover_every_word_the_card_script_says()
{
	$labels = pg_pb_picture_upload_labels();
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	preg_match_all("/label\\('(pics?_[a-z_]+)'\\)/", $script, $matches);

	pg_assert_true(count($matches[1]) > 10, 'the card script asks for its words by key');

	foreach (array_unique($matches[1]) as $key) {
		pg_assert_true(isset($labels[$key]) && $labels[$key] !== '', 'the label ' . $key . ' is handed over');
	}

	foreach (array('Close', 'Try again', 'Undo', 'Show') as $key) {
		pg_assert_true(isset($labels[$key]), 'the label ' . $key . ' is handed over');
	}
}

function test_picture_uploads_no_longer_use_the_bar_and_notice_under_the_card()
{
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	pg_assert_true(strpos($script, 'pg_pb_image_progress') === false, 'no bar under the card');
	pg_assert_true(strpos($script, 'pg_pb_image_notice') === false, 'no notice box under the card');
	pg_assert_true(strpos($script, 'pg-pic-busy') !== false && strpos($script, 'pg-pic-fail') !== false, 'a file is a tile while it goes up, and when refused');
}
