<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an agent's SVG with its words apart
 * (includes/workspace/canvas_split_words.php): the texts and pictures taken
 * at any depth, where the art is cut for them, the reason each one left in
 * the drawing is told with, and the routes and tools that take the word.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

function workspace_canvas_words_svg($body, $attrs = '')
{
	return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 400 200" width="400" height="200" font-family="Inter"' . $attrs . '>' . $body . '</svg>';
}

// The document's layers and the report of a drawing.
function workspace_canvas_words_made($body, $resolve = null)
{
	$made = ws_canvas_from_svg(workspace_canvas_words_svg($body), '', 'words', $resolve);

	if (empty($made['doc']) || !isset($made['words'])) {
		return array(array(), array('texts' => -1, 'texts_left' => array(), 'pictures_left' => array()));
	}

	return array(json_decode(json_encode($made['doc']), true)['layers'], $made['words']);
}

// The layers in a word: a for a piece of the art, t for a text, p for a picture.
function workspace_canvas_words_order($layers)
{
	$letters = array('svg' => 'a', 'text' => 't', 'image' => 'p');

	return implode('', array_map(function ($l) use ($letters) { return $letters[$l['type']] ?? '?'; }, $layers));
}

function workspace_canvas_words_scene($name)
{
	return file_get_contents(dirname(__FILE__) . '/fixtures/canvas_words/' . $name);
}

function test_workspace_canvas_words_scene()
{
	$made = ws_canvas_from_svg(workspace_canvas_words_scene('scene.svg'), '#ffffff', 'words');
	$doc = json_decode(json_encode($made['doc'] ?? array()), true);
	$layers = $doc['layers'] ?? array();
	$texts = array_values(array_filter($layers, function ($l) { return $l['type'] === 'text'; }));

	pg_assert_same(10, count($texts), 'ten of the thirteen texts are text layers');
	pg_assert_same(array(
		'texts' => 10,
		'texts_left' => array(
			array('text' => 'Tarih yeni, metin eski', 'reason' => 'part'),
			array('text' => 'TR', 'reason' => 'slant'),
			array('text' => 'EN', 'reason' => 'slant'),
		),
		'pictures_left' => array(),
	), $made['words'] ?? null, 'the rest are named with the reason');
	pg_assert_true(count($layers) - count($texts) <= 8, 'at most eight pieces of art');

	$last = $layers ? end($layers) : array();
	pg_assert_same(array('svg', 'soft-light'), array($last['type'] ?? '', $last['blend'] ?? ''), 'the grain over everything stays above the texts with its blend');

	foreach ($texts as $text) {
		if ($text['text'] === 'Montaj') {
			pg_assert_same(array(-3, 700, 'g:Inter'), array((int) round($text['rot']), $text['weight'], $text['font']), 'a text of a turned group');
		}
	}
}

function test_workspace_canvas_words_plain_scene()
{
	$made = ws_canvas_from_svg(workspace_canvas_words_scene('scene-plain.svg'), '#ffffff', 'words');
	$layers = json_decode(json_encode($made['doc'] ?? array()), true)['layers'] ?? array();

	pg_assert_same('a' . str_repeat('t', 14), workspace_canvas_words_order($layers), 'one piece of art under all fourteen texts');
	pg_assert_same(array('texts' => 14, 'texts_left' => array(), 'pictures_left' => array()), $made['words'] ?? null, 'nothing left');
}

// The words one and split answer what they did, and no report.
function test_workspace_canvas_words_other_modes()
{
	$svg = workspace_canvas_words_scene('scene-plain.svg');

	pg_assert_same(array('words', 'split', 'one', 'one', null), array(ws_canvas_split_mode('words'), ws_canvas_split_mode('split'), ws_canvas_split_mode('one'), ws_canvas_split_mode(''), ws_canvas_split_mode('letters')), 'the words taken');
	pg_assert_same(array(1, false), array(count(json_decode(json_encode(ws_canvas_from_svg($svg, '')['doc']), true)['layers']), isset(ws_canvas_from_svg($svg, '')['words'])), 'one');
	pg_assert_same(false, isset(ws_canvas_from_svg($svg, '', true)['words']), 'split');
}

// Place and look come from the groups and from rules, as a browser ranks them.
function test_workspace_canvas_words_look()
{
	list($layers, $report) = workspace_canvas_words_made(
		'<style>.big{font-size:20px;fill:#222222}#one{fill:#333333}tspan{font-style:italic}</style>'
		. '<g transform="translate(100 50)" opacity="0.5"><g transform="scale(2)" font-weight="700">'
		. '<text id="one" class="big" x="10" y="20" fill="#999999">First</text>'
		. '<text class="big" x="10" y="45" opacity="0.5" style="fill:#444444">Second</text>'
		. '<text class="big" x="10" y="60" fill="#999999"><tspan>Third</tspan></text></g></g>');

	pg_assert_same(3, $report['texts'], 'three texts two groups deep');

	$by = array_column($layers, null, 'text');
	$got = array();

	foreach (array('First', 'Second', 'Third') as $word) {
		$l = $by[$word] ?? array();
		$got[] = array($l['color'] ?? '', $l['size'] ?? 0, $l['weight'] ?? 0, $l['opacity'] ?? 0, round($l['x'] ?? 0), $l['italic'] ?? null);
	}

	pg_assert_true($got == array(
		array('#333333', 40, 700, 0.5, 120.0, false),
		array('#444444', 40, 700, 0.25, 120.0, false),
		array('#222222', 40, 700, 0.5, 120.0, true),
	), 'an id over a class over an attribute, a style over all, an element rule: ' . json_encode($got));
	pg_assert_same('one', $by['First']['name'] ?? '', 'named by its id');
}

function test_workspace_canvas_words_gradient_and_outline()
{
	list($layers) = workspace_canvas_words_made('<defs><linearGradient id="g"><stop offset="0" stop-color="#ff0000"/><stop offset="1" stop-color="#0000ff"/></linearGradient></defs>'
		. '<g><text x="10" y="50" font-size="40" fill="url(#g)">Glow</text><text x="10" y="150" font-size="40" fill="#ffffff" stroke="#112233" stroke-width="4">Edge</text></g>');
	$by = array_column($layers, null, 'text');

	pg_assert_same('text', $by['Glow']['type'] ?? '', 'a gradient over the whole text');
	pg_assert_same(array('#ff0000', '#0000ff'), array_column($by['Glow']['grad']['stops'] ?? array(), 'color'), 'its stops');
	pg_assert_true(($by['Edge']['outline'] ?? null) == array('color' => '#112233', 'width' => 0.05), 'half the stroke, in parts of the size');
}

// The art is cut only before what covers a text.
function test_workspace_canvas_words_cuts()
{
	$text = '<text x="20" y="60" font-size="20">Under</text>';
	$cases = array(
		'at'    => '<rect width="400" height="200" fill="#eee"/>' . $text . '<rect x="300" y="120" width="50" height="50"/>',
		'ata'   => '<rect width="400" height="200" fill="#eee"/>' . $text . '<rect x="30" y="50" width="50" height="50"/><circle cx="350" cy="150" r="20"/>',
		'atat'  => '<rect width="400" height="200" fill="#eee"/>' . $text . '<rect x="30" y="50" width="50" height="50"/><text x="200" y="150" font-size="20">Free</text>',
		'atta'  => '<rect width="400" height="200" fill="#eee"/>' . $text . '<rect x="300" y="10" width="9" height="9"/><text x="200" y="150" font-size="20">Two</text><rect x="20" y="40" width="300" height="120"/>',
	);

	foreach ($cases as $order => $body) {
		list($layers, $report) = workspace_canvas_words_made($body);
		pg_assert_same($order, workspace_canvas_words_order($layers), $order);
		pg_assert_same(array(), $report['texts_left'], $order . ': nothing left');
	}

	// A frame without a fill covers with its lines only.
	list($layers) = workspace_canvas_words_made($text . '<rect x="5" y="5" width="390" height="190" fill="none" stroke="#000"/>');
	pg_assert_same('at', workspace_canvas_words_order($layers), 'a frame around the text');

	// Two texts over each other keep their order.
	list($layers) = workspace_canvas_words_made('<text x="20" y="60" font-size="20">Low</text><text x="22" y="60" font-size="20">High</text>');
	pg_assert_same(array('Low', 'High'), array_column($layers, 'text'), 'overlapping texts');
}

// Each piece draws alone: its definitions with it, no id twice.
function test_workspace_canvas_words_pieces_stand_alone()
{
	list($layers) = workspace_canvas_words_made('<defs><linearGradient id="g"><stop offset="0" stop-color="#f00"/></linearGradient><linearGradient id="n"><stop offset="0" stop-color="#0f0"/></linearGradient></defs>'
		. '<rect width="400" height="200" fill="url(#g)"/><text x="20" y="60" font-size="20">Under</text><rect x="30" y="50" width="50" height="50" fill="url(#g)"/>');

	pg_assert_same('ata', workspace_canvas_words_order($layers), 'cut once');

	$seen = array();

	foreach ($layers as $l) {
		if ($l['type'] !== 'svg') {
			continue;
		}

		preg_match_all('/ id="([^"]+)"/', $l['markup'], $ids);
		preg_match_all('/url\(#([^)]+)\)/', $l['markup'], $uses);
		pg_assert_same(1, count($uses[1]), 'one gradient used');
		pg_assert_true(in_array($uses[1][0], $ids[1], true), 'and carried');
		pg_assert_same(array(), array_intersect($seen, $ids[1]), 'no id of another piece');
		pg_assert_same(false, strpos($l['markup'], 'Under'), 'the text is out of the art');
		$seen = array_merge($seen, $ids[1]);
	}
}

function test_workspace_canvas_words_blend()
{
	$text = '<rect width="400" height="200" fill="#eee"/><text x="20" y="60" font-size="20">Under</text>';
	list($layers) = workspace_canvas_words_made($text . '<rect width="400" height="200" fill="#c00" style="mix-blend-mode:multiply"/><circle cx="350" cy="150" r="20"/>');

	pg_assert_same('ataa', workspace_canvas_words_order($layers), 'a blend over a text is a piece of its own');
	pg_assert_same(array('multiply', false), array($layers[2]['blend'] ?? '', isset($layers[3]['blend'])), 'which the layer blends');

	list($layers, $report) = workspace_canvas_words_made($text . '<rect width="400" height="200" fill="#c00" style="mix-blend-mode:hue"/>');
	pg_assert_same(array('a', array(array('text' => 'Under', 'reason' => 'covered'))), array(workspace_canvas_words_order($layers), $report['texts_left']), 'a mode a layer lacks: nothing is cut');

	list($layers) = workspace_canvas_words_made('<rect width="400" height="200" fill="#eee"/><rect width="50" height="50" x="300" fill="#c00" style="mix-blend-mode:hue"/><text x="20" y="60" font-size="20">Free</text>');
	pg_assert_same('at', workspace_canvas_words_order($layers), 'under a free text the art is whole');
}

// No more than eight pieces of art; the texts past them are named.
function test_workspace_canvas_words_most_pieces()
{
	$body = '';

	for ($i = 0; $i < 12; $i++) {
		$body .= '<text x="' . (30 * $i) . '" y="60" font-size="20">T' . $i . '</text><rect x="' . (30 * $i) . '" y="50" width="50" height="20"/>';
	}

	list($layers, $report) = workspace_canvas_words_made($body);
	pg_assert_true(substr_count(workspace_canvas_words_order($layers), 'a') <= ws_canvas_words_max_art(), 'no more pieces than the limit');
	pg_assert_same(12, $report['texts'] + count($report['texts_left']), 'every text is counted or named');
	pg_assert_same(array('covered'), array_values(array_unique(array_column($report['texts_left'], 'reason'))), 'the reason');
}

function test_workspace_canvas_words_reasons()
{
	$t = '<text x="20" y="60" font-size="20"';
	$cases = array(
		'filter' => '<defs><filter id="f"><feGaussianBlur stdDeviation="2"/></filter></defs><g filter="url(#f)">' . $t . '>Word</text></g>',
		'mask'   => '<defs><mask id="f"><rect width="99" height="99" fill="#fff"/></mask></defs>' . $t . ' mask="url(#f)">Word</text>',
		'clip'   => '<defs><clipPath id="f"><rect width="99" height="99"/></clipPath></defs><g clip-path="url(#f)"><g>' . $t . '>Word</text></g></g>',
		'blend'  => $t . ' style="mix-blend-mode:multiply">Word</text>',
		'path'   => '<defs><path id="f" d="M0 0H99"/></defs>' . $t . '><textPath href="#f">Word</textPath></text>',
		'slant'  => '<g transform="skewY(20)">' . $t . '>Word</text></g>',
		'font'   => $t . ' font-family="Nowhere">Word</text>',
		'part'   => $t . '>Wo<tspan fill="#f00">rd</tspan></text>',
		'line'   => '<text x="1 5 9" y="60">Word</text>',
		'fill'   => '<defs><pattern id="f" width="9" height="9"><rect width="5" height="5"/></pattern></defs>' . $t . ' fill="url(#f)">Word</text>',
		'stroke' => $t . ' stroke="#f00" stroke-dasharray="2 2">Word</text>',
		'style'  => $t . ' text-decoration="underline">Word</text>',
		'reused' => '<defs><g id="f">' . $t . '>Word</text></g></defs><use href="#f"/>',
		'rtl'    => $t . '>שלום</text>',
	);

	foreach ($cases as $reason => $body) {
		list($layers, $report) = workspace_canvas_words_made('<rect width="9" height="9"/>' . $body);
		pg_assert_same(array(0, array($reason)), array($report['texts'], array_column($report['texts_left'], 'reason')), $reason);
		pg_assert_same('a', workspace_canvas_words_order($layers), $reason . ': it stays in the drawing');
	}

	list($layers, $report) = workspace_canvas_words_made('<rect width="9" height="9"/><g display="none">' . $t . '>Unseen</text></g>');
	pg_assert_same(array('texts' => 0, 'texts_left' => array(), 'pictures_left' => array()), $report, 'a text nobody sees is not counted');
}

function test_workspace_canvas_words_pictures()
{
	$resolve = function ($href) {
		return ($href === '/logo.png') ? array('id' => 7, 'url' => '/logo.png', 'width' => 200, 'height' => 100) : null;
	};
	list($layers, $report) = workspace_canvas_words_made('<rect width="400" height="200"/><g transform="translate(10 20)"><g><image id="logo" href="/logo.png" width="100" height="50"/></g></g>'
		. '<rect x="20" y="30" width="20" height="20"/><image href="/gone.png" width="10" height="10"/><g transform="skewX(20)"><image href="/logo.png" x="200" width="10" height="5"/></g>', $resolve);

	pg_assert_same('apa', workspace_canvas_words_order($layers), 'a picture two groups deep, cut before what covers it');
	pg_assert_true(array(7, 'logo', 10, 20, 100, 50) == array($layers[1]['fileId'] ?? 0, $layers[1]['name'] ?? '', $layers[1]['x'] ?? 0, $layers[1]['y'] ?? 0, $layers[1]['w'] ?? 0, $layers[1]['h'] ?? 0), 'its file, name and place');
	pg_assert_same(array(array('picture' => '/logo.png', 'reason' => 'slant'), array('picture' => '/gone.png', 'reason' => 'file')), $report['pictures_left'], 'those left are named');
}

// An edit's add and svg take the word; two drawings of one call are added up.
function test_workspace_canvas_words_edit()
{
	$board = json_decode(json_encode(ws_canvas_from_svg(workspace_canvas_words_svg('<rect width="400" height="200"/>'), '')['doc']), true);
	$svg = workspace_canvas_words_svg('<rect width="40" height="20"/><g><text x="10" y="50" font-size="10">Hi</text><text x="10" y="90" text-decoration="underline">No</text></g>');
	$add = array('op' => 'add', 'layers' => 'words', 'svg' => $svg, 'x' => 0, 'y' => 0, 'w' => 200, 'h' => 100);
	$edited = ws_canvas_edit_apply($board, array($add, $add));

	pg_assert_same('', $edited['error'], 'taken');
	pg_assert_same('aatat', workspace_canvas_words_order($edited['doc']['layers']), 'art and text on top, twice');
	pg_assert_true(($edited['doc']['layers'][2]['size'] ?? 0) == 5, 'scaled with its frame');
	pg_assert_same(array(2, 2), array($edited['words']['texts'] ?? -1, count($edited['words']['texts_left'] ?? array())), 'one report for both');

	$again = ws_canvas_edit_apply($board, array(array('op' => 'svg', 'layers' => 'words', 'svg' => $svg)));
	pg_assert_same(array('at', 1), array(workspace_canvas_words_order($again['doc']['layers']), $again['words']['texts'] ?? -1), 'drawn afresh');

	$plain = ws_canvas_edit_apply($board, array(array('op' => 'svg', 'svg' => $svg)));
	pg_assert_same(false, isset($plain['words']), 'no report without the word');
}

function test_workspace_canvas_words_routes_and_tools()
{
	$routes = array();

	foreach (ws_canvas_api_routes() as $key => $route) {
		foreach ($route['params'] ?? array() as $param) {
			if (($param['name'] ?? '') === 'layers') {
				$routes[] = $param['values'];
				pg_assert_true(isset($route['returns']['texts_left'], $route['returns']['texts'], $route['returns']['pictures_left']), $key . ' answers the report');
			}
		}
	}

	pg_assert_true((bool) $routes, 'a route takes layers');

	foreach ($routes as $values) {
		pg_assert_same(array('words', 'split', 'one'), $values, 'the words offered');
	}

	$draw = null;

	ws_canvas_ai_tools(function ($name, $text, $fields = array()) use (&$draw) {
		$draw = ($name === 'draw_canvas') ? $fields : $draw;

		return array();
	});

	pg_assert_same(array('words', 'split', 'one'), $draw['layers']['enum'] ?? null, 'the assistants\' tool');
}

function test_workspace_canvas_words_split_blend()
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><style>.m{mix-blend-mode:screen}</style>'
        . '<rect id="a" width="50" height="50" fill="#f00" style="opacity:.5; mix-blend-mode: Multiply"/>'
        . '<circle id="b" class="m" cx="50" cy="50" r="20" fill="#0f0"/>'
        . '<circle id="c" class="m" cx="50" cy="50" r="20" fill="#0f0" style="mix-blend-mode:overlay"/>'
        . '<rect id="d" width="20" height="20" fill="#00f" style="mix-blend-mode:darken"/>'
        . '<rect id="e" width="20" height="20" fill="#00f" style="mix-blend-mode:normal"/>'
        . '<rect id="f" width="20" height="20" fill="#00f" transform="skewX(20)" style="mix-blend-mode:soft-light"/>'
        . '<rect id="g" width="20" height="20" fill="#00f" mix-blend-mode="multiply"/></svg>';
    $split = ws_canvas_split_svg($svg);
    $blends = array();

    foreach ($split['layers'] as $layer) {
        $blends[$layer['name']] = $layer['blend'] ?? '';
    }

    // An attribute of that name does nothing in a browser.
    pg_assert_same(array('a' => 'multiply', 'b' => 'screen', 'c' => 'overlay', 'd' => '', 'e' => '', 'f' => 'soft-light', 'g' => ''), $blends);

    pg_assert_false(stripos($split['layers'][0]['markup'], 'blend'), 'the layer blends, not its markup');
    pg_assert_contains('opacity', $split['layers'][0]['markup']);
    pg_assert_contains('mix-blend-mode: normal', $split['layers'][1]['markup'], 'the rule is set aside');
    pg_assert_contains('darken', $split['layers'][3]['markup'], 'a mode no layer has stays in the markup');
}
