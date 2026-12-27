<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a flow's assistant is told of a server that draws no
 * canvas, or only some parts of one
 * (includes/workspace/assist_making_server.php). What the server draws is
 * given, so they need no Imagick.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A server that draws every part, with these differences.
function workspace_assist_making_server_can($with = array())
{
	return $with + array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array('png', 'jpeg'), 'paused' => 0, 'engine' => 'ImageMagick 6.9');
}

// A board with a plain ground and these layers on it.
function workspace_assist_making_server_doc($layers, $board = array())
{
	$out = array();

	foreach ($layers as $index => $layer) {
		$out[] = $layer + array('id' => 'l' . $index, 'x' => 10, 'y' => 10, 'w' => 200, 'h' => 60);
	}

	return array('artboard' => $board + array('width' => 800, 'height' => 600, 'background' => '#ffffff'), 'layers' => $out);
}

function test_workspace_assist_making_server_reason()
{
	$none = array('shapes' => false, 'text' => false, 'icons' => false, 'svg' => false, 'pictures' => array(), 'paused' => 0, 'engine' => '');

	pg_assert_same('', ws_assist_making_closed(workspace_assist_making_server_can()));
	pg_assert_same('', ws_assist_making_closed(workspace_assist_making_server_can(array('text' => false, 'svg' => false))), 'some parts are drawn');
	pg_assert_same('', ws_assist_making_offer_text(workspace_assist_making_server_can()));
	pg_assert_contains('no Imagick', ws_assist_making_closed($none));
	pg_assert_contains('does not draw correctly', ws_assist_making_closed(array('engine' => 'ImageMagick 6.9') + $none));
	pg_assert_contains('paused', ws_assist_making_closed(array('paused' => time() + 60) + $none));

	$off = ws_assist_making_offer_text($none);
	$paused = ws_assist_making_offer_text(array('paused' => time() + 60) + $none);
	pg_assert_true(($off !== '') && ($paused !== '') && ($off !== $paused));
	pg_assert_false((bool) preg_match('/Imagick/i', $off . $paused), 'the tab speaks plainly');

	// A design refused there is answered with the reason, never with advice.
	$told = ws_assist_making_undrawn(workspace_assist_making_server_doc(array(array('type' => 'rect'))), null, $none);
	pg_assert_contains('no Imagick', $told);
	pg_assert_false((bool) preg_match('/Roboto|shapes/', $told), $told);
}

function test_workspace_assist_making_server_named()
{
	foreach (array('Kırmızı bir kupayı 3B çiz, üstünde "Sıcak Kupa" yazan kare bir afiş yap', 'Design a poster for the sale', 'Her ürüne 3 boyutlu bir kapak çiz') as $asks) {
		pg_assert_true(ws_assist_making_named($asks), $asks);
	}

	foreach (array('Write the titles anew', 'Choose a photo for each blog item', 'Her yazıya bir fotoğraf bul') as $not) {
		pg_assert_false(ws_assist_making_named($not), $not);
	}

	$start = pg_test_function_source('ws_assist_start');
	pg_assert_true(strpos($start, 'ws_assist_making_closed_line($job, $instruction)') < strpos($start, 'ws_assist_drawing_closed_line($job, $instruction)'), 'its reason stands before 3D\'s, which offers a flat drawing');
	pg_assert_contains("(\$closed === '') && ws_canvas_ai_drawing_named", $start);
	pg_assert_contains("'makes'", pg_test_function_source('ws_assist_making_closed_line'), 'a job that makes nothing is told nothing');
}

// The refused layer is named, and what is advised is drawn by this server.
function test_workspace_assist_making_server_names_the_part()
{
	$shape = array('type' => 'rect', 'color' => '#112233', 'fill' => 'solid');
	$svg = array('type' => 'svg', 'markup' => '<rect width="5" height="5"/>', 'vb' => array('x' => 0, 'y' => 0, 'w' => 10, 'h' => 10));
	$text = array('type' => 'text', 'text' => 'Sale', 'font' => 'g:Roboto', 'size' => 20, 'weight' => 400);
	$tell = function ($layers, $with = array(), $board = array()) {
		return ws_assist_making_undrawn(workspace_assist_making_server_doc($layers, $board), null, workspace_assist_making_server_can($with));
	};

	$told = $tell(array($shape, $svg), array('svg' => false));
	pg_assert_contains('"l1"', $told, 'the layer');
	pg_assert_contains('SVG art', $told);
	pg_assert_contains('draw_picture', $told);
	pg_assert_contains('text and shape layers', $told);
	pg_assert_false(strpos($tell(array($svg), array('svg' => false, 'text' => false)), 'text and shape') !== false, 'no words are advised where none are drawn');

	$told = $tell(array(array('markup' => '<text>Sale</text>') + $svg));
	pg_assert_contains('layers "words"', $told);
	pg_assert_contains('Roboto', $told);
	pg_assert_false(strpos($tell(array(array('markup' => '<text>Sale</text>') + $svg), array('text' => false)), 'Roboto') !== false);

	$told = $tell(array($shape, $text), array('text' => false));
	pg_assert_contains('without words', $told);
	pg_assert_contains('"Sale"', $told);
	pg_assert_false(strpos($told, 'Roboto') !== false, 'another font would be refused too');

	pg_assert_contains('Roboto', $tell(array(array('font' => 'sans') + $text)));
	pg_assert_contains('no emoji', $tell(array(array('text' => 'مرحبا') + $text)));
	pg_assert_contains('effect', $tell(array(array('shadow' => array('x' => 1)) + $text)));
	pg_assert_contains('icons', $tell(array(array('type' => 'glyph', 'set' => 'bi', 'code' => 1, 'color' => '#000000')), array('icons' => false)));
	pg_assert_contains('plain colour', $tell(array(array('fill' => 'gradient') + $shape)));
	pg_assert_contains('PNG, JPEG', $tell(array(array('type' => 'image', 'src' => '/a.gif'))));
	pg_assert_contains('Leave them out', $tell(array(array('type' => 'image', 'src' => '/a.png')), array('pictures' => array())));
	pg_assert_contains('table', $tell(array(array('type' => 'data', 'data' => array()))));

	$told = $tell(array($shape), array(), array('texture' => 'paper'));
	pg_assert_contains('the board', $told);
	pg_assert_false(strpos($told, 'In the layer') !== false);
	pg_assert_contains('fewer layers', $tell(array($shape)), 'every part is drawn, so the drawing itself failed');
}
