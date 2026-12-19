<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Assistant's draw_picture (includes/fn/designer_ai_picture.php):
 * the tool offered in the Studio alone, the picture's size, the canvas
 * document with a covering file, text and shape layers, the refusals, the
 * card's summary and the address read back to a file name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');

function _designer_ai_picture_catalog()
{
	return array('roboto' => 'Roboto', 'inter' => 'Inter');
}

function test_designer_ai_picture_tool_is_the_studios()
{
	$names = function ($row) {
		return array_map(function ($t) { return $t['function']['name']; }, pg_design_ai_tools($row));
	};

	pg_assert_false(in_array('draw_picture', pg_design_ai_tool_names(), true), 'not one of every request\'s page tools');
	pg_assert_true(in_array('draw_picture', $names(array('page_id' => 4, 'message_id' => 0, 'note_id' => 0, 'node_id' => '')), true), 'offered in the Studio');
	pg_assert_false(in_array('draw_picture', $names(array('page_id' => 0, 'message_id' => 9, 'note_id' => 0, 'node_id' => '')), true), 'not from a channel');
	pg_assert_false(in_array('draw_picture', $names(null), true), 'not without a request');
}

function test_designer_ai_picture_side_reads_asked_then_place()
{
	pg_assert_same(800, pg_design_ai_picture_side(800, '300', 1200), 'asked wins');
	pg_assert_same(null, pg_design_ai_picture_side(5000, null, 1200), 'too large');
	pg_assert_same(null, pg_design_ai_picture_side('wide', null, 1200), 'no number');
	pg_assert_same(640, pg_design_ai_picture_side(null, '640px', 1200), 'the place\'s pixels');
	pg_assert_same(1200, pg_design_ai_picture_side('', '100%', 1200), 'a percentage is no size');
	pg_assert_same(600, pg_design_ai_picture_side(null, null, 600), 'default');
}

function test_designer_ai_picture_cover_fills_the_board()
{
	$cover = pg_design_ai_picture_cover(array('id' => 7, 'url' => '/team.jpg', 'width' => 1000, 'height' => 1000, 'name' => 'team.jpg'), 1200, 600);

	pg_assert_same(1200.0, (float) $cover['w'], 'as wide as the board');
	pg_assert_same(1200.0, (float) $cover['h'], 'kept square');
	pg_assert_same(-300.0, (float) $cover['y'], 'centred, cut top and bottom');
	pg_assert_same(7, $cover['fileId'], 'the file');
}

function test_designer_ai_picture_doc_layers()
{
	$base = array('id' => 7, 'url' => '/team.jpg', 'width' => 1600, 'height' => 900, 'name' => 'team.jpg');
	$made = pg_design_ai_picture_doc(1200, 600, '#112233', $base, array(
		array('type' => 'shape', 'shape' => 'rectangle', 'x' => 0, 'y' => 400, 'w' => 1200, 'h' => 200, 'color' => '#000000', 'opacity' => 0.5),
		array('type' => 'text', 'text' => 'Autumn showreel', 'x' => 40, 'y' => 440, 'size' => 64, 'color' => '#ffffff'),
		array('type' => 'text', 'text' => 'Northwind Studio', 'preset' => 'body'),
	), _designer_ai_picture_catalog());

	pg_assert_same('', $made['error'], 'made');
	pg_assert_same(2, $made['texts'], 'two texts');
	pg_assert_same(array('width' => 1200, 'height' => 600, 'background' => '#112233'), $made['doc']['artboard'], 'the board');
	pg_assert_same(array('image', 'rect', 'text', 'text'), array_column($made['doc']['layers'], 'type'), 'file first, then the layers in order');
	pg_assert_same(array('l0', 'l1', 'l2', 'l3'), array_column($made['doc']['layers'], 'id'), 'ids');
	pg_assert_same(200, $made['doc']['layers'][1]['h'], 'a rectangle keeps its own height');
	pg_assert_same('g:Roboto', $made['doc']['layers'][2]['font'], 'a text without a font in Roboto, which the server draws');
	pg_assert_true(pg_image_editor_canvas_is_doc(json_decode(json_encode($made['doc']))), 'a canvas document');
	pg_assert_true(pg_image_editor_canvas_doc_json(json_decode(json_encode($made['doc']))) !== '', 'kept as a version');
}

function test_designer_ai_picture_doc_centres_a_sized_shape()
{
	$made = pg_design_ai_picture_doc(1000, 500, '#ffffff', null, array(array('type' => 'shape', 'shape' => 'ellipse', 'w' => 200, 'h' => 100)), array());

	pg_assert_same(400.0, (float) $made['doc']['layers'][0]['x'], 'centred across');
	pg_assert_same(200.0, (float) $made['doc']['layers'][0]['y'], 'centred down');
}

function test_designer_ai_picture_doc_refusals()
{
	$catalog = _designer_ai_picture_catalog();

	pg_assert_contains('background', pg_design_ai_picture_doc(10, 10, 'blue', null, array(), $catalog)['error'], 'a colour');
	pg_assert_contains('layers[0]: type', pg_design_ai_picture_doc(100, 100, '#ffffff', null, array(array('type' => 'svg')), $catalog)['error'], 'text or shape');
	pg_assert_contains('layers[1]: a text layer', pg_design_ai_picture_doc(100, 100, '#ffffff', null, array(array('type' => 'shape', 'shape' => 'ellipse'), array('type' => 'text', 'text' => ' ')), $catalog)['error'], 'empty text');
	pg_assert_contains('font', pg_design_ai_picture_doc(100, 100, '#ffffff', null, array(array('type' => 'text', 'text' => 'Hi', 'font' => 'Nowhere Sans')), $catalog)['error'], 'unknown font');
	pg_assert_contains('layers[0]: x, y', pg_design_ai_picture_doc(100, 100, '#ffffff', null, array(array('type' => 'shape', 'shape' => 'rectangle', 'w' => 0)), $catalog)['error'], 'no side');
	pg_assert_contains('at most', pg_design_ai_picture_doc(100, 100, '#ffffff', null, array_fill(0, PG_DESIGN_AI_PICTURE_LAYERS + 1, array('type' => 'shape', 'shape' => 'ellipse')), $catalog)['error'], 'too many');
}

function test_designer_ai_picture_summary_for_the_card()
{
	$doc = array('artboard' => array('width' => 1200, 'height' => 600), 'picture' => 'pending', 'layers' => array(
		array('type' => 'image', 'src' => '/team.jpg', 'fileName' => 'studio-team.jpg'),
		array('type' => 'text'), array('type' => 'text'), array('type' => 'rect'),
	));

	pg_assert_same(array('width' => 1200, 'height' => 600, 'layers' => 4, 'texts' => 2, 'base' => 'studio-team.jpg', 'pending' => true), pg_design_ai_picture_summary($doc), 'summary');
	unset($doc['picture']);
	pg_assert_false(pg_design_ai_picture_summary($doc)['pending'], 'drawn');
}

function test_designer_ai_picture_file_name_of_an_address()
{
	$base = defined('PATH') ? PATH : '/';

	pg_assert_same('hero picture.png', pg_design_ai_picture_file_name($base . 'hero%20picture.png'), 'a file of the site');
	pg_assert_same('hero.png', pg_design_ai_picture_file_name($base . 'hero.png?v=3'), 'with a cache key');
	pg_assert_same('', pg_design_ai_picture_file_name('https://example.com/elsewhere/hero.png'), 'another place');
	pg_assert_same('', pg_design_ai_picture_file_name(''), 'none');
}

function test_designer_ai_picture_op_is_the_place_update()
{
	pg_assert_same(array('op' => 'update', 'node' => 'n4', 'attrs' => array('src' => '/a.png', 'alt' => 'Team')),
		pg_design_ai_picture_op(array('node' => ' n4 ', 'alt' => 'Team'), '/a.png'), 'src and alt');
	pg_assert_same(array('op' => 'update', 'node' => 'n4', 'attrs' => array('src' => '/a.png')),
		pg_design_ai_picture_op(array('node' => 'n4', 'alt' => ''), '/a.png'), 'no alt');
	pg_assert_same(250, mb_strlen(pg_design_ai_picture_op(array('node' => 'n4', 'alt' => str_repeat('é', 300)), '/a.png')['attrs']['alt']), 'alt cut at 250');
}

function test_designer_ai_picture_checked_before_it_is_drawn()
{
	// The place an earlier call of the proposal removed refuses the call
	// before any file is written.
	$tree = array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'n1', 'type' => 'content', 'props' => array('contentType' => 'image', 'src' => '/old.png'), 'children' => array()),
	));
	$removed = array(array('op' => 'remove', 'node' => 'n1'));

	pg_assert_same('', pg_design_ai_picture_precheck($tree, array(), array('node' => 'n1')), 'a place still there');
	pg_assert_true(pg_design_ai_picture_precheck($tree, $removed, array('node' => 'n1')) !== '', 'a removed place');
}

function test_designer_ai_pictures_present_every_place()
{
	$base = defined('PATH') ? PATH : '/';
	$ops = array(
		array('op' => 'update', 'node' => 'n1', 'attrs' => array('src' => $base . 'one.png')),
		array('op' => 'update', 'node' => 'n2', 'attrs' => array('src' => $base . 'two.png')),
		array('op' => 'update', 'node' => 'n3', 'attrs' => array('src' => $base . 'photo.jpg')),
	);
	$doc = array('artboard' => array('width' => 800, 'height' => 400), 'picture' => 'pending', 'layers' => array(array('type' => 'text')));
	$files = array(
		'one.png'   => array('id' => 11, 'timestamp' => 5, 'folder_name' => 'Design', 'source' => 'agent', 'version_no' => 1, 'doc_json' => json_encode($doc)),
		'two.png'   => array('id' => 12, 'timestamp' => 6, 'folder_name' => 'Design', 'source' => 'agent', 'version_no' => 2, 'doc_json' => json_encode(array('artboard' => array('width' => 300, 'height' => 300), 'layers' => array()))),
		'photo.jpg' => array('id' => 13, 'timestamp' => 7, 'folder_name' => 'Design', 'source' => 'upload', 'version_no' => 1, 'doc_json' => ''),
	);
	$find = function ($name) use ($files) {
		return $files[$name] ?? null;
	};

	$pictures = pg_design_ai_pictures_present($ops, $find);

	pg_assert_same(2, count($pictures), 'both drawn pictures, not the uploaded photo');
	pg_assert_same(array(12, 11), array_column($pictures, 'file_id'), 'newest place first');
	pg_assert_same(array('n2', 'n1'), array_column($pictures, 'node'), 'their places');
	pg_assert_false($pictures[0]['pending'], 'the second drawn');
	pg_assert_true($pictures[1]['pending'], 'the first still pending');
	pg_assert_true(is_object($pictures[1]['doc']), 'a pending picture carries its document for the browser');
	pg_assert_same($base . 'one.png?v=5', $pictures[1]['url'], 'its address with the cache key');
	pg_assert_same(array(), pg_design_ai_pictures_present(array(array('op' => 'remove', 'node' => 'n1')), $find), 'none');
}
