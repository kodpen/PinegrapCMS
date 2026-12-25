<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a photo or drawing the Studio Assistant puts into an image of
 * the page (_sdAiPictureAll()): it keeps its shape, so no width and height
 * are written; an image without a size of its own gets img-fluid; what its
 * author gave it stays. The functions are cut out of
 * assets/js/style_designer.src.js and run under Node with stubs for what
 * they call; on a machine without Node the test is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// One function of the editor, '' when it has none of that name.
function designer_ai_picture_shape_fn($source, $name)
{
	$from = strpos($source, "\n    function " . $name . '(');

	if ($from === false) {
		return '';
	}

	return substr($source, $from, strpos($source, "\n    }\n", $from) - $from + 7);
}

// The props of each image (by label) after a photo of 1600 x 900 was put into
// it; null without Node.
function designer_ai_picture_shape_run($nodes, $bootstrap = true)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$script = 'var nodes = ' . json_encode($nodes) . ', tree = {};'
		. 'function _pgActivePage() { return null; } function sdToast() {} function esc(s) { return s; }'
		. 'function _sdUsesBootstrap() { return ' . ($bootstrap ? 'true' : 'false') . '; }'
		. 'function _sdTurnBox() { return null; }'
		. 'function _sdAiBlockOf(id) { return nodes[id] || null; }'
		. 'function _pgApiPost() { return Promise.resolve({ status: "success", url: "/photo.jpg", alt: "A bay", width: 1600, height: 900 }); }';

	foreach (array('setNodeAttr', 'getNodeAttr', '_sdImgInRatio', '_sdAiPicturePut', '_sdAiPictureAll') as $name) {
		$script .= designer_ai_picture_shape_fn($source, $name);
	}

	$script .= '_sdAiPictureAll(Object.keys(nodes).concat("gone").map(function (id) { return { node: id }; })).then(function (missed) {'
		. ' var out = { missed: missed }; Object.keys(nodes).forEach(function (id) { out[id] = nodes[id].props; }); console.log(JSON.stringify(out)); });';
	$file = tempnam(sys_get_temp_dir(), 'pgaipic');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function designer_ai_picture_shape_image($props = array())
{
	return array('type' => 'content', 'props' => $props + array('contentType' => 'image', 'src' => '', 'alt' => '', 'width' => '', 'height' => ''));
}

function test_designer_ai_picture_shape_no_size_is_written()
{
	$r = designer_ai_picture_shape_run(array(
		'bare'  => designer_ai_picture_shape_image(),
		'cover' => designer_ai_picture_shape_image(array('cssClass' => 'w-100 object-fit-cover pg-ratio-16x9')),
		'fluid' => designer_ai_picture_shape_image(array('cssClass' => 'rounded img-fluid')),
		'prop'  => designer_ai_picture_shape_image(array('fluid' => true)),
	));

	if ($r === null) {
		return;
	}

	foreach (array('bare', 'cover', 'fluid', 'prop') as $id) {
		pg_assert_same(array('/photo.jpg', 'A bay', '', ''), array($r[$id]['src'], $r[$id]['alt'], $r[$id]['width'], $r[$id]['height']), $id);
	}

	pg_assert_same('img-fluid', $r['bare']['cssClass'], 'it does not run out of its column');
	pg_assert_same('w-100 object-fit-cover pg-ratio-16x9 img-fluid', $r['cover']['cssClass'], 'the author\'s classes stay');
	pg_assert_same('rounded img-fluid', $r['fluid']['cssClass'], 'the class once');
	pg_assert_false(isset($r['prop']['cssClass']), 'the fluid prop writes the class already');
	pg_assert_same(1, $r['missed'], 'a picture whose place is gone is counted');
}

function test_designer_ai_picture_shape_the_authors_size_stays()
{
	$r = designer_ai_picture_shape_run(array(
		'fixed' => designer_ai_picture_shape_image(array('width' => '300', 'height' => '200', 'cssClass' => 'object-fit-cover')),
		'width' => designer_ai_picture_shape_image(array('width' => '50%')),
		'box'   => designer_ai_picture_shape_image(array('aspectRatio' => '4x3', 'cssClass' => 'object-fit-cover')),
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array('300', '200', 'object-fit-cover'), array($r['fixed']['width'], $r['fixed']['height'], $r['fixed']['cssClass']));
	pg_assert_same(array('50%', '', false), array($r['width']['width'], $r['width']['height'], isset($r['width']['cssClass'])));
	pg_assert_same(array('', '', 'object-fit-cover'), array($r['box']['width'], $r['box']['height'], $r['box']['cssClass']), 'the ratio box is not given the photo\'s size');
}

function test_designer_ai_picture_shape_design_without_bootstrap()
{
	$r = designer_ai_picture_shape_run(array('bare' => designer_ai_picture_shape_image()), false);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('', '', false), array($r['bare']['width'], $r['bare']['height'], isset($r['bare']['cssClass'])), 'no class nothing styles');
}

// A bare <img> keeps its address in its attributes, which the canvas draws.
function test_designer_ai_picture_shape_bare_tag()
{
	$tag = function ($attrs) {
		return array('type' => 'semantic', 'props' => array('tag' => 'img', '_attrs' => $attrs));
	};
	$r = designer_ai_picture_shape_run(array(
		'tag'   => $tag(array(array('name' => 'src', 'value' => '/old.jpg'))),
		'sized' => $tag(array(array('name' => 'width', 'value' => '120'))),
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array('name' => 'src', 'value' => '/photo.jpg'), array('name' => 'alt', 'value' => 'A bay')), $r['tag']['_attrs']);
	pg_assert_false(isset($r['tag']['src']), 'the address stands once');
	pg_assert_same('img-fluid', $r['tag']['cssClass']);
	pg_assert_false(isset($r['sized']['cssClass']), 'a given size stays');
}
