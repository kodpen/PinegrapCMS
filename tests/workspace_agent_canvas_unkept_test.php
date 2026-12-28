<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A canvas's pictures and layers when it is kept in the Workspace: the same
 * picture on two layers is one file (ws_canvas_pictures_keep()), and a
 * canvas an agent or Pinegrap AI draws or changes says why its layers were
 * not kept (api_canvas.php, api_canvases.php, canvas_ai.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');

// Two layers of equal bytes under other names, one of its own bytes.
function test_workspace_agent_canvas_unkept_same_picture_is_one_file()
{
	$dir = sys_get_temp_dir() . '/pgwssame' . bin2hex(random_bytes(6));
	mkdir($dir);

	eval('namespace PgTestCanvasSamePicture;
		const PATH = "/";
		const FILE_DIRECTORY_PATH = ' . var_export($dir, true) . ';
		class S { public static $rows = array(); }
		function db_value() { return 5; }
		function pg_image_settings() { return array("upload_max_dimension" => 0, "resize_quality" => 80); }
		function get_unique_name($given) { static $n = 0; $n++; return $n . "-" . $given["name"]; }
		function pg_upload_name_blocked() { return false; }
		function pg_image_editor_take_picture($data, $path) { return (bool) file_put_contents($path, $data); }
		function pg_image_upload_cap_apply() { return true; }
		function pg_photo_location_clean_file() { return true; }
		function ws_upload_max_bytes() { return 9000000; }
		function pg_db_guard_wait_back() {}
		function pg_file_record_new($path, $name) { S::$rows[] = $name; return 40 + count(S::$rows); }
		' . pg_test_function_source('ws_canvas_pictures_keep'));

	$one = 'data:image/png;base64,' . base64_encode('one');
	$two = 'data:image/png;base64,' . base64_encode('two');
	$doc = json_decode(json_encode(array('layers' => array(
		array('id' => 'a', 'type' => 'image', 'src' => $one),
		array('id' => 'b', 'type' => 'image', 'src' => $one),
		array('id' => 'c', 'type' => 'image', 'src' => $two)))));
	$saved = \PgTestCanvasSamePicture\ws_canvas_pictures_keep(3, $doc, array(
		array('id' => 'a', 'name' => 'sea.png', 'data' => $one),
		array('id' => 'b', 'name' => 'copy.png', 'data' => $one),
		array('id' => 'c', 'name' => 'hill.png', 'data' => $two)), 7);
	$files = glob($dir . '/*');
	array_map('unlink', $files);
	rmdir($dir);

	pg_assert_same(2, count(\PgTestCanvasSamePicture\S::$rows), 'two rows for two pictures');
	pg_assert_same(2, count($files), 'two files');
	pg_assert_same(array('a', 'b', 'c'), array_keys($saved), 'every layer is answered');
	pg_assert_same($saved['a'], $saved['b'], 'one file for equal bytes');
	pg_assert_same(array(41, 41, 42), array_map(function ($l) { return $l->fileId; }, $doc->layers), 'the layers point at them');
	pg_assert_same($doc->layers[0]->src, $doc->layers[1]->src, 'and at one address');
}

// Each reason has its own sentence, which claims no picture and no change.
function test_workspace_agent_canvas_unkept_sentences()
{
	$said = array();

	foreach (array('too_large', 'svg_picture', 'picture', 'no_versions', 'failed') as $why) {
		$said[] = $text = pg_image_editor_canvas_layers_why_text($why);
		pg_assert_true($text !== '', $why . ' has a sentence');
		pg_assert_false(strpos($text, 'The picture is'), $why . ' does not say that a picture is there');
	}

	pg_assert_same(5, count(array_unique($said)), 'each its own');
	pg_assert_same('', pg_image_editor_canvas_layers_why_text(''), 'kept says nothing');
}

// A canvas over the limit is not told to have a picture inside its SVG.
function test_workspace_agent_canvas_unkept_large_canvas_is_named()
{
	$layer = array('id' => 'l0', 'type' => 'svg', 'markup' => '<svg xmlns="http://www.w3.org/2000/svg"><path d="' . str_repeat('M1 1', 300000) . '"/></svg>');
	$doc = json_decode(json_encode(array('v' => 1, 'artboard' => array('width' => 100, 'height' => 100, 'background' => '#ffffff'), 'layers' => array($layer))));

	pg_assert_contains('1 MB', pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)));
}

// Every keep of the three files takes the reason and hands it on.
function test_workspace_agent_canvas_unkept_every_way_says_why()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/workspace/';

	foreach (array('api_canvas.php' => 2, 'api_canvas_starts.php' => 1, 'api_canvases.php' => 1, 'canvas_ai.php' => 2) as $file => $keeps) {
		$source = (string) file_get_contents($dir . $file);

		pg_assert_same($keeps, preg_match_all('/pg_image_editor_canvas_keep\(\(/', $source), $file . ' keeps');
		pg_assert_same($keeps, preg_match_all('/pg_image_editor_canvas_keep\([^;{]*, \$why\)\) \{/', $source), $file . ' takes the reason');
		pg_assert_false(strpos($source, "ws_canvas_from_svg_error_text('not_kept')"), $file . ' has no one reason for all');
	}

	$create = pg_test_function_source('ws_api_canvases_create');

	pg_assert_contains("'layers_kept' => (\$why === '')", $create, 'the answer says whether');
	pg_assert_contains("'layers_why'  => pg_image_editor_canvas_layers_why_text(\$why)", $create, 'and why');
	pg_assert_contains('pg_image_editor_canvas_layers_why_text($why)', pg_test_function_source('ws_api_canvas_keep_failed'), 'a refused change');
	pg_assert_contains('pg_image_editor_canvas_layers_why_text($why)', pg_test_function_source('ws_api_canvas_drawing_add'), 'a drawing added');
	pg_assert_same(2, substr_count(pg_test_function_source('ws_canvas_ai_tool_run'), 'pg_image_editor_canvas_layers_why_text($why)'), 'the assistant, drawn and changed');
}
