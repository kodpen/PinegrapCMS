<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for another picture put into an Image element of the Page Design
 * Studio (_sdPictureHeld() and _sdPictureFit(), cut out of
 * assets/js/style_designer.src.js and run under Node): no size is written, a
 * size that was the last file's goes, a typed one stays, an image without a
 * size gets img-fluid except in a ratio box; and that the address field and
 * the double-click both go through them. Skipped without Node.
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

function designer_chosen_picture_test_source()
{
	return pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
}

// The source of one function of the designer's scope, '' when it is gone.
function designer_chosen_picture_test_function($name)
{
	return preg_match('/^    function ' . $name . '\(.*?^    \}$/ms', designer_chosen_picture_test_source(), $m) ? $m[0] : '';
}

/**
 * Puts /new.jpg (or `$src`) into an image that showed /old.jpg, a file of
 * 1600 x 900 pixels, and answers its props; null when Node cannot run.
 *
 * @param array $cases label => array(props, parent's class, new address, whether the old file failed)
 * @return array|null
 */
function designer_chosen_picture_test_run($cases)
{
	$out = array();
	$status = 0;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		echo "  (skipped: node not available)\n";
		return null;
	}

	$functions = '';

	foreach (array('_sdImgInRatio', '_sdPictureHeld', '_sdPictureFit') as $name) {
		$source = designer_chosen_picture_test_function($name);
		pg_assert_true($source !== '', $name . '() is in the designer');
		$functions .= $source . "\n";
	}

	$script = $functions . <<<'JS'
var parent, failed;
function _sdAnyParent() { return parent ? { parent: parent, sid: 0 } : null; }
function _sdCanvasInnerOf() {
	return { tagName: 'IMG', naturalWidth: 1600, naturalHeight: 900, hasAttribute: function (n) { return n === 'data-sd-img-failed' && failed; } };
}
var out = {};
Object.keys(cases).forEach(function (k) {
	var c = cases[k];
	var node = { type: 'content', props: Object.assign({ contentType: 'image', src: '/old.jpg', width: '', height: '', fluid: false }, c[0]) };
	parent = c[1] ? { props: { cssClass: c[1] } } : null;
	failed = !!c[3];
	var was = _sdPictureHeld(node);
	node.props.src = c[2] === undefined || c[2] === null ? '/new.jpg' : c[2];
	_sdPictureFit(node, was);
	out[k] = [node.props.width, node.props.height, node.props.fluid, (node.props._attrs || []).map(function (a) { return a.name; }).join(' ')];
});
console.log(JSON.stringify(out));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgcp') . '.js';
	file_put_contents($file, 'var cases = ' . json_encode($cases) . ";\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	$json = json_decode(implode("\n", $out), true);
	pg_assert_true($status === 0 && is_array($json), 'Node ran the functions: ' . implode("\n", $out));

	return $json;
}

function test_designer_chosen_picture_keeps_its_shape()
{
	$file = array('width' => '1600', 'height' => '900');
	$cases = array(
		'no size' => array(array(), '', null, false),
		'the last file\'s size' => array($file, '', null, false),
		'a typed width' => array(array('width' => '300'), '', null, false),
		'the file\'s width alone' => array(array('width' => '1600'), '', null, false),
		'a typed width and height' => array(array('width' => '300', 'height' => '200'), '', null, false),
		'a size with a unit' => array(array('width' => '50%'), '', null, false),
		'the size of a file that did not load' => array($file, '', null, true),
		'img-fluid as a class' => array(array('cssClass' => 'rounded img-fluid'), '', null, false),
		'its own ratio box' => array(array('aspectRatio' => '16x9'), '', null, false),
		'its own ratio box with the last file\'s size' => array($file + array('aspectRatio' => '16x9'), '', null, false),
		'a ratio box around it' => array(array(), 'ratio ratio-16x9', null, false),
		'the same address' => array($file, '', '/old.jpg', false),
		'the address emptied' => array($file, '', '', false),
		'a srcset' => array(array('width' => '300', '_attrs' => array(array('name' => 'srcset', 'value' => 'x'), array('name' => 'sizes', 'value' => 'y'), array('name' => 'title', 'value' => 'z'))), '', null, false),
	);
	$got = designer_chosen_picture_test_run($cases);

	if ($got === null) {
		return;
	}

	$want = array(
		'no size' => array('', '', true, ''),
		'the last file\'s size' => array('', '', true, ''),
		'a typed width' => array('300', '', false, ''),
		'the file\'s width alone' => array('1600', '', false, ''),
		'a typed width and height' => array('300', '200', false, ''),
		'a size with a unit' => array('50%', '', false, ''),
		'the size of a file that did not load' => array('1600', '900', false, ''),
		'img-fluid as a class' => array('', '', false, ''),
		'its own ratio box' => array('', '', false, ''),
		'its own ratio box with the last file\'s size' => array('', '', false, ''),
		'a ratio box around it' => array('', '', false, ''),
		'the same address' => array('1600', '900', false, ''),
		'the address emptied' => array('', '', false, ''),
		'a srcset' => array('300', '', false, 'title'),
	);

	foreach ($want as $label => $props) {
		pg_assert_same($props, $got[$label], $label);
	}
}

// The address field and the double-click on the canvas use the one rule, and
// nothing measures a file to write its size any more.
function test_designer_chosen_picture_both_ways_use_it()
{
	$js = designer_chosen_picture_test_source();
	$pick = substr($js, (int) strpos($js, 'window.pgEditorPicker.image(node.props.src'), 500);

	pg_assert_true((bool) preg_match('/_sdPictureHeld\(node\);\s*saveState\(\);\s*node\.props\.src = newSrc;\s*_sdPictureFit\(node, was\);/', $pick), 'the double-click');
	pg_assert_same(1, substr_count($js, '_sdPictureFit(imgNode, imgWas);'), 'the address field');
	pg_assert_false(strpos($js, 'selectedNode.props.width  = String(w)'), 'no size is measured and written');
}
