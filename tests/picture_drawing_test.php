<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a picture with words written straight into Files
 * (includes/fn/picture_drawing.php, includes/api/resources/file_drawings.php):
 * the one writer both doors call, words over a photo in the photo's format,
 * an SVG at the size asked for, the drawings that wait for an open panel
 * page, and what POST /files/drawings reads and refuses. The requests
 * themselves were made on a sandbox.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_picture.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/file_drawings.php');

function picture_drawing_test_svg($attributes, $body = '<text x="10" y="40" font-size="20" font-family="Roboto">Hello</text>')
{
	return '<svg xmlns="http://www.w3.org/2000/svg" ' . $attributes . '>' . $body . '</svg>';
}

function test_picture_drawing_both_doors_write_through_one_function()
{
	$studio = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_picture.php');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/file_drawings.php');

	pg_assert_contains('pg_picture_drawing_write(', $studio, 'draw_picture');
	pg_assert_contains('pg_picture_drawing_write(', $api, 'POST /files/drawings');

	foreach (array('designer_ai_picture.php' => $studio, 'file_drawings.php' => $api) as $name => $source) {
		pg_assert_false(strpos($source, 'pg_image_editor_canvas_keep(') !== false, $name . ' keeps no document of its own');
		pg_assert_false(strpos($source, 'ws_canvas_blank_png(') !== false, $name . ' writes no blank of its own');
	}
}

// A canvas, words over a photo and a talk's picture are drawn by one
// function, which fetches the font files their words lack first.
function test_picture_drawing_fetches_its_fonts_before_it_draws()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');
	$talk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_picture.php');
	$render = pg_test_function_source('pg_picture_drawing_render');
	$fetch = strpos($render, 'pg_image_font_fetch_now($doc)');
	$draw = strpos($render, 'pg_image_draw_document($doc, $paths)');

	pg_assert_true(($fetch !== false) && ($draw !== false) && ($fetch < $draw), 'fetched, then drawn');
	pg_assert_same(1, substr_count($source, 'pg_image_draw_document('), 'no drawing past it');
	pg_assert_contains('pg_picture_drawing_render(', pg_test_function_source('pg_picture_drawing_canvas'), 'a canvas');
	pg_assert_contains('pg_picture_drawing_render(', pg_test_function_source('pg_picture_drawing_photo'), 'words over a photo');
	pg_assert_contains('pg_picture_drawing_canvas(', $talk, 'a talk\'s picture');
	pg_assert_false(strpos($talk, 'pg_image_draw_document(') !== false, 'a talk has no drawing of its own');
}

// Everything is checked before the stop, and the stop stands before the
// writer: a rehearsal leaves no file, row or job.
function test_picture_drawing_rehearsal_stops_before_the_writer()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/file_drawings.php');
	$body = substr($source, strpos($source, 'function api_file_drawings_create('));
	$at = array();

	foreach (array('api_files_upload_folder()', 'pg_folder_edit_access(', 'api_file_drawing_read(', 'pg_upload_name_blocked(', 'api_dry_run_stop(', 'pg_picture_drawing_write(', 'log_activity(') as $step) {
		$at[] = strpos($body, $step);
	}

	$sorted = $at;
	sort($sorted);

	pg_assert_false(in_array(false, $at, true), 'every step is there');
	pg_assert_same($sorted, $at, 'in this order');
}

function test_picture_drawing_words_over_a_photo_only()
{
	pg_assert_true(pg_picture_drawing_over_photo(array(array('type' => 'text'), array('type' => 'rect'), array('type' => 'line'))), 'words and shapes');
	pg_assert_false(pg_picture_drawing_over_photo(array(array('type' => 'text'), array('type' => 'svg'))), 'an SVG\'s art makes a canvas');
	pg_assert_false(pg_picture_drawing_over_photo(array(array('type' => 'image'))), 'another picture too');
	pg_assert_false(pg_picture_drawing_over_photo(array('text')), 'no layer at all');
}

function test_picture_drawing_photo_covers_the_board()
{
	pg_assert_same(null, pg_picture_drawing_cover(800, 600, 800, 600), 'the board\'s own size');

	$cover = pg_picture_drawing_cover(1000, 500, 400, 400);
	pg_assert_same(array('w' => 400, 'h' => 400), $cover['output'], 'the board');
	pg_assert_same(array(250.0, 0.0, 500.0, 500.0), array_map('floatval', array_values($cover['crop'])), 'the middle of a wide photo');

	// Every document it makes is one the editor's own check takes, at the
	// board's size.
	foreach (array(array(1000, 500, 400, 400), array(350, 350, 800, 300), array(333, 777, 1200, 630), array(640, 480, 640, 480)) as $case) {
		list($w, $h, $bw, $bh) = $case;
		$doc = pg_picture_drawing_photo_doc($w, $h, pg_picture_drawing_cover($w, $h, $bw, $bh), array());
		$check = pg_image_edit_validate(json_decode(json_encode($doc), true));

		pg_assert_same('', $check['error'], implode('x', $case) . ' is taken');
		pg_assert_same(array($bw, $bh), array($check['edit']['out_w'], $check['edit']['out_h']), implode('x', $case) . ' fills the board');
	}
}

// The photo's document is kept as a person's save keeps one: on its base.
function test_picture_drawing_photo_document_is_kept_on_its_base()
{
	$doc = json_decode(json_encode(pg_picture_drawing_photo_doc(300, 200, null, array(array('id' => 'l1', 'type' => 'text', 'text' => 'Sale')))));
	$json = pg_file_versions_doc_json($doc, 1);

	pg_assert_same('photo', pg_picture_tr_doc_kind(json_decode($json)), 'a photo\'s document');
	pg_assert_same(1, json_decode($json, true)['source']['base'], 'drawn on version 1');
	pg_assert_contains('"adjust":{}', $json, 'an empty object stays one');
}

function test_picture_drawing_photo_format()
{
	if (!function_exists('imagejpeg')) {
		return;
	}

	$path = tempnam(sys_get_temp_dir(), 'pgdraw');
	$picture = imagecreatetruecolor(60, 40);
	imagejpeg($picture, $path);
	$photo = pg_picture_drawing_photo_of($path);

	pg_assert_same(array('jpeg', 60, 40), array($photo['format'], $photo['width'], $photo['height']), 'a JPEG keeps its format');

	imagegif($picture, $path);
	pg_assert_same(null, pg_picture_drawing_photo_of($path), 'a GIF is no format a save writes');
	file_put_contents($path, 'text');
	pg_assert_same(null, pg_picture_drawing_photo_of($path), 'no picture');
	unlink($path);
	pg_assert_same(null, pg_picture_drawing_photo_of(''), 'no file');
}

function test_picture_drawing_svg_takes_the_size_asked_for()
{
	$svg = picture_drawing_test_svg('viewBox="0 0 300 200"');
	$size = function ($svg) {
		$made = ws_canvas_from_svg($svg, '', 'words');

		return array($made['doc']->artboard->width, $made['doc']->artboard->height, $made['doc']->layers[0]->size);
	};

	pg_assert_same($svg, pg_picture_drawing_svg($svg, null, null), 'untouched without a size');
	pg_assert_same(array(600, 400), array_slice($size(pg_picture_drawing_svg($svg, 600, null)), 0, 2), 'the height follows');
	pg_assert_same(array(150, 100), array_slice($size(pg_picture_drawing_svg($svg, null, 100)), 0, 2), 'the width follows');
	pg_assert_same(array(900, 400), array_slice($size(pg_picture_drawing_svg($svg, 900, 400)), 0, 2), 'both sides');
	pg_assert_same(40.0, (float) $size(pg_picture_drawing_svg($svg, 600, null))[2], 'its words grow with it');
	pg_assert_same(40.0, (float) $size(pg_picture_drawing_svg(picture_drawing_test_svg('width="300" height="200"'), 600, 400))[2], 'without a view box its own size is one');
	pg_assert_same('<svg', pg_picture_drawing_svg('<svg', 600, 400), 'unreadable: left for the sanitizer to refuse');

	$typed = '<!DOCTYPE svg>' . $svg;
	pg_assert_same($typed, pg_picture_drawing_svg($typed, 600, 400), 'a document type is never read');
}

function test_picture_drawing_waits_only_with_its_own_mark()
{
	$doc = array('v' => 1, 'picture' => 'pending', 'by' => pg_picture_drawing_by());

	pg_assert_true(pg_picture_drawing_waits($doc, 'agent'), 'a drawing into Files');
	pg_assert_true(pg_picture_drawing_waits(json_decode(json_encode($doc)), 'agent'), 'decoded as objects');
	pg_assert_false(pg_picture_drawing_waits($doc, 'save'), 'a person\'s save that carried the mark');
	pg_assert_false(pg_picture_drawing_waits(array('picture' => 'pending'), 'agent'), 'a talk\'s or the Studio\'s picture, drawn by its own screen');
	pg_assert_false(pg_picture_drawing_waits(array('picture' => 'pending', 'by' => array('id' => 1, 'kind' => 'app', 'handle' => 'files')), 'agent'), 'a channel\'s canvas');
	pg_assert_false(pg_picture_drawing_waits(array('by' => pg_picture_drawing_by()), 'agent'), 'drawn');
}

function test_picture_drawing_query_reads_the_mark_not_the_words()
{
	$sql = pg_picture_drawing_sql(50);
	$found = preg_match("/LIKE '%(.+)%'/", $sql, $m) === 1;
	$doc = array('picture' => 'pending', 'by' => pg_picture_drawing_by(), 'layers' => array());
	$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	pg_assert_true($found, 'the mark in the document');
	pg_assert_contains($m[1], json_encode($doc, $flags), 'as a kept document spells it');
	pg_assert_false(strpos(json_encode(array('layers' => array(array('text' => $m[1]))), $flags), $m[1]) !== false, 'not found in a text that says the same');
	pg_assert_contains("v.source = 'agent'", $sql, 'agents\' versions only');
	pg_assert_true(pg_picture_drawing_mark_path() !== pg_picture_tr_mark_path(), 'a mark of its own: an empty translation queue does not clear it');
}

function test_api_file_drawing_names_an_unknown_layer_field()
{
	$fields = array_keys(api_file_drawing_layer_fields());

	pg_assert_true(in_array('text', $fields, true) && in_array('x1', $fields, true), 'draw_picture\'s own fields');
	pg_assert_same('', api_file_drawing_unknown_field(array(array('type' => 'text', 'text' => 'A')), $fields), 'known');
	pg_assert_same('layers[1].colour', api_file_drawing_unknown_field(array(array('type' => 'text'), array('type' => 'text', 'colour' => '#000')), $fields), 'by its name and place');
}

function test_api_file_drawing_route_declares_the_layers_it_takes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	$route = null;

	foreach (api_schema() as $row) {
		$route = ($row['id'] === 'files.drawings.create') ? $row : $route;
	}

	$params = array_column($route['params'], null, 'name');

	pg_assert_same(api_file_drawing_layer_fields(), $params['layers']['of'], 'the fields and types of draw_picture\'s layers');
	pg_assert_same(PG_DESIGN_AI_PICTURE_LAYERS, $params['layers']['max_items'], 'as many layers');
	pg_assert_same(array(PG_DESIGN_AI_PICTURE_SIDE_MIN, PG_DESIGN_AI_PICTURE_SIDE_MAX), array($params['width']['min'], $params['width']['max']), 'the same sizes');
	pg_assert_same('files:write', $route['scope'], 'the right to add files');
	pg_assert_true($route['dry_run'], 'with a rehearsal');
}

function test_api_file_drawing_board()
{
	pg_assert_same(array(1200, 600), api_file_drawing_board(null, null, null), 'nothing given');
	pg_assert_same(array(350, 280), api_file_drawing_board(null, null, array(350, 280)), 'the file\'s size');
	pg_assert_same(array(4000, 2000), api_file_drawing_board(null, null, array(8000, 4000)), 'a larger file fitted');
	pg_assert_same(array(700, 560), api_file_drawing_board(700, null, array(350, 280)), 'the height follows the file');
	pg_assert_same(array(250, 200), api_file_drawing_board(null, 200, array(350, 280)), 'the width follows the file');
	pg_assert_same(array(800, 300), api_file_drawing_board(800, 300, array(350, 280)), 'both asked for');
	pg_assert_same(null, api_file_drawing_board(10, null, null), 'too small');
	pg_assert_same(null, api_file_drawing_board(null, 4001, null), 'too large');
}

function test_api_file_drawing_file_lies_under_the_drawing()
{
	$made = ws_canvas_from_svg(picture_drawing_test_svg('viewBox="0 0 400 200"', '<circle cx="50" cy="50" r="40"/><text x="10" y="40" font-family="Roboto">Hello</text>'), '', 'words');
	$doc = api_file_drawing_with_base($made['doc'], array('id' => 7, 'url' => '/photo.jpg', 'name' => 'photo.jpg', 'width' => 400, 'height' => 400));

	pg_assert_same(array('image', 'svg', 'text'), array_column(json_decode(json_encode($doc->layers), true), 'type'), 'the file first');
	pg_assert_same(3, count(array_unique(array_column(json_decode(json_encode($doc->layers), true), 'id'))), 'every id its own');
	pg_assert_same(array(400.0, 400.0, -100.0), array((float) $doc->layers[0]->w, (float) $doc->layers[0]->h, (float) $doc->layers[0]->y), 'covering the board');
	pg_assert_true(pg_image_editor_canvas_doc_json($doc) !== '', 'a document that can be kept');
}

function test_api_file_drawing_refusals_say_which_layer()
{
	$catalog = array('roboto' => 'Roboto');
	$made = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array(array('type' => 'text', 'text' => 'A'), array('type' => 'shape', 'shape' => 'blob')), $catalog);

	pg_assert_same(array('shape', 1), array($made['code'], $made['at']), 'the code and the place');
	pg_assert_same(0, strpos(api_file_drawing_refusal($made), 'layers[1]: '), 'named in the answer');
	pg_assert_false(strpos(api_file_drawing_refusal($made), 'Nothing was drawn') !== false, 'not the words written for a model of the Studio');

	$many = pg_design_ai_picture_doc(400, 200, '#ffffff', null, array_fill(0, 13, array('type' => 'text', 'text' => 'A')), $catalog);
	pg_assert_same('layers', $many['code'], 'too many');
	pg_assert_contains('12', api_file_drawing_refusal($many), 'with the limit');
}
