<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the canvas's ready content in the external API and MCP:
 * Tabler icons added and restyled (canvas_tabler.php), the text styles and
 * font pairs (canvas_styles.php), a design file's pages as the scenes of
 * one canvas (canvas_design.php), and the rows of the routes and tools.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

// A blank 600 x 300 canvas with one svg layer l0.
function workspace_canvas_ready_doc()
{
	return json_decode(json_encode(ws_canvas_from_svg('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="300"><rect width="600" height="300" fill="#eeeeee"/></svg>')['doc']), true);
}

function test_workspace_canvas_ready_tabler_list()
{
	$icons = ws_canvas_tabler_icons();
	pg_assert_true(count($icons) > 1000, 'the Tabler file is read');
	pg_assert_true(isset($icons['a-b']), 'a known icon');

	$checked = ws_canvas_tabler_checked(array('icons' => array('ok' => 'M1 2l3 4', 'Bad' => 'M1 2', 'evil' => 'M1 2"/><script', 'no-move' => 'l1 2', 'long' => 'M' . str_repeat('1 ', 2100))));
	pg_assert_same(array('ok' => 'M1 2l3 4'), $checked, 'a name [a-z0-9-] and a path of path commands, starting with a move, as M.tablerIcons()');
	pg_assert_same(array(), ws_canvas_tabler_checked(array('icons' => array('M1'))), 'a list is no map');

	pg_assert_same(array('a-b', 'a-b', 'a-b', ''), array(ws_canvas_tabler_name('tabler:a-b'), ws_canvas_tabler_name('ti-a-b'), ws_canvas_tabler_name(' A-B ', 'tabler'), ws_canvas_tabler_name('a-b')), 'a Tabler name by its prefix or by set');
	pg_assert_same(array(0.5, 3.0, 1.25, 2.0), array(ws_canvas_tabler_width(0.1), ws_canvas_tabler_width(9), ws_canvas_tabler_width(1.3), ws_canvas_tabler_width(2)), 'the stroke width snapped to its step within its range');
}

function test_workspace_canvas_ready_tabler_markup()
{
	$markup = ws_canvas_tabler_markup('M1 2l3 4', '#ff0000', 2);
	pg_assert_same('<path d="M1 2l3 4" fill="none" stroke="#ff0000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>', $markup, 'as M.tablerMarkup() writes it');
	pg_assert_same(array('color' => '#ff0000', 'width' => 2.0), ws_canvas_tabler_paint($markup), 'its paint read back');
	pg_assert_same(null, ws_canvas_tabler_paint('<path d="M1 2"/>'), 'other markup has none');
	pg_assert_same(ws_canvas_tabler_markup('M1 2l3 4', '#00aa00', 2.5), ws_canvas_tabler_repaint($markup, '#00aa00', 2.5), 'repainted');
	pg_assert_same(ws_canvas_tabler_markup('M1 2l3 4', '#ff0000', 1), ws_canvas_tabler_repaint($markup, null, 1), 'the colour kept');
}

function test_workspace_canvas_ready_tabler_add_and_style()
{
	$done = ws_canvas_edit_apply(workspace_canvas_ready_doc(), array(
		array('op' => 'add', 'type' => 'icon', 'icon' => 'tabler:a-b', 'color' => '#336699', 'name' => 'ab'),
		array('op' => 'add', 'type' => 'icon', 'set' => 'tabler', 'icon' => 'a-b', 'stroke' => 1, 'x' => 0, 'y' => 0),
		array('op' => 'add', 'type' => 'icon', 'icon' => 'bar-chart'),
	));
	pg_assert_same('', $done['error'], 'added');
	$layers = $done['doc']['layers'];
	$icon = $layers[1];

	pg_assert_same(array('svg', 'path', 'a-b', 'ab', 60, 60, 270, 120), array($icon['type'], $icon['kind'], $icon['tabler'], $icon['name'], $icon['w'], $icon['h'], $icon['x'], $icon['y']), 'an svg path layer, a fifth of the shorter side, centred, as M.tablerLayer()');
	pg_assert_same(array('x' => 0, 'y' => 0, 'w' => 24, 'h' => 24), $icon['vb'], 'in the icons\' own box');
	pg_assert_same(array('color' => '#336699', 'width' => 2.0), ws_canvas_tabler_paint($icon['markup']), 'its colour, drawn at 2');
	pg_assert_same(array('color' => '#212529', 'width' => 1.0), ws_canvas_tabler_paint($layers[2]['markup']), 'the editor\'s colour and the width given');
	pg_assert_same('glyph', $layers[3]['type'], 'a Bootstrap icon as before');

	$styled = ws_canvas_edit_apply($done['doc'], array(array('op' => 'style', 'layer' => 'ab', 'color' => '#000000', 'stroke' => 3, 'opacity' => 0.5)));
	pg_assert_same('', $styled['error'], 'styled');
	pg_assert_same(array('color' => '#000000', 'width' => 3.0), ws_canvas_tabler_paint($styled['doc']['layers'][1]['markup']), 'repainted');
	pg_assert_same(0.5, $styled['doc']['layers'][1]['opacity'], 'any layer\'s opacity');

	foreach (array(
		array(array('op' => 'add', 'type' => 'icon', 'icon' => 'tabler:nowhere-at-all'), 'icon'),
		array(array('op' => 'add', 'type' => 'icon', 'set' => 'other', 'icon' => 'a-b'), 'icon'),
		array(array('op' => 'add', 'type' => 'icon', 'icon' => 'tabler:a-b', 'stroke' => 'thick'), 'style'),
		array(array('op' => 'style', 'layer' => 'ab', 'font' => 'sans'), 'style'),
		array(array('op' => 'style', 'layer' => 'l0', 'color' => '#000000'), 'style'),
	) as $case) {
		$doc = ($case[0]['op'] === 'style') ? $done['doc'] : workspace_canvas_ready_doc();
		pg_assert_same($case[1], ws_canvas_edit_apply($doc, array($case[0]))['error'], 'refused: ' . json_encode($case[0]));
	}

	$read = ws_canvas_layer_read($icon);
	pg_assert_same('a-b', $read['tabler'], 'the read names the Tabler icon');
	pg_assert_same(null, ws_canvas_layer_read($layers[0])['tabler'], 'none on another layer');
}

function test_workspace_canvas_ready_text_presets()
{
	$styles = ws_canvas_styles_text();
	pg_assert_same(array('heading', 'subheading', 'body'), array_column($styles, 'preset'), 'the Text panel\'s three styles');
	pg_assert_same(array(0.1, 700, 1.1), array($styles[0]['size_share'], $styles[0]['weight'], $styles[0]['lineHeight']), 'as M.textPreset() holds them');

	$done = ws_canvas_edit_apply(workspace_canvas_ready_doc(), array(
		array('op' => 'add', 'type' => 'text', 'text' => 'Title', 'preset' => 'heading'),
		array('op' => 'add', 'type' => 'text', 'text' => 'Body', 'preset' => 'body', 'size' => 20, 'align' => 'left'),
	));
	pg_assert_same('', $done['error'], 'added');
	$heading = $done['doc']['layers'][1];
	pg_assert_same(array(30, 700, 1.1, 'center'), array($heading['size'], $heading['weight'], $heading['lineHeight'], $heading['align']), 'a heading a tenth of the shorter side, centred');
	$body = $done['doc']['layers'][2];
	pg_assert_same(array(20, 400, 1.4, 'left'), array($body['size'], $body['weight'], $body['lineHeight'], $body['align']), 'the operation\'s own look over the style');
	pg_assert_same(12, ws_canvas_styles_size(0.035, 100, 100), 'never under 12 pixels');

	pg_assert_same('preset', ws_canvas_edit_apply(workspace_canvas_ready_doc(), array(array('op' => 'add', 'type' => 'text', 'text' => 'a', 'preset' => 'title')))['error'], 'an unknown style is refused');
}

function test_workspace_canvas_ready_font_pairs()
{
	$known = array('playfair display' => 'Playfair Display', 'inter' => 'Inter');
	$pairs = ws_canvas_styles_font_pairs(array('pairs' => array(
		array('id' => 'classic', 'head' => array('family' => 'Playfair Display', 'weight' => 700, 'text' => 'fontPairClassicHead'), 'line' => array('family' => 'Inter', 'weight' => 450, 'text' => 'fontPairClassicLine')),
		array('id' => 'classic', 'head' => array('family' => 'Inter', 'weight' => 700, 'text' => 'fontPairAHead'), 'line' => array('family' => 'Inter', 'weight' => 400, 'text' => 'fontPairALine')),
		array('id' => 'gone', 'head' => array('family' => 'Nowhere', 'weight' => 700, 'text' => 'fontPairBHead'), 'line' => array('family' => 'Inter', 'weight' => 400, 'text' => 'fontPairBLine')),
	)), $known);
	pg_assert_same(1, count($pairs), 'ids once, families of the catalogue, as M.fontPairs()');
	pg_assert_same(array('g:Playfair Display', 700, 0.09, 1.1), array($pairs[0]['head']['font'], $pairs[0]['head']['weight'], $pairs[0]['head']['size_share'], $pairs[0]['head']['lineHeight']), 'the heading');
	pg_assert_same(array('g:Inter', 400, 0.04, 1.3), array($pairs[0]['line']['font'], $pairs[0]['line']['weight'], $pairs[0]['line']['size_share'], $pairs[0]['line']['lineHeight']), 'the line, an unknown weight as 400');

	$shipped = ws_canvas_styles_font_pairs(json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/canvas/font-pairs.json'), true), ws_canvas_split_google_fonts());
	pg_assert_same(12, count($shipped), 'the shipped pairs all pass');
}

function test_workspace_canvas_ready_design_scenes()
{
	$page = function ($background, $text) {
		return array('v' => 1, 'artboard' => array('width' => 1920, 'height' => 1080, 'background' => $background), 'layers' => array(array('id' => 'l0', 'type' => 'text', 'text' => $text)));
	};

	$one = ws_canvas_design_doc(array(array('n' => 1, 'doc' => $page('#ffffff', 'A'))));
	pg_assert_true(!isset($one['scenes']), 'one page is a canvas without scenes');
	pg_assert_same('A', $one['layers'][0]['text'], 'its layers');

	$doc = ws_canvas_design_doc(array(array('n' => 2, 'doc' => $page('#000000', 'A')), array('n' => 5, 'doc' => $page(null, 'B')), array('n' => 6, 'doc' => $page('#112233', 'C'))));
	pg_assert_same(array('s1', 's2', 's3'), array_column($doc['scenes'], 'id'), 'a scene a page, in order, as designScenes()');
	pg_assert_same('s1', $doc['scene'], 'the first one open');
	pg_assert_same(array('A', '#000000'), array($doc['layers'][0]['text'], $doc['artboard']['background']), 'the open scene is the first page');
	pg_assert_same(array('B', '#ffffff'), array($doc['scenes'][1]['layers'][0]['text'], $doc['scenes'][1]['background']), 'a page without a colour on white');
	pg_assert_same('C', $doc['scenes'][2]['layers'][0]['text'], 'the last page');

	pg_assert_same(array(1, 3), ws_canvas_design_pages(array(3, 1, 3), 4), 'pages sorted, once each');
	pg_assert_same(false, ws_canvas_design_pages(array(9), 4), 'a page the file lacks');
	pg_assert_same(range(1, 4), ws_canvas_design_pages(null, 4), 'every page when none are named');
	pg_assert_same('scenes', ws_canvas_design_pages_refusal(range(1, 31)), 'more pages than a canvas holds scenes');
	pg_assert_same('', ws_canvas_design_pages_refusal(range(1, 30)), 'thirty fit');
}

function test_workspace_canvas_ready_rows()
{
	$routes = array_column(ws_canvas_api_routes(), null, 'id');
	pg_assert_true(isset($routes['workspace.canvas.styles']), 'the styles route');
	pg_assert_same(array('GET', '/workspace/canvas/styles', 'workspace:read'), array($routes['workspace.canvas.styles']['method'], $routes['workspace.canvas.styles']['path'], $routes['workspace.canvas.styles']['scope']), 'read with workspace:read');

	$create = array_column($routes['workspace.channels.canvases.create']['params'], null, 'name');
	pg_assert_true(isset($create['design'], $create['pages']), 'a canvas made from a design file');

	$of = array_column($routes['workspace.messages.canvas.edit']['params'], null, 'name')['operations']['of'];
	foreach (array('set', 'preset') as $field) {
		pg_assert_true(isset($of[$field]), 'an operation takes ' . $field);
	}

	$returns = ws_api_canvas_returns();
	pg_assert_true(isset($returns['layers'][0]['tabler']), 'the read names a Tabler icon');

	$tools = ws_canvas_ai_tools(function ($name, $description) {
		return array('name' => $name, 'description' => $description);
	});
	pg_assert_true(strpos($tools[2]['description'], 'tabler:') !== false, 'edit_canvas names the Tabler icons');
	pg_assert_true(strpos($tools[2]['description'], 'preset') !== false, 'edit_canvas names the text styles');
	pg_assert_true(strpos(ws_canvas_edit_error_text('icon'), 'Tabler') !== false, 'the refusal names both sets');
}

// The editor's model makes the same Tabler layer, repaint and canvas of
// scenes as the server's twins, run under Node where it is installed.
function test_workspace_canvas_ready_match_the_editors_model()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$icon = ws_canvas_edit_apply(workspace_canvas_ready_doc(), array(array('op' => 'add', 'type' => 'icon', 'icon' => 'tabler:a-b', 'color' => '#336699')))['doc']['layers'][1];
	$page = function ($background, $text) {
		return array('artboard' => array('width' => 1920, 'height' => 1080, 'background' => $background), 'layers' => array(array('id' => 'l0', 'type' => 'text', 'text' => $text)));
	};
	$pages = array(array('n' => 1, 'doc' => $page('#000000', 'A')), array('n' => 2, 'doc' => $page(null, 'B')), array('n' => 3, 'doc' => $page('#112233', 'C')));
	$d = ws_canvas_tabler_icons()['a-b'];

	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var D = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_design.js') . ');' . "\n"
		. 'var l = M.tablerLayer("a-b", ' . json_encode($d) . ', { x: 0, y: 0, w: 600, h: 300 }, [300, 150], "#336699");' . "\n"
		. 'console.log(JSON.stringify({ layer: l, repaint: M.tablerRepaint(l.markup, "#000000", 2.6), scenes: D.designScenes(M, ' . json_encode($pages) . ') }));';
	$file = @tempnam(sys_get_temp_dir(), 'pgready');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the model ran: ' . implode("\n", array_slice($out, 0, 8)));
	$model = json_decode(implode("\n", $out), true);

	foreach (array('type', 'kind', 'tabler', 'markup', 'vb', 'x', 'y', 'w', 'h', 'rot', 'opacity') as $key) {
		pg_assert_true($model['layer'][$key] == $icon[$key], 'the Tabler layer\'s ' . $key . ' as M.tablerLayer()');
	}

	pg_assert_same($model['repaint'], ws_canvas_tabler_repaint($icon['markup'], '#000000', 2.6), 'repainted as M.tablerRepaint()');
	pg_assert_same(json_encode($model['scenes']), json_encode(ws_canvas_design_doc($pages)), 'the pages as scenes as designScenes()');
}
