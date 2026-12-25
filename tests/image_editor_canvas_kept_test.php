<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reason a canvas's save gives when its layers cannot be kept:
 * pg_image_editor_canvas_unkept_why(), its sentences and the answer of
 * pg_image_editor_save_canvas().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A canvas document of the given layers (and scenes, defs), as objects.
function image_editor_canvas_kept_doc($layers, $more = array())
{
	return json_decode(json_encode(array('v' => 1, 'source' => null, 'artboard' => array('width' => 400, 'height' => 300, 'background' => '#ffffff'), 'layers' => $layers) + $more));
}

function image_editor_canvas_kept_svg($markup)
{
	return array('id' => 's1', 'type' => 'svg', 'markup' => $markup, 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100);
}

function test_image_editor_canvas_kept_reasons()
{
	$text = array('id' => 't1', 'type' => 'text', 'text' => 'Hello', 'x' => 10, 'y' => 10, 'w' => 100, 'h' => 40);
	$pixels = 'data:image/png;base64,iVBORw0KGgo=';
	$picture = '<g><image href="' . $pixels . '" width="10" height="10"/></g>';
	$photo = array('id' => 'p1', 'type' => 'image', 'src' => $pixels, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10);
	$large = array('id' => 't2', 'type' => 'text', 'text' => str_repeat('word ', 220000), 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10);

	pg_assert_same('', pg_image_editor_canvas_unkept_why(image_editor_canvas_kept_doc(array($text))), 'a canvas that can be kept has no reason');
	pg_assert_same('too_large', pg_image_editor_canvas_unkept_why(image_editor_canvas_kept_doc(array($large))), 'over 1 MB');
	pg_assert_same('svg_picture', pg_image_editor_canvas_unkept_why(image_editor_canvas_kept_doc(array($text, image_editor_canvas_kept_svg($picture)))), 'a picture inside an SVG');
	pg_assert_same('svg_picture', pg_image_editor_canvas_unkept_why(image_editor_canvas_kept_doc(array($text), array('scenes' => array(array('id' => 'a'), array('id' => 'b', 'layers' => array(image_editor_canvas_kept_svg($picture))))))), 'in a closed scene too');
	pg_assert_same('svg_picture', pg_image_editor_canvas_unkept_why(image_editor_canvas_kept_doc(array($large, image_editor_canvas_kept_svg($picture)))), 'the picture is named before the size');
	pg_assert_same('picture', pg_image_editor_canvas_unkept_why(image_editor_canvas_kept_doc(array($photo))), 'a picture layer that did not become a file');
	pg_assert_same('failed', pg_image_editor_canvas_unkept_why(null), 'no document');
}

// Each reason has its own sentence; kept has none.
function test_image_editor_canvas_kept_sentences()
{
	$said = array();

	foreach (array('too_large', 'svg_picture', 'picture', 'no_versions', 'failed') as $why) {
		$said[] = pg_image_editor_canvas_why_text($why);
	}

	pg_assert_same('', pg_image_editor_canvas_why_text(''), 'kept says nothing');
	pg_assert_false(in_array('', $said, true), 'every reason has a sentence');
	pg_assert_same(5, count(array_unique($said)), 'each its own');
}

// Without the versions table the keep answers false and says why; the save
// hands kept, why and its sentence to the editor.
function test_image_editor_canvas_kept_answer()
{
	if (!pg_file_versions_ready()) {
		$why = null;

		pg_assert_false(pg_image_editor_canvas_keep(5, null, 1, 'new', false, 0, $why), 'not kept');
		pg_assert_same('no_versions', $why, 'no versions here');
	}

	$save = pg_test_function_source('pg_image_editor_save_canvas');

	pg_assert_contains("\$record[0]['kept'] = \$kept;", $save, 'kept');
	pg_assert_contains("\$record[0]['why'] = \$why;", $save, 'the code');
	pg_assert_contains("\$record[0]['why_text'] = pg_image_editor_canvas_why_text(\$why);", $save, 'the sentence');
}
